<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../services/CashDenominationService.php';

function expect_cash_change(bool $condition,string $message): void {
    if(!$condition)throw new RuntimeException($message);
}
function reject_cash_change(callable $operation,string $message): void {
    try{$operation();}catch(InvalidArgumentException $e){return;}
    throw new RuntimeException($message);
}

// Shadow the real tables on this connection: no saved cashier records are changed.
foreach(['payment_analyses','payment_analysis_changes'] as $table){
    $ddl=$conn->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
    $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl);
    $ddl=preg_replace('/,\s*CONSTRAINT `[^`]+` FOREIGN KEY[^\n]+/','',$ddl);
    $conn->query($ddl);
}
$conn->query("INSERT INTO payment_analyses(id,analysis_date,payment_mode,created_by,denomination_data,denomination_total,notes_total,coins_total,status,submission_token) VALUES(1,'2026-12-30','cash',11,'{\"200 Note\":2,\"0.50p\":3}',401.50,400,1.50,'submitted','aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'),(2,'2026-12-30','cash',11,'{\"100 Note\":1}',100,100,0,'approved','bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')");
$conn->query("UPDATE payment_analyses SET approved_by=22,approved_at=NOW() WHERE id=2");
$load=static function(int $id)use($conn):?array{return $conn->query('SELECT * FROM payment_analyses WHERE id='.$id)->fetch_assoc();};
$cashier=new CashDenominationService($conn,11,false);
$otherCashier=new CashDenominationService($conn,22,false);
$admin=new CashDenominationService($conn,99,true);
$original=$load(1);$revision=CashDenominationService::revision($original);
$alias=$original;$alias['cashier_id']=$alias['created_by'];unset($alias['created_by']);
expect_cash_change($revision===CashDenominationService::revision($alias),'History rows must use the same revision as server records.');
$cashier->update(1,$revision,['100 Note'=>'3','0.20p'=>'1']);
$edited=$load(1);
expect_cash_change((float)$edited['denomination_total']===300.2&&(float)$edited['notes_total']===300.0&&(float)$edited['coins_total']===0.2,'Edited amounts do not reconcile.');
expect_cash_change((int)$edited['created_by']===11&&$edited['analysis_date']==='2026-12-30','Editing changed submission ownership or date.');
expect_cash_change((int)$conn->query('SELECT COUNT(*) n FROM payment_analyses')->fetch_assoc()['n']===2,'Editing created an extra submission.');
reject_cash_change(fn()=>$cashier->update(1,$revision,['100 Note'=>'4']),'Stale edits must be rejected.');
$fresh=CashDenominationService::revision($edited);
reject_cash_change(fn()=>$otherCashier->update(1,$fresh,['100 Note'=>'4']),'Another cashier edited the submission.');
reject_cash_change(fn()=>$otherCashier->delete(1,$fresh),'Another cashier deleted the submission.');
$approved=$load(2);$approvedRevision=CashDenominationService::revision($approved);
reject_cash_change(fn()=>$cashier->update(2,$approvedRevision,['100 Note'=>'2']),'Cashier changed an approved submission.');
reject_cash_change(fn()=>$cashier->delete(2,$approvedRevision),'Cashier deleted an approved submission.');
$admin->update(2,$approvedRevision,['100 Note'=>'2']);
$amended=$load(2);expect_cash_change($amended['status']==='submitted'&&$amended['approved_by']===null&&$amended['approved_at']===null,'Admin correction retained a stale approval.');
$cashier->delete(1,$fresh);
expect_cash_change($load(1)===null&&(float)$load(2)['denomination_total']===200.0,'Deletion affected the wrong submission.');
$changes=$conn->query('SELECT * FROM payment_analysis_changes ORDER BY id')->fetch_all(MYSQLI_ASSOC);
expect_cash_change(count($changes)===3&&$changes[2]['action']==='delete'&&$changes[2]['updated_data']===null,'Audit history is incomplete.');
expect_cash_change(json_decode($changes[2]['previous_data'],true)['denomination_data']===$edited['denomination_data'],'Deleted denomination details were not retained.');
reject_cash_change(fn()=>CashDenominationService::normalize(['100 Note'=>'-1']),'Negative quantities accepted.');
reject_cash_change(fn()=>CashDenominationService::normalize(['100 Note'=>'1.5']),'Fractional quantities accepted.');
reject_cash_change(fn()=>CashDenominationService::normalize(['Unknown'=>'1']),'Unknown denomination accepted.');
reject_cash_change(fn()=>CashDenominationService::normalize(['100 Note'=>'0']),'Empty cash total accepted.');

