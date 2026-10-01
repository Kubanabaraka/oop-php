<?php
namespace MLMS\Core;
final class Response {
    public function __construct(private string $body='',private int $status=200,private array $headers=[]) {}
    public static function redirect(string $path): self { return new self('',303,['Location'=>$path]); }
    public function send(): void {
        http_response_code($this->status);
        foreach (['Content-Type'=>'text/html; charset=UTF-8','X-Content-Type-Options'=>'nosniff',
            'X-Frame-Options'=>'DENY','Referrer-Policy'=>'same-origin','Cache-Control'=>'no-store',...$this->headers] as $key=>$value) header($key.': '.$value);
        echo $this->body;
    }
}
