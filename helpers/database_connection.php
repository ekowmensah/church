<?php
require_once __DIR__.'/environment.php';
require_once __DIR__.'/../config/timezone.php';

/** Both application entry points must resolve exactly the same settings. */
function app_database_settings(?callable $read = null): array {
    $read ??= static function(string $name) {
        $value=getenv($name);
        if ($value!==false) return $value;
        return $_ENV[$name] ?? $_SERVER[$name] ?? (defined($name) ? constant($name) : null);
    };
    $settings=[];
    foreach(['DB_HOST'=>'localhost','DB_PORT'=>'3306','DB_NAME'=>'myfreemangitbak','DB_USER'=>'root','DB_PASS'=>''] as $name=>$default) {
        $value=$read($name);
        // Preserve passwords exactly, including "0" and intentional empty strings.
        $settings[$name]=$value===null ? $default : (string)$value;
    }
    return $settings;
}

/** Fixed diagnostic text only: never include a driver's raw message. */
function app_database_failure_hint(int $code): string {
    return match ($code) {
        1045 => 'MySQL rejected the login. Check DB_USER and DB_PASS for this database user.',
        1044 => 'The database user is not permitted to access DB_NAME. Check its database privileges.',
        1049 => 'DB_NAME does not exist on this MySQL server.',
        2002 => 'MySQL could not be reached. Check DB_HOST, the local socket and the database service.',
        2003 => 'The MySQL network connection failed. Check DB_HOST, DB_PORT and the database service.',
        2054 => 'The PHP MySQL client does not support the server authentication method. Contact the host.',
        default => 'Check the PHP error log and ask the host to investigate this database error code.',
    };
}

function app_database_connection(): mysqli {
    if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) return $GLOBALS['conn'];
    $settings=app_database_settings();
    try {
        $connection=new mysqli($settings['DB_HOST'],$settings['DB_USER'],$settings['DB_PASS'],$settings['DB_NAME'],(int)$settings['DB_PORT']);
        if ($connection->connect_errno) throw new RuntimeException('Database connection rejected.',$connection->connect_errno);
        $connection->set_charset('utf8mb4');
        initialize_app_timezone($connection);
        return $GLOBALS['conn']=$connection;
    } catch (Throwable $error) {
        // The driver message includes account/server information; log only its code.
        error_log('Database connection failed (code '.(int)$error->getCode().'). Check the server DB_* settings.');
        if (PHP_SAPI==='cli') {
            $hint=class_exists('mysqli') ? app_database_failure_hint((int)$error->getCode()) : 'MySQLi is unavailable in this PHP CLI. Use a PHP binary with the mysqli extension enabled.';
            file_put_contents('php://stderr','Database connection failed (code '.(int)$error->getCode().'): '.$hint."\n");
            exit(1);
        }
        http_response_code(503);
        exit('Database connection unavailable. Please check the server database configuration.');
    }
}
