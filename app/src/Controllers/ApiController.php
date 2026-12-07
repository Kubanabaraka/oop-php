<?php
namespace MLMS\Controllers;
use MLMS\Core\{ApiRequest,Database,HttpException,Response};
use MLMS\Models\{ApiToken,Customer,Firm};
use MLMS\Services\{AuthService,CreditScoringService,CustomerService};
use InvalidArgumentException;
use PDOException;
use Throwable;
final class ApiController {
    public function __construct(private Database $database) {}
    public function handle(ApiRequest $request): Response {
        try {
            $path=rtrim($request->path(),'/')?:'/';$method=$request->method();$body=$request->body();
            if (!in_array($method,['GET','POST','PUT','PATCH','DELETE'],true)) throw new HttpException('HTTP method is not supported.',405);
            if ($method==='GET' && $path==='/api/health') return Response::json(['data'=>['status'=>'ok']]);
            $pdo=$this->database->connection();
            if ($method==='POST' && $path==='/api/auth/login') {
                $identifier=$this->required($body,'identifier');
                $password=$this->required($body,'password');
                try {
                    $result=(new AuthService($pdo))->issueApiToken($identifier,$password);
                } catch (InvalidArgumentException $e) {
                    if (str_contains($e->getMessage(),'incorrect') || str_contains($e->getMessage(),'Too many sign-in')) {
                        throw new HttpException($e->getMessage(),401);
                    }
                    throw $e;
                }
                return Response::json(['data'=>$result],200);
            }
            // Customers create their own login/profile before choosing a lending firm.
            if ($method==='POST' && $path==='/api/customers') return $this->registerCustomer($pdo,$body);
            $token=$request->bearerToken();
            if (!$token) throw new HttpException('A valid Bearer token is required.',401);
            $tokens=new ApiToken($pdo);$user=$tokens->findActive($token);
            if (!$user) throw new HttpException('Token is invalid, expired or revoked.',401);
            if ($method==='POST' && $path==='/api/auth/logout') return $tokens->revoke($token)?Response::json(['data'=>['message'=>'Token revoked.']]):Response::json(['error'=>['message'=>'Token already revoked.']],401);
            if ($method==='POST' && $path==='/api/firms') {
                if (($user['role']??'')!=='Super Admin' || !empty($user['firm_id'])) throw new HttpException('Only an unassigned platform Super Admin may register firms.',403);
                return $this->registerFirm($pdo,$user,$body);
            }
            if ($method==='POST' && $path==='/api/firms/'.$user['firm_id'].'/customers') {
                if (($user['role']??'')!=='Manager' || empty($user['firm_id'])) throw new HttpException('Only a Manager of this firm can register a customer.',403);
                $id=(new CustomerService($pdo,$user))->registerFirmCustomer($body);
                return Response::json(['data'=>['id'=>$id,'kyc_status'=>'pending']],201);
            }
            if ($method==='POST' && preg_match('#^/api/firms/([1-9][0-9]*)/customers$#',$path,$m)) {
                if ((string)($user['firm_id']??'')!==$m[1] || $user['role']!=='Manager') throw new HttpException('Only a Manager of this firm may create customer records.',403);
                return $this->createFirmCustomer($pdo,$user,$body);
            }
            if ($path==='/api/customers' && $method==='GET') {
                if (($user['role']??'')==='Customer') throw new HttpException('Customer accounts cannot access the staff directory.',403);
                $service=new CustomerService($pdo,$user);$items=$service->getAll();
                return Response::json(['data'=>$items]);
            }
            if ($method==='POST' && preg_match('#^/api/customers/([1-9][0-9]*)/credit-score$#',$path,$m)) {
                $score=(new CreditScoringService($pdo,$user))->assess((int)$m[1],$body);
                return Response::json(['data'=>$score]);
            }
            if (preg_match('#^/api/customers/(\d+)$#',$path,$m)) return $this->customerResource($pdo,$user,$method,(int)$m[1],$body);
            if (in_array($method,['PUT','PATCH','DELETE'],true)) throw new HttpException('Method not allowed for this route.',405);
            throw new HttpException('API route not found.',404);
        } catch (HttpException $e) { return Response::json(['error'=>['message'=>$e->getMessage()]],$e->status); }
        catch (InvalidArgumentException $e) { return Response::json(['error'=>['message'=>$e->getMessage()]],422); }
        catch (PDOException $e) {
            error_log('MLMS API database failure: SQLSTATE '.$e->getCode());
            $status=$e->getCode()==='23505'?409:($e->getCode()==='23503'?409:500);
            return Response::json(['error'=>['message'=>$status===409?'The request conflicts with an existing record or relationship.':'API database operation failed.']],$status);
        }
        catch (Throwable $e) { error_log('MLMS API failure: '.get_class($e));return Response::json(['error'=>['message'=>'Unexpected API error.']],500); }
    }
    private function registerCustomer(\PDO $db,array $body): Response {
        $input=$body;$password=is_string($body['password']??null)?$body['password']:'';unset($input['password']);
        $account=(new AuthService($db))->registerCustomer($input,$password);
        return Response::json(['data'=>['id'=>$account['id'],'role'=>$account['role'],'email'=>$account['email']]],201);
    }
    private function createFirmCustomer(\PDO $db,array $user,array $body): Response {
        $id=(new CustomerService($db,$user))->registerFirmCustomer($body);
        return Response::json(['data'=>['id'=>$id,'kyc_status'=>'pending']],201);
    }
    private function registerFirm(\PDO $db,array $user,array $body): Response {
        if (($user['role']??'')!=='Super Admin') throw new HttpException('Only a Super Admin can register a firm.',403);
        $fields=$this->firmFields($body);$db->beginTransaction();
        try {
            $firmId=(new Firm($db))->create($fields);
            $s=$db->prepare("UPDATE users SET firm_id=? WHERE id=? AND role='Super Admin' AND firm_id IS NULL");$s->execute([$firmId,$user['id']]);
            if($s->rowCount()!==1) throw new HttpException('This Super Admin is already assigned to a firm.',403);
            $db->commit();
            return Response::json(['data'=>['id'=>$firmId,'legal_name'=>$fields['legal_name']]],201);
        } catch(Throwable $e) { $db->rollBack();throw $e; }
    }
    private function firmFields(array $body): array {
        $fields=[];foreach(['legal_name'=>180,'registration_number'=>100,'email'=>254,'address'=>500,'phone'=>20] as $key=>$max) {
            $value=$body[$key]??null;if(!is_string($value))throw new InvalidArgumentException('Missing or invalid field: '.$key);
            $value=trim($value);if($value===''||strlen($value)>$max)throw new InvalidArgumentException('Check field: '.$key);$fields[$key]=$value;
        }
        $fields['email']=strtolower($fields['email']);$fields['phone']=preg_replace('/[\s-]+/','',$fields['phone']);
        if(!filter_var($fields['email'],FILTER_VALIDATE_EMAIL)||!preg_match('/^\+2507\d{8}$/D',$fields['phone']))throw new InvalidArgumentException('Enter a valid firm email and +2507XXXXXXXX phone.');
        return $fields;
    }
    private function customerResource(\PDO $db,array $user,string $method,int $id,array $body): Response {
        if (empty($user['firm_id'])) throw new HttpException('This account is not linked to a firm.',403);
        $service=new CustomerService($db,$user);
        $existing=(new Customer($db,id:$id,firmId:$user['firm_id']??null))->getById($id);
        if (!$existing) throw new HttpException('Customer not found.',404);
        if ($method==='GET') return Response::json(['data'=>$existing]);
        if ($method==='PUT'||$method==='PATCH') {
            if (!$service->canEdit()) throw new HttpException('Your role cannot update customers.',403);
            $body=array_diff_key($body,array_flip(['id','firm_id','firmId','kyc_status','user_id','created_at']));
            if ($method==='PUT') foreach(['name','email','phone','dob','physicalAddress','nid'] as $required) if(!array_key_exists($required,$body)) throw new InvalidArgumentException('PUT requires every customer field: '.$required);
            $model=new Customer($db,id:$id,firmId:$user['firm_id']);
            if (!$model->updateFromApi($body)) throw new HttpException('Customer not found.',404);
            return Response::json(['data'=>$model->getById()],200);
        }
        if ($method==='DELETE') {
            if (!$service->canEdit()) throw new HttpException('Your role cannot delete customers.',403);
            $service->perform('delete',['id'=>$id]);return new Response('',204,['Content-Type'=>'application/json']);
        }
        throw new HttpException('Method not allowed for this resource.',405);
    }
    private function required(array $body,string $key): string {
        if (!is_string($body[$key]??null)||trim($body[$key])==='')throw new InvalidArgumentException('Missing or invalid field: '.$key);
        return trim($body[$key]);
    }
}
