<?php declare(strict_types=1);
namespace FairShare\Http;

final class Router
{
    /** @var array<int,array{string,string,callable}> */ private array $routes=[];
    public function add(string $method,string $pattern,callable $handler):void{$this->routes[]=[$method,$pattern,$handler];}
    public function get(string $pattern,callable $handler):void{$this->add('GET',$pattern,$handler);} public function post(string $pattern,callable $handler):void{$this->add('POST',$pattern,$handler);} public function put(string $pattern,callable $handler):void{$this->add('PUT',$pattern,$handler);}

    public function dispatch(Request $request): never
    {
        foreach($this->routes as [$method,$pattern,$handler]){
            if($method!==$request->method)continue;
            $regex='#^'.preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#','(?P<$1>[0-9A-HJKMNP-TV-Z]{26})',$pattern).'$#';
            if(preg_match($regex,$request->path,$matches)!==1)continue;
            $request->params=array_filter($matches,'is_string',ARRAY_FILTER_USE_KEY);
            $result=$handler($request);
            Response::json(is_array($result)?$result:['data'=>$result]);
        }
        Response::error('not_found','Endpoint nicht gefunden.',404);
    }
}
