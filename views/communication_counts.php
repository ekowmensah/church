<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/communication.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
if (!is_logged_in()) {http_response_code(401);echo json_encode(['success'=>false]);exit;}
try {
    $context=communication_context($conn);
    echo json_encode(['success'=>true,'counts'=>communication_counts($conn,$context)]);
} catch (Throwable $e) {
    error_log('Communication counts: '.$e->getMessage());http_response_code(503);echo json_encode(['success'=>false]);
}
