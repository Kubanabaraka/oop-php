<?php
namespace MLMS\Core;
final class Request {
    public function __construct(private string $method,private array $post=[],private array $query=[]) {}
    public static function fromGlobals(): self { return new self($_SERVER['REQUEST_METHOD']??'GET',$_POST,$_GET); }
    public function isPost(): bool { return $this->method==='POST'; }
    public function post(string $key,string $default=''): string {
        return is_string($this->post[$key]??null)?$this->post[$key]:$default;
    }
    public function query(string $key,string $default=''): string {
        return is_string($this->query[$key]??null)?$this->query[$key]:$default;
    }
    public function input(): array { return $this->post; }
    public function positiveId(string $key): ?int {
        $id=filter_var($this->post($key),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $id===false?null:$id;
    }
}