// Every edit must preserve a distinct version, even when edits share a timestamp.
$conn->query('CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,name VARCHAR(100),church_id INT)');
$conn->query("INSERT INTO users VALUES(11,'Test cashier',1),(22,'Other cashier',1),(99,'Test admin',2),(33,'Other church',2)");
$admin->update(2,CashDenominationService::revision($load(2)),['50 Note'=>'3']);
$admin->update(2,CashDenominationService::revision($load(2)),['20 Note'=>'2','1 Coin'=>'1']);
$history=$cashier->history(2);
expect_cash_change($history['current']['version']===4&&$history['current']['total']===41.0,'Current audit version is incorrect.');
expect_cash_change(array_column($history['versions'],'total')===[150.0,200.0,100.0],'Repeated edits lost or reordered historical amounts.');
expect_cash_change($history['versions'][2]['status']==='approved'&&$history['versions'][0]['changed_by']==='Test admin','Previous approval or editor was not retained.');
expect_cash_change($history['versions'][0]['denominations']===['50 Note'=>3],'Previous quantities were not retained.');
expect_cash_change($otherCashier->history(2,1)['current']['total']===41.0,'Same-church reviewer cannot read history.');
reject_cash_change(fn()=>$otherCashier->history(2),'Another cashier read private history.');
reject_cash_change(fn()=>(new CashDenominationService($conn,33,false))->history(2,2),'Reviewer read another church history.');
reject_cash_change(fn()=>$cashier->history(1),'Deleted submission exposed as active history.');
expect_cash_change($admin->history(2)['current']['total']===41.0,'Super Admin cannot read history.');
expect_cash_change((float)$conn->query('SELECT SUM(denomination_total) FROM payment_analyses')->fetch_row()[0]===41.0,'Superseded versions were included in cash totals.');

// Checking is church-scoped, checks the reviewed revision, and locks cashier writes.
$beforeCheck=$load(2);$checkRevision=CashDenominationService::revision($beforeCheck);
reject_cash_change(fn()=>$cashier->markChecked(2,$checkRevision),'Cashier checked without reviewer authorization.');
reject_cash_change(fn()=>$otherCashier->markChecked(2,$checkRevision,2),'Reviewer checked another church submission.');
reject_cash_change(fn()=>$otherCashier->markChecked(2,$approvedRevision,1),'Reviewer checked a stale version.');
$otherCashier->markChecked(2,$checkRevision,1);
$checked=$load(2);$checkedRevision=CashDenominationService::revision($checked);
expect_cash_change($checked['status']==='approved'&&(int)$checked['approved_by']===22&&!empty($checked['approved_at']),'Checker identity or time was not saved.');
expect_cash_change($checked['denomination_data']===$beforeCheck['denomination_data']&&$checked['denomination_total']===$beforeCheck['denomination_total'],'Checking changed the cash amount.');
expect_cash_change(!CashDenominationService::canManage($checked,11,false),'Checked submission still offers cashier management.');
reject_cash_change(fn()=>$cashier->update(2,$checkedRevision,['100 Note'=>'1']),'Cashier edited after checking.');
reject_cash_change(fn()=>$cashier->delete(2,$checkedRevision),'Cashier deleted after checking.');
reject_cash_change(fn()=>$cashier->update(2,$checkRevision,['100 Note'=>'1']),'An already-open cashier form bypassed the lock.');
reject_cash_change(fn()=>$otherCashier->markChecked(2,$checkedRevision,1),'A second checker overwrote the original checker.');
expect_cash_change(count($cashier->history(2)['versions'])===3,'Checking was incorrectly counted as a denomination edit.');
$admin->update(2,$checkedRevision,['50 Note'=>'1']);
$afterCorrection=$load(2);
expect_cash_change(!CashDenominationService::isChecked($afterCorrection),'Super Admin correction did not require a new check.');
$lastChange=$conn->query("SELECT previous_data FROM payment_analysis_changes WHERE analysis_id=2 ORDER BY id DESC LIMIT 1")->fetch_assoc();
$checkedSnapshot=json_decode($lastChange['previous_data'],true);
expect_cash_change((int)$checkedSnapshot['approved_by']===22&&$checkedSnapshot['approved_at']===$checked['approved_at'],'Correction lost the previous check audit.');
$admin->markChecked(2,CashDenominationService::revision($afterCorrection));
expect_cash_change((int)$load(2)['approved_by']===99,'Super Admin could not check a submission.');

// An audit failure must roll back the monetary change.
$beforeFailure=$load(2);
$conn->query('DROP TEMPORARY TABLE payment_analysis_changes');
$conn->query('CREATE TEMPORARY TABLE payment_analysis_changes(id INT) ENGINE=InnoDB');
$failed=false;try{$admin->update(2,CashDenominationService::revision($beforeFailure),['100 Note'=>'7']);}catch(Throwable $e){$failed=true;}
expect_cash_change($failed&&$load(2)['denomination_data']===$beforeFailure['denomination_data'],'A failed audit did not roll back the edit.');
echo "PASS: denomination edits, deletion, checks and cashier locks, stale revisions, version history, reviewer scope and rollback.\n";
