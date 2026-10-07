<?php
namespace MLMS\Models;
use PDO;
final class User {
    public function __construct(private PDO $db) {}
    public function findByIdentifier(string $identifier): ?array {
        $s=$this->db->prepare('SELECT u.*,f.legal_name FROM users u LEFT JOIN firms f ON f.id=u.firm_id WHERE u.email=? OR u.phone=?');
        $s->execute([$identifier,$identifier]);return $s->fetch() ?: null;
    }
    public function create(int $firmId,string $email,string $phone,string $hash,string $role): int {
        $s=$this->db->prepare('INSERT INTO users(firm_id,email,phone,password_hash,role) VALUES (?,?,?,?,?) RETURNING id');
        $s->execute([$firmId,$email,$phone,$hash,$role]);return (int)$s->fetchColumn();
    }
}
