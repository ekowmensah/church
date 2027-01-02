<?php
//session_start();
// Load local configuration and private credentials without exposing them to Git.
require_once __DIR__.'/../helpers/environment.php';
require_once __DIR__.'/../helpers/database_connection.php';
require_once __DIR__.'/../helpers/sms_configuration.php';
require_once __DIR__ . '/timezone.php';
initialize_app_timezone();
// Base URL for the application
if (!defined('BASE_URL')) {
    $configuredBaseUrl = trim((string) (getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? '')));
    define('BASE_URL', rtrim($configuredBaseUrl !== '' ? $configuredBaseUrl : 'http://localhost/myfreemanchurchgit/church', '/'));
}
// Database configuration
// Ensure $conn is global for all includes
if (!isset($GLOBALS['conn'])) {
    $GLOBALS['conn'] = app_database_connection();
}
$conn = $GLOBALS['conn'];
// Includes may provide an existing connection. Ensure its session uses the
// same timezone as PHP as well.
initialize_app_timezone($conn);
// Provider credentials come from private storage or the server environment.
try {$sms_settings=sms_configuration_load();}
catch (Throwable $error) {error_log('SMS configuration is unavailable.');$sms_settings=['default_provider'=>'arkesel','arkesel'=>[],'hubtel'=>[]];}
if (!defined('ARKESEL_API_KEY')) define('ARKESEL_API_KEY',(string)($sms_settings['arkesel']['api_key']??''));
if (!defined('SMS_SENDER')) define('SMS_SENDER',(string)($sms_settings[$sms_settings['default_provider']]['sender']??'FMC-KM'));
if (!defined('PAYSTACK_SECRET_KEY')) {
    define('PAYSTACK_SECRET_KEY', (string) (getenv('PAYSTACK_SECRET_KEY') ?: ($_ENV['PAYSTACK_SECRET_KEY'] ?? $_SERVER['PAYSTACK_SECRET_KEY'] ?? '')));
}
?>
