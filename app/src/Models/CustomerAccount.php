<?php
namespace MLMS\Models;
use PDO;
use InvalidArgumentException;
use DateTimeImmutable;
use Throwable;
/** A customer has one login/profile and can share it with several independent firms. */
class CustomerAccount {
    public function __construct(private PDO $db) {}
    public static function validateProfile(array $input): array {
        $data=[];
        foreach (['name','email','phone','nid','dob','physicalAddress'] as $key) {
            if (!is_string($input[$key]??null)) throw new InvalidArgumentException('Complete all personal details.');
            $data[$key]=trim($input[$key]);
        }
        $data['email']=strtolower($data['email']);
        $data['phone']=preg_replace('/[\s-]+/','',$data['phone']);
        if ($data['name']==='' || strlen($data['name'])>150 || $data['physicalAddress']==='' || strlen($data['physicalAddress'])>500)
            throw new InvalidArgumentException('Enter a full name (up to 150 characters) and address (up to 500).');
        if (!filter_var($data['email'],FILTER_VALIDATE_EMAIL) || strlen($data['email'])>254) throw new InvalidArgumentException('Enter a valid email.');
        if (!preg_match('/^\+2507\d{8}$/D',$data['phone'])) throw new InvalidArgumentException('Use phone format +2507XXXXXXXX.');
        if (!preg_match('/^\d{16}$/D',$data['nid'])) throw new InvalidArgumentException('National ID must contain exactly 16 digits.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$data['dob']);
        if (!$date || $date->format('Y-m-d')!==$data['dob'] || $date>new DateTimeImmutable('today')) throw new InvalidArgumentException('Enter a valid date of birth.');
        return $data;
    }
    public function registerAccount(array $input, string $password): array {
        $d=self::validateProfile($input);
        if (strlen($password)<12 || strlen($password)>72) throw new InvalidArgumentException('Use a password of 12–72 bytes.');
        $hash=password_hash($password,PASSWORD_DEFAULT);
        $this->db->beginTransaction();
        try {
            $s=$this->db->prepare("INSERT INTO users(firm_id,email,phone,password_hash,role) VALUES (NULL,?,?,?,'Customer') RETURNING id");
            $s->execute([$d['email'],$d['phone'],$hash]); $id=$s->fetchColumn();
            $s=$this->db->prepare('INSERT INTO customer_profiles(user_id,name,email,phone,nid,dob,physicaladdress) VALUES (?,?,?,?,?,?,?)');
            $s->execute([$id,...array_values($d)]);
            $this->db->commit();
            return ['id'=>$id,'firm_id'=>null,'email'=>$d['email'],'role'=>'Customer','firm'=>null];
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    public function getProfile(int $userId): ?array {
        $s=$this->db->prepare('SELECT user_id,name,email,phone,nid,dob,physicaladdress AS "physicalAddress",selected_firm_id FROM customer_profiles WHERE user_id=?');
        $s->execute([$userId]); return $s->fetch() ?: null;
    }
    public function listFirms(string $search=''): array {
        $s=$this->db->prepare("SELECT id,legal_name,address,email,phone,registration_number FROM firms WHERE strpos(lower(legal_name || ' ' || address),lower(?))>0 ORDER BY legal_name");
        $s->execute([$search]); return $s->fetchAll();
    }
    public function selectFirm(int $userId, int $firmId): void {
        $this->db->beginTransaction();
        try {
            // Lock one account to serialize concurrent selections from different tabs.
            $s=$this->db->prepare('SELECT * FROM customer_profiles WHERE user_id=? FOR UPDATE');
            $s->execute([$userId]);$p=$s->fetch();
            if (!$p) throw new InvalidArgumentException('Complete your customer profile before choosing a firm.');
            $s=$this->db->prepare('SELECT id FROM firms WHERE id=?');$s->execute([$firmId]);
            if (!$s->fetchColumn()) throw new InvalidArgumentException('This firm is not available.');
            $s=$this->db->prepare('SELECT id FROM customers WHERE firm_id=? AND user_id=?');$s->execute([$firmId,$userId]);
            if (!$s->fetchColumn()) {
                // Never claim a staff-created customer record solely by matching a National ID.
                $s=$this->db->prepare('SELECT id FROM customers WHERE firm_id=? AND nid=?');$s->execute([$firmId,$p['nid']]);
                if ($s->fetchColumn()) throw new InvalidArgumentException('This firm already holds a record with your National ID. Contact its staff to arrange account linking.');
                $s=$this->db->prepare("INSERT INTO customers(firm_id,user_id,name,email,phone,nid,dob,physicaladdress,kyc_status) VALUES (?,?,?,?,?,?,?,?,'pending')");
                $s->execute([$firmId,$userId,$p['name'],$p['email'],$p['phone'],$p['nid'],$p['dob'],$p['physicaladdress']]);
            }
            $s=$this->db->prepare('UPDATE customer_profiles SET selected_firm_id=? WHERE user_id=?');$s->execute([$firmId,$userId]);
            $this->db->commit();
        } catch(Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    public function connections(int $userId): array {
        $s=$this->db->prepare('SELECT f.id,f.legal_name,f.address,f.email,f.phone,c.kyc_status FROM customers c JOIN firms f ON f.id=c.firm_id WHERE c.user_id=? ORDER BY f.legal_name');
        $s->execute([$userId]);return $s->fetchAll();
    }
    public function updateProfile(int $userId,array $input): void {
        $d=self::validateProfile($input);
        $this->db->beginTransaction();
        try {
            $s=$this->db->prepare("SELECT id FROM users WHERE id=? AND role='Customer' FOR UPDATE");$s->execute([$userId]);
            if (!$s->fetchColumn()) throw new InvalidArgumentException('Customer account not found.');
            $s=$this->db->prepare('INSERT INTO customer_profiles(user_id,name,email,phone,nid,dob,physicaladdress) VALUES (?,?,?,?,?,?,?) ON CONFLICT(user_id) DO NOTHING');
            $s->execute([$userId,...array_values($d)]);
            $s=$this->db->prepare('SELECT user_id FROM customer_profiles WHERE user_id=? FOR UPDATE');$s->execute([$userId]);
            $s=$this->db->prepare('UPDATE customer_profiles SET name=?,email=?,phone=?,nid=?,dob=?,physicaladdress=? WHERE user_id=?');$s->execute([...array_values($d),$userId]);
            $s=$this->db->prepare('UPDATE users SET email=?,phone=?,firm_id=NULL WHERE id=? AND role=\'Customer\'');$s->execute([$d['email'],$d['phone'],$userId]);
            $s=$this->db->prepare("UPDATE customers SET kyc_status=CASE WHEN name<>? OR nid<>? OR dob<>CAST(? AS date) THEN 'pending' ELSE kyc_status END,name=?,email=?,phone=?,nid=?,dob=?,physicaladdress=? WHERE user_id=?");
            $s->execute([$d['name'],$d['nid'],$d['dob'],...array_values($d),$userId]);
            $this->db->commit();
        } catch(Throwable $e) { $this->db->rollBack(); throw $e; }
    }
}
