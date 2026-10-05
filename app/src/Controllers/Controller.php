<?php
namespace MLMS\Controllers;
use MLMS\Core\{Csrf,Database,Request,Response,Session,View};
use Throwable;
abstract class Controller {
    public function __construct(protected Database $database,protected Session $session,protected View $view,protected Csrf $csrf) {}
    abstract public function handle(Request $request): Response;
    protected function render(string $template,array $data=[],int $status=200): Response { return new Response($this->view->render($template,$data),$status); }
    protected function invalidCsrf(): Response { return new Response('Session validation failed. Reload the page and try again.',403); }
    protected function logout(): Response { $this->session->logout();return Response::redirect('auth.php'); }
    protected function logFailure(Throwable $e): void { error_log('MLMS '.static::class.' failure: '.get_class($e).' code '.$e->getCode()); }
}
