<?php declare(strict_types=1);
namespace FairShare\Auth;

use FairShare\Http\Request;
use FairShare\Http\Response;
use FairShare\Support\Env;
use FairShare\Support\Id;
use PDO;

final class SessionAuth
{
    public function __construct(private readonly PDO $db) {}

    public function register(array $input): array
    {
        $email=strtolower(trim((string)($input['email']??'')));$name=trim((string)($input['displayName']??''));$password=(string)($input['password']??'');
        $fields=[];if(!filter_var($email,FILTER_VALIDATE_EMAIL))$fields['email']='Ungültige E-Mail-Adresse.';if(mb_strlen($name)<2||mb_strlen($name)>120)$fields['displayName']='2 bis 120 Zeichen erforderlich.';if(strlen($password)<12)$fields['password']='Mindestens 12 Zeichen erforderlich.';
        if($fields!==[])Response::error('validation_failed','Eingaben prüfen.',422,$fields);
        $id=Id::ulid();
        try{$stmt=$this->db->prepare('INSERT INTO users (id,email,display_name,password_hash) VALUES (?,?,?,?)');$stmt->execute([$id,$email,$name,password_hash($password,PASSWORD_ARGON2ID)]);}catch(\PDOException $e){if((string)$e->getCode()==='23000')Response::error('email_exists','Für diese E-Mail existiert bereits ein Konto.',409);throw $e;}
        return $this->createSession($id,['id'=>$id,'email'=>$email,'displayName'=>$name]);
    }

    public function login(array $input): array
    {
        $email=strtolower(trim((string)($input['email']??'')));$password=(string)($input['password']??'');
        $stmt=$this->db->prepare('SELECT id,email,display_name,password_hash FROM users WHERE email=? AND deleted_at IS NULL LIMIT 1');$stmt->execute([$email]);$user=$stmt->fetch();
        if(!$user||!password_verify($password,$user['password_hash'])){usleep(random_int(100000,250000));Response::error('invalid_credentials','E-Mail oder Passwort ist falsch.',401);}
        if(password_needs_rehash($user['password_hash'],PASSWORD_ARGON2ID)){$this->db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_ARGON2ID),$user['id']]);}
        return $this->createSession($user['id'],['id'=>$user['id'],'email'=>$user['email'],'displayName'=>$user['display_name']]);
    }

    public function user(Request $request): array
    {
        $token=$request->cookies[Env::get('SESSION_COOKIE','fairshare_session')]??'';if(!is_string($token)||$token==='')Response::error('unauthenticated','Anmeldung erforderlich.',401);
        $stmt=$this->db->prepare('SELECT u.id,u.email,u.display_name,s.csrf_token_hash FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.expires_at>UTC_TIMESTAMP(6) AND u.deleted_at IS NULL');$stmt->execute([hash('sha256',$token)]);$user=$stmt->fetch();
        if(!$user)Response::error('unauthenticated','Sitzung ist abgelaufen.',401);
        $this->db->prepare('UPDATE user_sessions SET last_seen_at=UTC_TIMESTAMP(6) WHERE id=?')->execute([hash('sha256',$token)]);
        return $user;
    }

    public function requireCsrf(Request $request,array $user):void
    {
        $token=$request->header('x-csrf-token')??'';if($token===''||!hash_equals($user['csrf_token_hash'],hash('sha256',$token)))Response::error('csrf_failed','Ungültiger CSRF-Token.',403);
    }

    public function logout(Request $request): array
    {
        $token=$request->cookies[Env::get('SESSION_COOKIE','fairshare_session')]??'';if(is_string($token)&&$token!=='')$this->db->prepare('DELETE FROM user_sessions WHERE id=?')->execute([hash('sha256',$token)]);
        setcookie(Env::get('SESSION_COOKIE','fairshare_session'),'',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);return ['data'=>['loggedOut'=>true]];
    }

    private function createSession(string $userId,array $user):array
    {
        $token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$csrf=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$ttl=(int)Env::get('SESSION_TTL_SECONDS','2592000');
        $stmt=$this->db->prepare('INSERT INTO user_sessions (id,user_id,csrf_token_hash,expires_at) VALUES (?,?,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL ? SECOND))');$stmt->execute([hash('sha256',$token),$userId,hash('sha256',$csrf),$ttl]);
        setcookie(Env::get('SESSION_COOKIE','fairshare_session'),$token,['expires'=>time()+$ttl,'path'=>'/','secure'=>Env::get('APP_ENV','production')!=='local','httponly'=>true,'samesite'=>'Lax']);return ['data'=>['user'=>$user,'csrfToken'=>$csrf]];
    }
}
