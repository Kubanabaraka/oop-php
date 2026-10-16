<?php
namespace MLMS\Controllers;
use MLMS\Core\{Request,Response};
use MLMS\Models\CustomerAccount;
use MLMS\Services\CustomerPortalService;
use InvalidArgumentException;
use PDOException;
use Throwable;
final class CustomerPortalController extends Controller {
    public function handle(Request $request): Response {
        $user=$this->session->user();
        if (!$user) return Response::redirect('auth.php');
        if ($user['role']!=='Customer') return Response::redirect('customers_dashboard.php');
        if ($request->isPost()) {
            if (!$this->csrf->valid($request)) return $this->invalidCsrf();
            if ($request->post('action')==='logout') return $this->logout();
        }
        $error='';$notice=$this->session->takeNotice();$userId=(int)$user['id'];
        $data=['profile'=>null,'firms'=>[],'connections'=>[],'selected'=>null,'query'=>substr(trim($request->query('q')),0,180)];
        try {
            $service=new CustomerPortalService(new CustomerAccount($this->database->connection()));
            if ($request->isPost()) {
                $message=$service->perform($userId,$request->post('action'),$request->input());
                $data=$service->dashboard($userId,'');
                $this->session->updateUser(['email'=>$data['profile']['email'],'firm_id'=>null]);
                $this->session->flash($message);
                return Response::redirect('customer_dashboard.php');
            }
            $data=$service->dashboard($userId,$data['query']);
        } catch(Throwable $e) {
            if (!$e instanceof InvalidArgumentException) $this->logFailure($e);
            $error=$e instanceof InvalidArgumentException?$e->getMessage():($e instanceof PDOException && $e->getCode()==='23505'?'This email, phone or National ID is already registered. Contact the firm if it already holds your customer record.':'Unable to load or save your workspace. Check the customer portal migration and database connection.');
            if (isset($service)) { try { $data=$service->dashboard($userId,$data['query']); } catch(Throwable) {} }
        }
        $formValues=$error && $request->post('action')==='save_profile'?$request->input():[];
        return $this->render('customer/dashboard',[...$data,...compact('error','notice','formValues')]);
    }
}
