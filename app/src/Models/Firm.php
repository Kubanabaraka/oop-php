<?php
namespace MLMS\Models;
use PDO;
final class Firm {
    public function __construct(private PDO $db) {}
    public function create(array $fields): int {
        $s=$this->db->prepare('INSERT INTO firms(legal_name,registration_number,email,address,phone) VALUES (?,?,?,?,?) RETURNING id');
        $s->execute([$fields['legal_name'],$fields['registration_number'],$fields['email'],$fields['address'],$fields['phone']]);
        return (int)$s->fetchColumn();
    }
}
