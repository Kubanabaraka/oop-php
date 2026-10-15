<?php
namespace MLMS\Controllers;
use MLMS\Core\{HttpException,Request,Response};
use MLMS\Services\CustomerService;
use InvalidArgumentException;
use PDOException;
use Throwable;
final class CompanyCustomerController extends Controller {
    public function handle(Request $request): Response {
        $user=$this->session->user();
        if (!$user) return Response::redirect('auth.php');
        if ($user['role']==='Customer') return Response::redirect('customer_dashboard.php');
        if ($request->isPost()) {
            if (!$this->csrf->valid($request)) return $this->invalidCsrf();
            if ($request->post('action')==='logout') return $this->logout();
        }
        $error='';$notice=$this->session->takeNotice();$customers=[];$canCreate=false;$canEdit=false;$status=200;
        try {
            $service=new CustomerService($this->database->connection(),$user);
            $canCreate=$service->canCreate();$canEdit=$service->canEdit();
            if ($request->isPost()) {
                $this->session->flash($service->perform($request->post('action'),$request->input()));
                return Response::redirect('customers_dashboard.php');
            }
            $customers=$service->getAll();
        } catch(Throwable $e) {
            if ($e instanceof HttpException) { $status=$e->status;$error=$e->getMessage(); }
            elseif ($e instanceof InvalidArgumentException) $error=$e->getMessage();
            else {
                $this->logFailure($e);
                $error=$e instanceof PDOException && $e->getCode()==='23505'?'This National ID is already registered in your firm.':($e instanceof PDOException && $e->getCode()==='23503'?'This customer has linked records and cannot be deleted.':'Unable to load or save records. Check the database connection and Phase 1 schema.');
            }
            if (isset($service)) { try { $customers=$service->getAll(); } catch(Throwable) {} }
        }
        $verified=count(array_filter($customers,fn($c)=>$c->kyc_status==='verified'));
        $new=count(array_filter($customers,fn($c)=>substr($c->created_at,0,7)===date('Y-m')));
        return $this->render('company/customers',compact('user','error','notice','customers','canCreate','canEdit','verified','new'),$status);
    }
}
