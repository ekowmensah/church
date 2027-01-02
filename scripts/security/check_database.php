<?php
// Credentials must never be diagnosed through a public URL.
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
$names=['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'];$preexisting=[];
foreach($names as $name) $preexisting[$name]=getenv($name)!==false || isset($_ENV[$name]) || isset($_SERVER[$name]);
$root=dirname(__DIR__,2);
echo 'PHP CLI: '.PHP_VERSION.PHP_EOL;
echo 'MySQLi extension: '.(extension_loaded('mysqli')?'available':'MISSING').PHP_EOL;
if (!extension_loaded('mysqli')) {
    file_put_contents('php://stderr',"Use a PHP CLI binary with mysqli enabled; this CLI cannot test database credentials.\n");
    exit(1);
}
echo 'Site .env: '.(is_readable($root.'/.env')?'readable':(is_file($root.'/.env')?'unreadable':'missing')).PHP_EOL;
require_once $root.'/helpers/database_connection.php';
$settings=app_database_settings();
foreach($settings as $name=>$value) {
    $display=$name==='DB_PASS' ? ($value!==''?'[configured; hidden]':'[empty]') : $value;
    // Encode values to avoid control characters being interpreted by a terminal.
    echo $name.': '.json_encode($display,JSON_INVALID_UTF8_SUBSTITUTE);
    if ($preexisting[$name]) echo ' (pre-existing server environment overrides .env)';
    echo PHP_EOL;
}
if (getenv('APP_PRIVATE_DIR') || !empty($_ENV['APP_PRIVATE_DIR'])) echo 'APP_PRIVATE_DIR is still configured; application.env may also supply settings.'.PHP_EOL;
if (getenv('DB_PASSWORD')!==false || isset($_ENV['DB_PASSWORD'])) echo 'DB_PASSWORD is set, but this application uses DB_PASS.'.PHP_EOL;
if (in_array('--connect',$argv,true)) {
    app_database_connection()->query('SELECT 1');
    echo 'PASS: database login and read-only query succeeded.'.PHP_EOL;
}
