<?php
namespace MLMS\Core;
use Throwable;
final class View {
    public function __construct(private Csrf $csrfProtection) {}
    public function render(string $template,array $data=[]): string {
        extract($data,EXTR_SKIP);
        ob_start();
        try { require dirname(__DIR__,2).'/views/'.$template.'.php'; return ob_get_clean(); }
        catch(Throwable $e) { ob_end_clean(); throw $e; }
    }
    public function e(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
    public function csrf(): string { return $this->csrfProtection->field(); }
    public function head(string $title): void { echo $this->render('layouts/head',['title'=>$title]); }
}
