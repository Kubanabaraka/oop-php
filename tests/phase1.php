<?php
require_once __DIR__.'/../app/autoload.php';
use MLMS\Core\Database;
use MLMS\Models\Customer;
function expect($ok,$message) { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
$db=Database::configured()->connection();
$db->beginTransaction();
try {
    $firm=$db->query("INSERT INTO firms(legal_name,registration_number,email,address,phone) VALUES ('Test firm','test-' || md5(random()::text),'test@example.test','Kigali','+250781234567') RETURNING id")->fetchColumn();
    $c=new Customer($db,'', 'Jean Mugabo','jean@example.test','+250781234567','1990-08-12','Kigali, Gasabo','1199080012345678',$firm);
    $id=$c->save()['message'];expect((bool)$id,'save returns inserted ID');
    $query=new Customer($db,firmId:$firm);expect(count($query->getAll())===1,'getAll returns object collection');
    expect($query->getById($id)->physicalAddress==='Kigali, Gasabo','getById preserves physicalAddress binding');
    $other=new Customer($db,firmId:$firm+100000);expect($other->getById($id)===null && !$other->delete($id),'firm isolation prevents read and delete');
    $edit=new Customer($db,$id,'Jean Mugabo','new@example.test','+250781234567','1990-08-12','Kigali, Kicukiro','1199080012345678',$firm);
    expect($edit->setKycStatus('verified'),'staff KYC status persists');expect($edit->update(),'update returns success');
    expect($query->getById($id)->kyc_status==='verified','contact changes preserve KYC');
    $changed=new Customer($db,$id,"Jean O'Neil",'new@example.test','+250781234567','1990-08-12','Kigali','1199080012345678',$firm);
    $changed->update();expect($query->getById($id)->kyc_status==='pending','identity changes reset KYC');
    expect($query->getById($id)->name==="Jean O'Neil",'prepared statements preserve quoted names');
    try {(new Customer($db,'','Invalid','bad','123','2099-01-01','Kigali','123',$firm))->save();throw new RuntimeException('Invalid input accepted');}catch(InvalidArgumentException){echo "PASS server validation rejects invalid fields\n";}
    $db->exec('SAVEPOINT duplicate_test');
    try {$c->save();throw new RuntimeException('Duplicate accepted');} catch(PDOException $ex) {expect($ex->getCode()==='23505','duplicate NID blocked by database');$db->exec('ROLLBACK TO SAVEPOINT duplicate_test');}
    expect($query->delete($id),'delete removes customer');expect($query->getById($id)===null,'deleted customer is absent');
} finally { $db->rollBack(); }
