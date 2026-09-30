<?php
namespace MLMS\Core;
use PDO;
final class Database {
    private ?PDO $connection=null;
    public function __construct(private array $config) {}
    public static function configured(): self {
        return new self(require dirname(__DIR__,2).'/config/database.php');
    }
    public function connection(): PDO {
        if ($this->connection===null) {
            $c=$this->config;
            $pdo=new PDO('pgsql:host='.$c['DB_HOST'].';port='.$c['DB_PORT'].';dbname='.$c['DB_NAME'],
                $c['DB_USER'],$c['DB_PASSWORD'],[
                    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES=>false,
                ]);
            $pdo->exec('SET search_path TO mlms_phase1');
            $this->connection=$pdo;
        }
        return $this->connection;
    }
}
