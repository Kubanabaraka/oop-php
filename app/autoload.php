<?php
// Small PSR-4-style autoloader: MLMS\Core\Session maps to src/Core/Session.php.
spl_autoload_register(static function (string $class): void {
    $prefix='MLMS\\';
    if (str_starts_with($class,$prefix)) {
        $path=__DIR__.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
        if (is_file($path)) require_once $path;
    }
});
