<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../services/CashDenominationService.php';
header('Content-Type: application/json');
header('Cache-Control: private, no-store');

try {
    if (!is_logged_in() || empty($_SESSION['user_id'])) {
        http_response_code(401);throw new InvalidArgumentException('Unauthorized');
    }
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET');http_response_code(405);throw new InvalidArgumentException('Use GET to view history.');
    }
    $actorId=(int)$_SESSION['user_id'];$superAdmin=is_super_admin();$reviewChurchId=null;
    $canManage=$superAdmin || has_permission('payment_statistics');
    $canReview=$superAdmin || has_permission('view_cash_analysis_review');
    if (!$superAdmin) {
        $stmt=$conn->prepare("SELECT account.church_id, EXISTS(SELECT 1 FROM member_roles_of_serving member_role JOIN roles_of_serving serving_role ON serving_role.id=member_role.role_id WHERE member_role.member_id=account.member_id AND UPPER(TRIM(serving_role.name)) IN ('CASH CHECKER','CASH CHECKERS')) AS is_checker FROM users account WHERE account.id=? AND account.status='active'");
        $stmt->bind_param('i',$actorId);$stmt->execute();$account=$stmt->get_result()->fetch_assoc();$stmt->close();
        if (!$account) {http_response_code(403);throw new InvalidArgumentException('Forbidden');}
        $canReview=$canReview || (!empty($account['is_checker']) && (int)$account['church_id']>0);
        if ($canReview) $reviewChurchId=(int)$account['church_id'];
    }
    if (!$canManage && !$canReview) {http_response_code(403);throw new InvalidArgumentException('Forbidden');}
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
