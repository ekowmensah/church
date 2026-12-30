<?php

/** Resolve action permissions and the active account's church scope. */
function cash_denomination_access(mysqli $conn, int $actorId): array
{
    $superAdmin=is_super_admin();$churchId=0;$active=$superAdmin;
    if (!$superAdmin && $actorId>0) {
        $stmt=$conn->prepare("SELECT church_id FROM users WHERE id=? AND status='active'");
        $stmt->bind_param('i',$actorId);$stmt->execute();$account=$stmt->get_result()->fetch_assoc();$stmt->close();
        $active=(bool)$account;$churchId=(int)($account['church_id']??0);
    }
    $manage=$active && ($superAdmin || has_permission('payment_statistics'));
    $check=$active && ($superAdmin || ($churchId>0 && has_permission('check_cash_denominations')));
    return [
        'super_admin'=>$superAdmin,'church_id'=>$churchId,'can_manage'=>$manage,
        'can_review'=>$active && ($superAdmin || $check || has_permission('view_cash_analysis_review')),
        'can_check'=>$check,
        'can_edit'=>$manage && ($superAdmin || has_permission('edit_cash_denominations')),
        'can_delete'=>$manage && ($superAdmin || has_permission('delete_cash_denominations')),
        'can_history'=>$active && ($superAdmin || has_permission('view_cash_denomination_history'))
    ];
}
