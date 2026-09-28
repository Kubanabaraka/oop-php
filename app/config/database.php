<?php
// Environment variables override private local settings. Neither belongs in source control.
$localFile = __DIR__ . '/database.local.php';
$local = is_file($localFile) ? require $localFile : [];
if (!is_array($local)) throw new RuntimeException('Invalid local database configuration.');
$defaults = ['DB_DRIVER'=>'pgsql', 'DB_HOST'=>'localhost', 'DB_PORT'=>'5432',
    'DB_NAME'=>'money_Lending_Db', 'DB_USER'=>'postgres', 'DB_PASSWORD'=>''];
$config=[];
foreach ($defaults as $key=>$default) {
    $environment = $key === 'DB_DRIVER' ? false : getenv('MLMS_' . $key);
    $value = ($environment !== false && $environment !== '') ? $environment : ($local[$key] ?? $default);
    $config[$key]=$value;
}
return $config;
