<?php
namespace MLMS\Core;
final class Session {
    public function start(): void {
        ini_set('session.use_strict_mode','1');
        session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
        session_start();
    }
    public function user(): ?array { return $_SESSION['user']??null; }
    public function signIn(array $user): void {
        session_regenerate_id(true);
        $_SESSION['user']=$user;
        $_SESSION['csrf']=bin2hex(random_bytes(32));
    }
    public function updateUser(array $changes): void { $_SESSION['user']=array_replace($this->user()??[],$changes); }
    public function token(): string { return $_SESSION['csrf']??=bin2hex(random_bytes(32)); }
    public function flash(string $message): void { $_SESSION['notice']=$message; }
    public function takeNotice(): string { $value=$_SESSION['notice']??'';unset($_SESSION['notice']);return $value; }
    public function dashboardPath(): string { return ($this->user()['role']??'')==='Customer'?'customer_dashboard.php':'customers_dashboard.php'; }
    public function logout(): void {
        $_SESSION=[];
        $params=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Lax']);
        session_destroy();
    }
}
