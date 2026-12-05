<?php
require_once dirname(__DIR__).'/autoload.php';
use MLMS\Core\Database;
use MLMS\Services\AuthService;
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
if ($argc!==4) { fwrite(STDERR,"Usage: php app/console/create_api_admin.php FIRM_ID EMAIL +2507XXXXXXXX\nSet MLMS_ADMIN_PASSWORD first.\n");exit(1); }
$password=getenv('MLMS_ADMIN_PASSWORD')?:'';
try { (new AuthService(Database::configured()->connection()))->createManager((int)$argv[1],$argv[2],$argv[3],$password);echo "Manager created.\n"; }
catch(Throwable $e) { fwrite(STDERR,$e instanceof InvalidArgumentException?$e->getMessage()."\n":"Could not create Manager. Check firm ID and unique email/phone.\n");exit(1); }
