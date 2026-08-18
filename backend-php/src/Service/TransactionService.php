<?php declare(strict_types=1);
namespace FairShare\Service;

use FairShare\Domain\MoneyAllocator;
use FairShare\Http\Response;
use FairShare\Support\Id;
use PDO;

final class TransactionService
{
    public function __construct(private readonly PDO $db,private readonly GroupService $groups){}

    public function list(string $groupId,string $userId,?string $cursor,int $limit=30):array
    {
        $this->groups->member($groupId,$userId);$limit=max(1,min(100,$limit));$params=[$groupId];$cursorSql='';
        if($cursor){$parts=explode('|',base64_decode($cursor,true)?:'');if(count($parts)===2){$cursorSql=' AND (t.occurred_on < ? OR (t.occurred_on = ? AND t.id < ?))';array_push($params,$parts[0],$parts[0],$parts[1]);}}
        $stmt=$this->db->prepare("SELECT t.id,t.type,t.description,t.amount_minor,t.currency,t.occurred_on,t.allocation_method,t.version,t.created_at,gm.display_name AS payer_name FROM transactions t LEFT JOIN group_members gm ON gm.id=t.payer_member_id WHERE t.group_id=? AND t.voided_at IS NULL{$cursorSql} ORDER BY t.occurred_on DESC,t.id DESC LIMIT {$limit}");$stmt->execute($params);$rows=$stmt->fetchAll();$last=end($rows);$next=$last?base64_encode($last['occurred_on'].'|'.$last['id']):null;return ['data'=>$rows,'meta'=>['nextCursor'=>$next]];
    }

