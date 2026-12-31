<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/event_board.php';
header('Cache-Control: private, no-store');
if (!is_logged_in()) {http_response_code(401);exit;}
try {
    $context=event_board_context($conn);
    $id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $event=$id?$context['service']->getEvent($id,true):null;
    $path=$event?event_board_poster_path((string)$event['photo']):null;
    if (!$path) {http_response_code(404);exit;}
    header('Content-Type: '.getimagesize($path)['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="event-poster.'.strtolower(pathinfo($path,PATHINFO_EXTENSION)).'"');
    $bytes=file_get_contents($path);
    if ($bytes===false) {http_response_code(404);exit;}
    header('Content-Length: '.strlen($bytes));
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    echo $bytes;
} catch (InvalidArgumentException $e) {http_response_code(403);}
catch (Throwable $e) {error_log('Event poster: '.$e->getMessage());http_response_code(500);}
