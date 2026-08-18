<?php declare(strict_types=1);
namespace FairShare\Service;

use FairShare\Http\Response;
use FairShare\Support\Env;
use FairShare\Support\Id;
use PDO;

final class PaymentHandleService
{
    public function __construct(private readonly PDO $db){}
    public function upsert(string $userId,string $provider,array $input):array
    {
        if(!in_array($provider,['paypal','wero'],true))Response::error('invalid_provider','Unbekannter Zahlungsanbieter.',422);$handle=trim((string)($input['handle']??''));if(mb_strlen($handle)<4||mb_strlen($handle)>254)Response::error('validation_failed','Zahlungskennung ist ungültig.',422);
        $key=hash('sha256',Env::get('APP_KEY'),true);$nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);$cipher=sodium_crypto_secretbox($handle,$nonce,$key);$masked=mb_substr($handle,0,2).str_repeat('•',max(3,mb_strlen($handle)-4)).mb_substr($handle,-2);
        $sql='INSERT INTO payment_handles (id,user_id,provider,handle_ciphertext,handle_nonce,masked_handle) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE handle_ciphertext=VALUES(handle_ciphertext),handle_nonce=VALUES(handle_nonce),masked_handle=VALUES(masked_handle),verified_at=NULL';$this->db->prepare($sql)->execute([Id::ulid(),$userId,$provider,base64_encode($cipher),$nonce,$masked]);return ['data'=>['provider'=>$provider,'maskedHandle'=>$masked,'verified'=>false]];
    }
    public function list(string $userId):array{$stmt=$this->db->prepare('SELECT provider,masked_handle AS maskedHandle,verified_at AS verifiedAt FROM payment_handles WHERE user_id=? ORDER BY provider');$stmt->execute([$userId]);return $stmt->fetchAll();}
}
