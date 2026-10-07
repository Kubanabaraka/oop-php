<?php
namespace MLMS\Models;
use PDO;
final class LoginAttempt {
    public function __construct(private PDO $db) {}
    public function record(string $identifier): int {
        $s=$this->db->prepare("INSERT INTO login_attempts(identifier_hash,attempts) VALUES (?,1) ON CONFLICT(identifier_hash) DO UPDATE SET attempts=CASE WHEN login_attempts.window_started < now()-interval '15 minutes' THEN 1 ELSE login_attempts.attempts+1 END, window_started=CASE WHEN login_attempts.window_started < now()-interval '15 minutes' THEN now() ELSE login_attempts.window_started END RETURNING attempts");
        $s->execute([hash('sha256',$identifier)]);return (int)$s->fetchColumn();
    }
    public function clear(string $identifier): void {
        $this->db->prepare('DELETE FROM login_attempts WHERE identifier_hash=?')->execute([hash('sha256',$identifier)]);
    }
}
