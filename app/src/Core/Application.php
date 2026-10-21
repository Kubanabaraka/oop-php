<?php
namespace MLMS\Core;
use MLMS\Controllers\{AuthController,CompanyCustomerController,CustomerPortalController};
use Throwable;
final class Application {
    private Database $database;
    public function __construct() {
        date_default_timezone_set('Africa/Kigali');
        $this->database=Database::configured();
    }
    public function run(string $route): void {
        $session=new Session();$session->start();
        $csrf=new Csrf($session);$view=new View($csrf);$request=Request::fromGlobals();
        try {
            $controller=match($route) {
                'auth'=>new AuthController($this->database,$session,$view,$csrf),
                'company'=>new CompanyCustomerController($this->database,$session,$view,$csrf),
                'customer'=>new CustomerPortalController($this->database,$session,$view,$csrf),
                default=>null,
            };
            // Different controllers implement the same abstract handle() contract.
            $response=$controller ? $controller->handle($request) : match($route) {
                'legacy'=>Response::redirect('customers_dashboard.php'),
                'index'=>Response::redirect($session->user()?$session->dashboardPath():'auth.php'),
                default=>new Response('Page not found.',404),
            };
        } catch(Throwable $e) {
            error_log('MLMS application failure: '.get_class($e).' code '.$e->getCode());
            $response=new Response('Unable to process this request. Check the server log.',500);
        }
        $response->send();
    }
}
