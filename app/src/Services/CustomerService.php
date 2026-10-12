<?php
namespace MLMS\Services;
use MLMS\Models\Customer;
use MLMS\Core\HttpException;
use PDO;
use InvalidArgumentException;
final class CustomerService {
    public function __construct(private PDO $db,private array $user) {
        if (($user['role']??'')==='Customer' || empty($user['firm_id'])) throw new HttpException('A company staff account is required.',403);
    }
    public function canCreate(): bool { return $this->user['role']==='Manager'; }
    public function canEdit(): bool { return in_array($this->user['role'],['Manager','Super Admin'],true); }
    private function model(?int $id=null): Customer { return new Customer($this->db,id:$id??'',firmId:$this->user['firm_id']); }
    public function getAll(): array { return $this->model()->getAll(); }
    public function perform(string $action,array $input): string {
        if (!in_array($action,['create','update','delete','kyc'],true)) throw new InvalidArgumentException('Unknown action.');
        if (($action==='create' && !$this->canCreate()) || ($action!=='create' && !$this->canEdit())) throw new HttpException('Your role cannot perform this action.',403);
        $id=filter_var($input['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $model=$this->model($id?:null);
        if ($action!=='create' && (!$id || !$model->getById($id))) throw new InvalidArgumentException('Customer not found in this firm.');
        if (in_array($action,['create','update'],true)) {
            $values=[];
            foreach (['name','email','phone','dob','physicalAddress','nid'] as $key) {
                if (!is_string($input[$key]??null)) throw new InvalidArgumentException('Complete all customer fields.');
                $values[]=$input[$key];
            }
            $customer=new Customer($this->db,$id?:'',...array_merge($values,[$this->user['firm_id']]));
            if ($action==='create') $customer->save(); else $customer->update();
        } elseif ($action==='delete') $model->delete($id);
        else $model->setKycStatus(is_string($input['kyc_status']??null)?$input['kyc_status']:'');
        return match($action) {'create'=>'Customer registered. KYC review is pending.','update'=>'Customer details updated.','delete'=>'Customer deleted.','kyc'=>'KYC review status updated.'};
    }
}