    public function create(string $groupId,string $userId,array $input,string $idempotencyKey):array
    {
        if(!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey))Response::error('idempotency_key_required','Gültiger Idempotency-Key erforderlich.',400);
        $actor=$this->groups->member($groupId,$userId);$type=(string)($input['type']??'');$description=trim((string)($input['description']??''));$amount=$input['amountMinor']??null;$currency=strtoupper((string)($input['currency']??''));$date=(string)($input['occurredOn']??'');$payer=(string)($input['payerMemberId']??'');$method=(string)($input['allocationMethod']??'equal');$targets=$input['targets']??[];
        if(!in_array($type,['expense','income'],true)||mb_strlen($description)<1||mb_strlen($description)>180||!is_int($amount)||$amount<=0||!preg_match('/^[A-Z]{3}$/',$currency)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!in_array($method,['equal','weight','exact'],true)||!is_array($targets)||$targets===[])Response::error('validation_failed','Buchungsdaten sind ungültig.',422);
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));$scope="group:{$groupId}:transaction";
        $this->db->beginTransaction();
        try{
            $old=$this->db->prepare('SELECT request_hash,response_body FROM idempotency_keys WHERE user_id=? AND scope=? AND idempotency_key=? FOR UPDATE');$old->execute([$userId,$scope,$idempotencyKey]);$saved=$old->fetch();if($saved){if(!hash_equals($saved['request_hash'],$hash)){ $this->db->rollBack();Response::error('idempotency_conflict','Der Schlüssel wurde mit anderen Daten verwendet.',409);} $this->db->commit();return json_decode($saved['response_body'],true,32,JSON_THROW_ON_ERROR);}
            $group=$this->db->prepare('SELECT currency FROM groups WHERE id=? FOR UPDATE');$group->execute([$groupId]);$groupRow=$group->fetch();if(!$groupRow||$currency!==$groupRow['currency']){ $this->db->rollBack();Response::error('currency_mismatch','Die Währung entspricht nicht der Gruppenwährung.',422);}
            $payerStmt=$this->db->prepare("SELECT id FROM group_members WHERE id=? AND group_id=? AND status<>'left'");$payerStmt->execute([$payer,$groupId]);if(!$payerStmt->fetch()){ $this->db->rollBack();Response::error('invalid_payer','Zahlende Person gehört nicht zur Gruppe.',422);}
            [$targetRows,$resolved]=$this->resolveTargets($groupId,$targets,$method,$amount);
            $txId=Id::ulid();$this->db->prepare('INSERT INTO transactions (id,group_id,created_by_member_id,payer_member_id,type,description,amount_minor,currency,occurred_on,allocation_method,note) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([$txId,$groupId,$actor['id'],$payer,$type,$description,$amount,$currency,$date,$method,isset($input['note'])?trim((string)$input['note']):null]);
            $targetIds=[];foreach($targetRows as $i=>$target){$targetId=Id::ulid();$targetIds[$i]=$targetId;$this->db->prepare('INSERT INTO transaction_targets (id,transaction_id,target_type,target_id,weight,exact_amount_minor) VALUES (?,?,?,?,?,?)')->execute([$targetId,$txId,$target['type'],$target['id'],$target['weight']??null,$target['exactAmountMinor']??null]);}
            foreach($resolved as $memberId=>$share){$this->db->prepare('INSERT INTO transaction_shares (transaction_id,group_member_id,amount_minor,source_target_id) VALUES (?,?,?,?)')->execute([$txId,$memberId,$share['amount'],$targetIds[$share['targetIndex']]]);}
            $this->db->prepare('UPDATE groups SET ledger_version=ledger_version+1 WHERE id=?')->execute([$groupId]);$response=['data'=>['id'=>$txId,'version'=>1,'amountMinor'=>$amount,'currency'=>$currency]];
            $this->db->prepare('INSERT INTO idempotency_keys (user_id,scope,idempotency_key,request_hash,response_code,response_body,expires_at) VALUES (?,?,?,?,201,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 24 HOUR))')->execute([$userId,$scope,$idempotencyKey,$hash,json_encode($response,JSON_THROW_ON_ERROR)]);
            $this->db->prepare('INSERT INTO audit_log (group_id,actor_user_id,action,entity_type,entity_id,metadata) VALUES (?,? ,\'transaction.created\',\'transaction\',?,JSON_OBJECT(\'amountMinor\',?,\'currency\',?))')->execute([$groupId,$userId,$txId,$amount,$currency]);$this->db->commit();return $response;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    /** @return array{array<int,array<string,mixed>>,array<string,array{amount:int,targetIndex:int}>} */
    private function resolveTargets(string $groupId,array $targets,string $method,int $amount):array
    {
        $rows=[];$membersByTarget=[];$weights=[];$exact=[];$seen=[];
        foreach(array_values($targets) as $i=>$target){if(!is_array($target)||!in_array($target['type']??'',['member','subgroup'],true)||!is_string($target['id']??null))Response::error('invalid_target','Ungültiges Aufteilungsziel.',422);$type=$target['type'];$id=$target['id'];
            if($type==='member'){$stmt=$this->db->prepare("SELECT id FROM group_members WHERE id=? AND group_id=? AND status<>'left'");$stmt->execute([$id,$groupId]);$memberIds=$stmt->fetchAll(PDO::FETCH_COLUMN);}else{$stmt=$this->db->prepare("SELECT sm.group_member_id FROM subgroup_members sm JOIN subgroups sg ON sg.id=sm.subgroup_id JOIN group_members gm ON gm.id=sm.group_member_id WHERE sg.id=? AND sg.group_id=? AND gm.status<>'left' ORDER BY sm.group_member_id");$stmt->execute([$id,$groupId]);$memberIds=$stmt->fetchAll(PDO::FETCH_COLUMN);}
            if($memberIds===[])Response::error('invalid_target','Ziel ist leer oder gehört nicht zur Gruppe.',422);foreach($memberIds as $memberId){if(isset($seen[$memberId]))Response::error('overlapping_targets','Personen dürfen nicht über mehrere Ziele doppelt beteiligt sein.',422);$seen[$memberId]=true;}
            $row=['type'=>$type,'id'=>$id];if($method==='weight'){$w=$target['weight']??null;if(!is_int($w)||$w<=0)Response::error('invalid_weight','Gewichte müssen positive Ganzzahlen sein.',422);$row['weight']=$w;$weights[(string)$i]=$w;}elseif($method==='exact'){$v=$target['exactAmountMinor']??null;if(!is_int($v)||$v<=0)Response::error('invalid_exact_amount','Exakte Anteile müssen größer als null sein.',422);$row['exactAmountMinor']=$v;$exact[(string)$i]=$v;}else{$weights[(string)$i]=1;}$rows[]=$row;$membersByTarget[$i]=$memberIds;}
        $targetAmounts=$method==='exact'?MoneyAllocator::exact($amount,$exact):MoneyAllocator::byWeight($amount,$weights);$resolved=[];
        foreach($membersByTarget as $i=>$memberIds){$memberAmounts=MoneyAllocator::equal($targetAmounts[(string)$i],$memberIds);foreach($memberAmounts as $memberId=>$share)$resolved[$memberId]=['amount'=>$share,'targetIndex'=>$i];}
        return [$rows,$resolved];
    }
}
