<?php
namespace MLMS\Models;
use PDO;
use InvalidArgumentException;
use DateTimeImmutable;

class Customer extends BaseModel {
    private $id, $name, $email, $phone, $dob, $physicalAddress, $nid, $firmId;
    public function __construct(PDO $db, $id='', $name='', $email='', $phone='', $dob='', $physicalAddress='', $nid='', $firmId=null) {
        parent::__construct($db);
        $this->id=$id; $this->name=trim($name); $this->email=trim($email);
        $this->phone=preg_replace('/[\s-]+/', '', $phone); $this->dob=$dob;
        $this->physicalAddress=trim($physicalAddress); $this->nid=trim($nid); $this->firmId=$firmId;
    }
    private function validate(): void {
        if ($this->name === '' || strlen($this->name)>150 || $this->physicalAddress === '' || strlen($this->physicalAddress)>500)
            throw new InvalidArgumentException('Enter a name (up to 150 characters) and address (up to 500).');
        if (!filter_var($this->email, FILTER_VALIDATE_EMAIL) || strlen($this->email)>254)
            throw new InvalidArgumentException('Enter a valid email address.');
        if (!preg_match('/^\+2507\d{8}$/D', $this->phone)) throw new InvalidArgumentException('Use a Rwandan phone number: +2507XXXXXXXX.');
        if (!preg_match('/^\d{16}$/D', $this->nid)) throw new InvalidArgumentException('National ID must contain exactly 16 digits.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d', $this->dob);
        if (!$date || $date->format('Y-m-d')!==$this->dob || $date>new DateTimeImmutable('today'))
            throw new InvalidArgumentException('Enter a valid date of birth that is not in the future.');
    }
    private function values(): array { return [$this->name,$this->email,$this->phone,$this->dob,$this->physicalAddress,$this->nid]; }
    public function save() {
        $this->validate();
        $stm=$this->db->prepare('INSERT INTO customers (name,email,phone,dob,physicaladdress,nid,firm_id) VALUES (?,?,?,?,?,?,?) RETURNING id');
        $stm->execute([...$this->values(),$this->firmId]);
        $this->id=$stm->fetchColumn();
        return ['status'=>'success','message'=>$this->id];
    }
    public function update() {
        $this->validate();
        // Identity changes invalidate previous manual KYC verification.
        $stm=$this->db->prepare("UPDATE customers SET kyc_status=CASE WHEN nid<>? OR name<>? OR dob<>CAST(? AS date) THEN 'pending' ELSE kyc_status END, name=?,email=?,phone=?,dob=?,physicaladdress=?,nid=? WHERE id=? AND firm_id IS NOT DISTINCT FROM CAST(? AS bigint)");
        $stm->execute([$this->nid,$this->name,$this->dob,...$this->values(),$this->id,$this->firmId]);
        return $stm->rowCount()===1;
    }
    public function getAll() {
        $stm=$this->db->prepare('SELECT id,name,email,phone,nid,dob,physicaladdress AS "physicalAddress",kyc_status,created_at FROM customers WHERE firm_id IS NOT DISTINCT FROM CAST(? AS bigint) ORDER BY id DESC');
        $stm->execute([$this->firmId]);
        return $stm->fetchAll(PDO::FETCH_OBJ);
    }
    public function getById($id=null) {
        $stm=$this->db->prepare('SELECT id,name,email,phone,nid,dob,physicaladdress AS "physicalAddress",kyc_status,created_at FROM customers WHERE id=? AND firm_id IS NOT DISTINCT FROM CAST(? AS bigint)');
        $stm->execute([$id ?? $this->id,$this->firmId]);
        return $stm->fetch(PDO::FETCH_OBJ) ?: null;
    }
    public function delete($id=null) {
        $stm=$this->db->prepare('DELETE FROM customers WHERE id=? AND firm_id IS NOT DISTINCT FROM CAST(? AS bigint)');
        $stm->execute([$id ?? $this->id,$this->firmId]);
        return $stm->rowCount()===1;
    }
    public function setKycStatus(string $status): bool {
        if (!in_array($status,['pending','verified'],true)) throw new InvalidArgumentException('Invalid KYC status.');
        $stm=$this->db->prepare('UPDATE customers SET kyc_status=? WHERE id=? AND firm_id IS NOT DISTINCT FROM CAST(? AS bigint)');
        $stm->execute([$status,$this->id,$this->firmId]);
        return $stm->rowCount()===1;
    }
}
