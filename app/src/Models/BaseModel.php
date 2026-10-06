<?php
namespace MLMS\Models;
use PDO;
/** Shared connection contract for models that persist a record through save(). */
abstract class BaseModel {
    public function __construct(protected PDO $db) {}
    abstract public function save();
}
