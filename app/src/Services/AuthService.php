<?php
namespace MLMS\Services;
use MLMS\Models\{CustomerAccount,Firm,LoginAttempt,User};
use PDO;
use InvalidArgumentException;
use Throwable;
final class AuthService {
    private User $users;
    private Firm $firms;
    private LoginAttempt $attempts;
    public function __construct(private PDO $db) {
        $this->users=new User($db);$this->firms=new Firm($db);$this->attempts=new LoginAttempt($db);
    }
    public function login(string $identifier,string $password): array {
        $identifier=strtolower(trim($identifier));
        if (str_starts_with($identifier,'+')) $identifier=preg_replace('/[\s-]+/','',$identifier);
        if ($this->attempts->record($identifier)>10) throw new InvalidArgumentException('Too many sign-in attempts. Please try again in 15 minutes.');
        $user=$this->users->findByIdentifier($identifier);
        $hash=$user['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password,$hash) || !$user) throw new InvalidArgumentException('Email, phone, or password is incorrect.');
        $this->attempts->clear($identifier);
        return ['id'=>$user['id'],'firm_id'=>$user['firm_id'],'email'=>$user['email'],'role'=>$user['role'],'firm'=>$user['legal_name']];
    }
    public function registerFirm(array $input,string $password): array {
        $limits=['legal_name'=>180,'registration_number'=>100,'email'=>254,'address'=>500,'phone'=>20];$fields=[];
        foreach ($limits as $key=>$limit) {
            if (!is_string($input[$key]??null)) throw new InvalidArgumentException('Complete all company fields.');
            $fields[$key]=trim($input[$key]);
            if ($fields[$key]==='' || strlen($fields[$key])>$limit) throw new InvalidArgumentException('Check company field lengths and complete all required details.');
        }
        $fields['email']=strtolower($fields['email']);$fields['phone']=preg_replace('/[\s-]+/','',$fields['phone']);
        if (!filter_var($fields['email'],FILTER_VALIDATE_EMAIL) || !preg_match('/^\+2507\d{8}$/D',$fields['phone'])) throw new InvalidArgumentException('Enter a valid business email and +2507XXXXXXXX phone.');
        $hash=$this->hashPassword($password);
        $this->db->beginTransaction();
        try {
            $firmId=$this->firms->create($fields);
            $userId=$this->users->create($firmId,$fields['email'],$fields['phone'],$hash,'Super Admin');
            $this->db->commit();
            return ['id'=>$userId,'firm_id'=>$firmId,'email'=>$fields['email'],'role'=>'Super Admin','firm'=>$fields['legal_name']];
        } catch(Throwable $e) { $this->db->rollBack();throw $e; }
    }
    public function registerCustomer(array $input,string $password): array {
        return (new CustomerAccount($this->db))->registerAccount($input,$password);
    }
    public function createManager(int $firmId,string $email,string $phone,string $password): void {
        if ($firmId<1 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^\+2507\d{8}$/D',$phone)) throw new InvalidArgumentException('Supply a positive firm ID, valid email and Rwandan phone.');
        $this->users->create($firmId,strtolower($email),$phone,$this->hashPassword($password),'Manager');
    }
    private function hashPassword(string $password): string {
        if (strlen($password)<12 || strlen($password)>72) throw new InvalidArgumentException('Use a password of 12–72 bytes.');
        return password_hash($password,PASSWORD_DEFAULT);
    }
}
