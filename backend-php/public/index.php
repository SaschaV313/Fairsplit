<?php declare(strict_types=1);

use FairShare\Auth\SessionAuth;
use FairShare\Http\Request;
use FairShare\Http\Response;
use FairShare\Http\Router;
use FairShare\Persistence\Database;
use FairShare\Service\GroupService;
use FairShare\Service\PaymentHandleService;
use FairShare\Service\SettlementService;
use FairShare\Service\TransactionService;
use FairShare\Support\Env;

define('BASE_PATH',dirname(__DIR__));
require BASE_PATH.'/src/Support/Env.php';
Env::load(BASE_PATH.'/.env');
spl_autoload_register(function(string $class):void{$prefix='FairShare\\';if(!str_starts_with($class,$prefix))return;$path=BASE_PATH.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($path))require $path;});

set_exception_handler(function(\Throwable $e):never{
    error_log(sprintf('[%s] %s in %s:%d',bin2hex(random_bytes(8)),$e->getMessage(),$e->getFile(),$e->getLine()));
    if($e instanceof JsonException||$e instanceof InvalidArgumentException)Response::error('invalid_request','Die Anfrage ist ungültig.',400);
    Response::error('internal_error','Interner Serverfehler.',500);
});

header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if(($_SERVER['CONTENT_LENGTH']??0)>1_048_576)Response::error('payload_too_large','Anfrage ist zu groß.',413);

$db=Database::connect();$auth=new SessionAuth($db);$groups=new GroupService($db);$transactions=new TransactionService($db,$groups);$payments=new PaymentHandleService($db);$settlements=new SettlementService($db,$groups);$router=new Router();

$router->get('/api/v1/health',fn()=>['data'=>['status'=>'ok']]);
$router->post('/api/v1/auth/register',fn(Request $r)=>$auth->register($r->json()));
$router->post('/api/v1/auth/login',fn(Request $r)=>$auth->login($r->json()));
$router->post('/api/v1/auth/logout',function(Request $r)use($auth){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $auth->logout($r);});
$router->get('/api/v1/me',function(Request $r)use($auth,$payments){$u=$auth->user($r);return ['data'=>['id'=>$u['id'],'email'=>$u['email'],'displayName'=>$u['display_name'],'paymentHandles'=>$payments->list($u['id'])]];});
$saveHandle=function(string $provider)use($auth,$payments){return function(Request $r)use($auth,$payments,$provider){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $payments->upsert($u['id'],$provider,$r->json());};};
$router->put('/api/v1/me/payment-handles/paypal',$saveHandle('paypal'));
$router->put('/api/v1/me/payment-handles/wero',$saveHandle('wero'));
$router->get('/api/v1/groups',function(Request $r)use($auth,$groups){$u=$auth->user($r);return $groups->list($u['id']);});
$router->post('/api/v1/groups',function(Request $r)use($auth,$groups){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $groups->create($u['id'],$r->json());});
$router->post('/api/v1/groups/{groupId}/invites',function(Request $r)use($auth,$groups){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $groups->invite($r->params['groupId'],$u['id'],$r->json());});
$router->post('/api/v1/groups/{groupId}/subgroups',function(Request $r)use($auth,$groups){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $groups->createSubgroup($r->params['groupId'],$u['id'],$r->json());});
$router->get('/api/v1/groups/{groupId}/transactions',function(Request $r)use($auth,$transactions){$u=$auth->user($r);return $transactions->list($r->params['groupId'],$u['id'],isset($r->query['cursor'])?(string)$r->query['cursor']:null,(int)($r->query['limit']??30));});
$router->post('/api/v1/groups/{groupId}/transactions',function(Request $r)use($auth,$transactions){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $transactions->create($r->params['groupId'],$u['id'],$r->json(),$r->header('idempotency-key')??'');});
$router->get('/api/v1/groups/{groupId}/balances',function(Request $r)use($auth,$groups){$u=$auth->user($r);return $groups->balances($r->params['groupId'],$u['id']);});
$router->post('/api/v1/groups/{groupId}/settlement-plan',function(Request $r)use($auth,$settlements){$u=$auth->user($r);return $settlements->plan($r->params['groupId'],$u['id']);});
$router->post('/api/v1/groups/{groupId}/settlements',function(Request $r)use($auth,$settlements){$u=$auth->user($r);$auth->requireCsrf($r,$u);return $settlements->confirm($r->params['groupId'],$u['id'],$r->json());});

$router->dispatch(Request::capture());
