<?php
require_once __DIR__.'/private_storage.php';
$environmentRoot=dirname(__DIR__);
if (is_file($environmentRoot.'/vendor/autoload.php')) require_once $environmentRoot.'/vendor/autoload.php';
if (class_exists('Dotenv\\Dotenv')) {
    // Real server environment variables take precedence over local files.
    if (is_file($environmentRoot.'/.env')) Dotenv\Dotenv::createUnsafeImmutable($environmentRoot)->safeLoad();
    $environmentPrivate=app_private_directory();
    if ($environmentPrivate && is_file($environmentPrivate.'/application.env')) {
        Dotenv\Dotenv::createUnsafeImmutable($environmentPrivate,'application.env')->safeLoad();
    }
}
