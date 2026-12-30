<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/cash_denomination_access.php';
require_once __DIR__.'/../services/CashDenominationService.php';
header('Content-Type: application/json');
header('Cache-Control: private, no-store');

try {
    if (!is_logged_in() || empty($_SESSION['user_id'])) {
        http_response_code(401);throw new InvalidArgumentException('Unauthorized');
    }
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');http_response_code(405);throw new InvalidArgumentException('Use POST to check a submission.');
    }
    if (!csrf_is_valid($_POST['csrf_token']??null)) {
        http_response_code(419);throw new InvalidArgumentException('Invalid or expired session token. Refresh the page and try again.');
    }
    $actorId=(int)$_SESSION['user_id'];$access=cash_denomination_access($conn,$actorId);
    if (!$access['can_check']) {http_response_code(403);throw new InvalidArgumentException('Only cash checkers and admins can mark denominations as checked.');}
    $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id || !is_string($_POST['revision']??null)) throw new InvalidArgumentException('Choose a valid submission and reload before checking it.');
    echo json_encode((new CashDenominationService($conn,$actorId,$access['super_admin']))->markChecked($id,$_POST['revision'],$access['church_id']),JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    if (http_response_code()===200) http_response_code(422);
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Cash denomination check: '.$e->getMessage());http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Unable to mark the denomination as checked.']);
}
