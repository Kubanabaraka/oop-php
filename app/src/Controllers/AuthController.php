<?php
namespace MLMS\Controllers;
use MLMS\Core\{Request,Response};
use MLMS\Services\AuthService;
use InvalidArgumentException;
use PDOException;
use Throwable;
final class AuthController extends Controller {
    public function handle(Request $request): Response {
        if ($this->session->user()) return Response::redirect($this->session->dashboardPath());
        $error='';$tab='login';
        if ($request->isPost()) {
            if (!$this->csrf->valid($request)) return $this->invalidCsrf();
            $action=$request->post('action');
            $tab=match($action){'register'=>'register','register_customer'=>'customer',default=>'login'};
            try {
                $service=new AuthService($this->database->connection());
                $user=match($action) {
                    'login'=>$service->login($request->post('identifier'),$request->post('password')),
                    'register'=>$service->registerFirm($request->input(),$request->post('password')),
                    'register_customer'=>$service->registerCustomer($request->input(),$request->post('password')),
                    default=>throw new InvalidArgumentException('Unknown account action.'),
                };
                $this->session->signIn($user);
                return Response::redirect($this->session->dashboardPath());
            } catch(Throwable $e) {
                if (!$e instanceof InvalidArgumentException) $this->logFailure($e);
                $error=$e instanceof InvalidArgumentException?$e->getMessage():($e instanceof PDOException && $e->getCode()==='23505'?'This email, phone, National ID, or company registration is already registered.':'Company registration or sign-in could not be completed. Check the private database settings and schema.');
            }
        }
        return $this->render('auth/index',compact('tab','error'));
    }
}
