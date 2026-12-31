<?php
require_once __DIR__.'/../helpers/communication.php';
if (!isset($communicationContext,$communicationCounts)) {
    $communicationContext=null;
    $communicationCounts=['announcement'=>0,'notice'=>0,'event'=>0,'chat'=>0,'feedback'=>0];
    try {
        $communicationContext=communication_context($conn);
        $communicationCounts=communication_counts($conn,$communicationContext);
    } catch(Throwable $e) {error_log('Communication summary: '.$e->getMessage());}
}
