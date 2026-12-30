<?php

/** Resolve denomination access from the active account and canonical RBAC roles. */
function cash_denomination_access(mysqli $conn, int $actorId): array
{
    $superAdmin=is_super_admin();
    $churchId=0;$cashChecker=false;$active=$superAdmin;
    if (!$superAdmin && $actorId>0) {
        $stmt=$conn->prepare("SELECT account.church_id, EXISTS(SELECT 1 FROM member_roles_of_serving member_role JOIN roles_of_serving serving_role ON serving_role.id=member_role.role_id WHERE member_role.member_id=account.member_id AND UPPER(TRIM(serving_role.name)) IN ('CASH CHECKER','CASH CHECKERS')) AS is_checker FROM users account WHERE account.id=? AND account.status='active'");
        $stmt->bind_param('i',$actorId);$stmt->execute();$account=$stmt->get_result()->fetch_assoc();$stmt->close();
        $active=(bool)$account;$churchId=(int)($account['church_id']??0);
        $cashChecker=!empty($account['is_checker']) && $churchId>0;
    }
    $admin=$active && has_role('ADMIN');
    return [
        'super_admin'=>$superAdmin,'church_id'=>$churchId,
        'can_manage'=>$active && ($superAdmin || has_permission('payment_statistics')),
        'can_review'=>$active && ($superAdmin || $admin || $cashChecker || has_permission('view_cash_analysis_review')),
        'can_check'=>$active && ($superAdmin || (($admin || $cashChecker) && $churchId>0))
    ];
}
