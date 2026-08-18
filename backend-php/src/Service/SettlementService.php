<?php declare(strict_types=1);
namespace FairShare\Service;

use FairShare\Http\Response;
use FairShare\Support\Id;
use PDO;

final class SettlementService
{
    public function __construct(private readonly PDO $db,private readonly GroupService $groups){}
    public function plan(string $groupId,string $userId):array
    {
        $balances=$this->groups->balances($groupId,$userId)['data']['members'];$creditors=[];$debtors=[];
        foreach($balances as $row){$balance=(int)$row['balance_minor'];if($balance>0)$creditors[]=['id'=>$row['id'],'amount'=>$balance];elseif($balance<0)$debtors[]=['id'=>$row['id'],'amount'=>-$balance];}
        usort($creditors,fn($a,$b)=>$b['amount']<=>$a['amount']);usort($debtors,fn($a,$b)=>$b['amount']<=>$a['amount']);$plan=[];$i=0;$j=0;
        while(isset($creditors[$i],$debtors[$j])){$amount=min($creditors[$i]['amount'],$debtors[$j]['amount']);$plan[]=['fromMemberId'=>$debtors[$j]['id'],'toMemberId'=>$creditors[$i]['id'],'amountMinor'=>$amount];$creditors[$i]['amount']-=$amount;$debtors[$j]['amount']-=$amount;if($creditors[$i]['amount']===0)$i++;if($debtors[$j]['amount']===0)$j++;}
        return ['data'=>['payments'=>$plan,'count'=>count($plan)]];
    }
    public function confirm(string $groupId,string $userId,array $input):array
    {
        $actor=$this->groups->member($groupId,$userId);$from=(string)($input['fromMemberId']??'');$to=(string)($input['toMemberId']??'');$amount=$input['amountMinor']??null;$provider=(string)($input['provider']??'manual');if($from===$to||!is_int($amount)||$amount<=0||!in_array($provider,['manual','paypal','wero'],true))Response::error('validation_failed','Ausgleichszahlung ist ungültig.',422);
        $stmt=$this->db->prepare("SELECT COUNT(*) FROM group_members WHERE group_id=? AND status<>'left' AND id IN (?,?)");$stmt->execute([$groupId,$from,$to]);if((int)$stmt->fetchColumn()!==2)Response::error('invalid_members','Zahlende oder empfangende Person ist ungültig.',422);$group=$this->db->prepare('SELECT currency FROM groups WHERE id=?');$group->execute([$groupId]);$currency=$group->fetchColumn();$id=Id::ulid();$this->db->prepare("INSERT INTO settlements (id,group_id,from_member_id,to_member_id,amount_minor,currency,provider,status,confirmed_by_member_id,occurred_at) VALUES (?,?,?,?,?,?,?,'confirmed',?,UTC_TIMESTAMP(6))")->execute([$id,$groupId,$from,$to,$amount,$currency,$provider,$actor['id']]);return ['data'=>['id'=>$id,'status'=>'confirmed']];
    }
}
