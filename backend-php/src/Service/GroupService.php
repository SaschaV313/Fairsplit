<?php declare(strict_types=1);
namespace FairShare\Service;

use FairShare\Http\Response;
use FairShare\Support\Id;
use PDO;

final class GroupService
{
    public function __construct(private readonly PDO $db){}
    public function create(string $userId,array $input):array
    {
        $name=trim((string)($input['name']??''));$currency=strtoupper((string)($input['currency']??'EUR'));if(mb_strlen($name)<2||mb_strlen($name)>120||!preg_match('/^[A-Z]{3}$/',$currency))Response::error('validation_failed','Name oder Währung ist ungültig.',422);
        $groupId=Id::ulid();$memberId=Id::ulid();$this->db->beginTransaction();
        try{$this->db->prepare('INSERT INTO groups (id,owner_user_id,name,currency) VALUES (?,?,?,?)')->execute([$groupId,$userId,$name,$currency]);$this->db->prepare("INSERT INTO group_members (id,group_id,user_id,display_name,role,status,joined_at) SELECT ?,?,id,display_name,'owner','active',UTC_TIMESTAMP(6) FROM users WHERE id=?")->execute([$memberId,$groupId,$userId]);$this->db->commit();}catch(\Throwable $e){$this->db->rollBack();throw $e;}
        return ['data'=>['id'=>$groupId,'name'=>$name,'currency'=>$currency,'role'=>'owner']];
    }
    public function list(string $userId):array
    {
        $stmt=$this->db->prepare("SELECT g.id,g.name,g.currency,g.ledger_version,gm.role FROM group_members gm JOIN groups g ON g.id=gm.group_id WHERE gm.user_id=? AND gm.status='active' AND g.archived_at IS NULL ORDER BY g.updated_at DESC");$stmt->execute([$userId]);return ['data'=>$stmt->fetchAll()];
    }
    public function createSubgroup(string $groupId,string $userId,array $input):array
    {
        $actor=$this->member($groupId,$userId,['owner','admin']);$name=trim((string)($input['name']??''));$memberIds=$input['memberIds']??[];
        if(mb_strlen($name)<2||mb_strlen($name)>120||!is_array($memberIds)||$memberIds===[])Response::error('validation_failed','Name und Mitglieder sind erforderlich.',422);
        $memberIds=array_values(array_unique(array_filter($memberIds,'is_string')));$marks=implode(',',array_fill(0,count($memberIds),'?'));$stmt=$this->db->prepare("SELECT id FROM group_members WHERE group_id=? AND status<>'left' AND id IN ({$marks})");$stmt->execute([$groupId,...$memberIds]);$valid=$stmt->fetchAll(PDO::FETCH_COLUMN);if(count($valid)!==count($memberIds))Response::error('invalid_members','Mindestens ein Mitglied gehört nicht zur Gruppe.',422);
        $id=Id::ulid();$this->db->beginTransaction();try{$this->db->prepare('INSERT INTO subgroups (id,group_id,name,created_by_member_id) VALUES (?,?,?,?)')->execute([$id,$groupId,$name,$actor['id']]);$insert=$this->db->prepare('INSERT INTO subgroup_members (subgroup_id,group_member_id) VALUES (?,?)');foreach($memberIds as $memberId)$insert->execute([$id,$memberId]);$this->db->commit();}catch(\Throwable $e){$this->db->rollBack();throw $e;}return ['data'=>['id'=>$id,'name'=>$name,'memberIds'=>$memberIds]];
    }
    public function invite(string $groupId,string $userId,array $input):array
    {
        $actor=$this->member($groupId,$userId,['owner','admin']);$name=trim((string)($input['displayName']??''));$email=isset($input['email'])?strtolower(trim((string)$input['email'])):null;if(mb_strlen($name)<2||mb_strlen($name)>120||($email!==null&&!filter_var($email,FILTER_VALIDATE_EMAIL)))Response::error('validation_failed','Einladungsdaten sind ungültig.',422);
        $memberId=Id::ulid();$inviteId=Id::ulid();$token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$this->db->beginTransaction();try{$this->db->prepare("INSERT INTO group_members (id,group_id,display_name,status) VALUES (?,?,?,'invited')")->execute([$memberId,$groupId,$name]);$this->db->prepare('INSERT INTO group_invites (id,group_id,invited_by_member_id,placeholder_member_id,email,token_hash,expires_at) VALUES (?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 7 DAY))')->execute([$inviteId,$groupId,$actor['id'],$memberId,$email,hash('sha256',$token)]);$this->db->commit();}catch(\Throwable $e){$this->db->rollBack();throw $e;}return ['data'=>['id'=>$inviteId,'memberId'=>$memberId,'inviteToken'=>$token,'expiresInSeconds'=>604800]];
    }
    public function member(string $groupId,string $userId,array $roles=['owner','admin','member']):array
    {
        $stmt=$this->db->prepare("SELECT gm.* FROM group_members gm JOIN groups g ON g.id=gm.group_id WHERE gm.group_id=? AND gm.user_id=? AND gm.status='active' AND g.archived_at IS NULL");$stmt->execute([$groupId,$userId]);$member=$stmt->fetch();if(!$member)Response::error('forbidden','Kein Zugriff auf diese Gruppe.',403);if(!in_array($member['role'],$roles,true))Response::error('forbidden','Unzureichende Berechtigung.',403);return $member;
    }
    public function balances(string $groupId,string $userId):array
    {
        $this->member($groupId,$userId);
        $sql="SELECT gm.id,gm.display_name,COALESCE(SUM(l.delta_minor),0) AS balance_minor
          FROM group_members gm LEFT JOIN (
            SELECT payer_member_id AS member_id,CASE type WHEN 'expense' THEN amount_minor ELSE -amount_minor END AS delta_minor FROM transactions WHERE group_id=? AND voided_at IS NULL
            UNION ALL
            SELECT ts.group_member_id,CASE t.type WHEN 'expense' THEN -ts.amount_minor ELSE ts.amount_minor END FROM transaction_shares ts JOIN transactions t ON t.id=ts.transaction_id WHERE t.group_id=? AND t.voided_at IS NULL
            UNION ALL
            SELECT from_member_id,amount_minor FROM settlements WHERE group_id=? AND status='confirmed'
            UNION ALL
            SELECT to_member_id,-amount_minor FROM settlements WHERE group_id=? AND status='confirmed'
          ) l ON l.member_id=gm.id
          WHERE gm.group_id=? AND gm.status<>'left' GROUP BY gm.id,gm.display_name ORDER BY gm.id";
        $stmt=$this->db->prepare($sql);$stmt->execute([$groupId,$groupId,$groupId,$groupId,$groupId]);return ['data'=>['members'=>$stmt->fetchAll()]];
    }
}
