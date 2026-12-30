<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../services/CashDenominationService.php';
require_once __DIR__.'/../helpers/cash_denomination_access.php';
header('Content-Type: application/json');
header('Cache-Control: private, no-store');

try {
    if (!is_logged_in() || empty($_SESSION['user_id'])) {
        http_response_code(401);throw new InvalidArgumentException('Unauthorized');
    }
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET');http_response_code(405);throw new InvalidArgumentException('Use GET to view history.');
    }
    $actorId=(int)$_SESSION['user_id'];$access=cash_denomination_access($conn,$actorId);
    $superAdmin=$access['super_admin'];
    $reviewChurchId=$access['can_review'] ? $access['church_id'] : null;
    if (!$access['can_manage'] && !$access['can_review']) {http_response_code(403);throw new InvalidArgumentException('Forbidden');}
    $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) {http_response_code(422);throw new InvalidArgumentException('Choose a valid submission.');}
    echo json_encode((new CashDenominationService($conn,$actorId,$superAdmin))->history($id,$reviewChurchId),JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    if (http_response_code()===200) http_response_code(404);
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Cash denomination history: '.$e->getMessage());http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Unable to load denomination history.']);
}
