<?php
require_once dirname(__DIR__).'/autoload.php';
exit((new MLMS\Core\CreateManagerCommand(MLMS\Core\Database::configured()))->run($argv??[]));
