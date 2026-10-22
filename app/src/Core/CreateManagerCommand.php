<?php
namespace MLMS\Core;
use MLMS\Services\AuthService;
use InvalidArgumentException;
use Throwable;
final class CreateManagerCommand {
    public function __construct(private Database $database) {}
    public function run(array $arguments): int {
        if (PHP_SAPI!=='cli') { http_response_code(404);return 1; }
        if (count($arguments)!==4) {
            fwrite(STDERR,"Usage: php app/console/create_manager.php FIRM_ID EMAIL +2507XXXXXXXX\nSet MLMS_MANAGER_PASSWORD in the environment first.\n");return 1;
        }
        [, $firm,$email,$phone]=$arguments;
        if (!ctype_digit($firm) || (int)$firm<1) { fwrite(STDERR,"Supply a positive firm ID.\n");return 1; }
        try {
            (new AuthService($this->database->connection()))->createManager((int)$firm,$email,$phone,getenv('MLMS_MANAGER_PASSWORD')?:'');
            echo "Manager account created. Sign in using its email or phone.\n";
            return 0;
        } catch(Throwable $e) {
            fwrite(STDERR,$e instanceof InvalidArgumentException?$e->getMessage()."\n":"Unable to provision manager: check the firm ID, unique email/phone, database connection and schema.\n");
            return 1;
        }
    }
}
