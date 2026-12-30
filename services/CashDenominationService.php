<?php

final class CashDenominationService
{
    private mysqli $conn;
    private int $actorId;
    private bool $superAdmin;

    public function __construct(mysqli $conn, int $actorId, bool $superAdmin)
    {
        if ($actorId<=0) throw new InvalidArgumentException('Back-office authentication is required.');
        $this->conn=$conn;$this->actorId=$actorId;$this->superAdmin=$superAdmin;
    }

    public static function normalize(array $quantities): array
    {
        $values=['200 Note'=>20000,'100 Note'=>10000,'50 Note'=>5000,'20 Note'=>2000,'10 Note'=>1000,'5 Note'=>500,'2 Note'=>200,'1 Note'=>100,'2 Coin'=>200,'1 Coin'=>100,'0.50p'=>50,'0.20p'=>20,'0.10p'=>10];
        $counts=[];$notes=0;$coins=0;
        foreach($quantities as $label=>$quantity){
            if(!isset($values[$label])||!is_scalar($quantity)||!preg_match('/^\d{1,7}$/',(string)$quantity))throw new InvalidArgumentException('Enter non-negative whole-number quantities for valid denominations.');
            $counts[$label]=(int)$quantity;
            if(str_ends_with($label,'Note'))$notes+=(int)$quantity*$values[$label];else $coins+=(int)$quantity*$values[$label];
        }
        if($notes+$coins<=0||$notes+$coins>9999999999)throw new InvalidArgumentException('Enter a cash amount between 0.01 and 99,999,999.99.');
        return ['counts'=>$counts,'json'=>json_encode($counts,JSON_THROW_ON_ERROR),'notes'=>$notes/100,'coins'=>$coins/100,'total'=>($notes+$coins)/100];
    }

    public static function canManage(array $record,int $actorId,bool $superAdmin): bool
    {
        return ($record['payment_mode']??'')==='cash'
            && ($superAdmin||((int)($record['created_by']??$record['cashier_id']??0)===$actorId
                && !self::isChecked($record)));
    }

    public static function isChecked(array $record): bool
    {
        return ($record['status']??'')==='approved' || !empty($record['approved_at']) || !empty($record['approved_by']);
    }

    /** Review scope must be resolved by the caller from cash-checker/admin access. */
    public function markChecked(int $id, string $revision, ?int $reviewChurchId = null): array
    {
        if ($id<=0 || !preg_match('/^[a-f0-9]{64}$/',$revision)) throw new InvalidArgumentException('Reload the page before checking this submission.');
        $this->conn->begin_transaction();
        try {
            $stmt=$this->conn->prepare("SELECT analysis.*, cashier.church_id FROM payment_analyses analysis JOIN users cashier ON cashier.id=analysis.created_by WHERE analysis.id=? AND analysis.payment_mode='cash' FOR UPDATE");
            $stmt->bind_param('i',$id);$stmt->execute();$record=$stmt->get_result()->fetch_assoc();$stmt->close();
            if (!$record || (!$this->superAdmin && !($reviewChurchId>0 && (int)$record['church_id']===$reviewChurchId))) {
                throw new InvalidArgumentException('Submission not found or you do not have permission to check it.');
            }
            if (self::isChecked($record)) throw new InvalidArgumentException('This submission has already been checked. Reload the page.');
            if ($record['status']!=='submitted' || !hash_equals(self::revision($record),$revision)) {
                throw new InvalidArgumentException('This submission has changed or is not submitted. Reload and review it before marking it as checked.');
            }
            $stmt=$this->conn->prepare("UPDATE payment_analyses SET status='approved', approved_by=?, approved_at=NOW(), updated_at=CURRENT_TIMESTAMP WHERE id=?");
            $stmt->bind_param('ii',$this->actorId,$id);$stmt->execute();$stmt->close();
            $this->conn->commit();
            return ['success'=>true,'message'=>'Denomination marked as checked. The cashier can no longer edit or delete it.'];
        } catch (Throwable $e) {$this->conn->rollback();throw $e;}
    }

    public static function revision(array $record): string
    {
        $snapshot=[];
        foreach(['id','analysis_date','payment_mode','denomination_data','denomination_total','notes_total','coins_total','status','approved_at','approved_by','updated_at'] as $key)$snapshot[$key]=$record[$key]??null;
        $snapshot['id']=(int)$snapshot['id'];
        $snapshot['approved_by']=$snapshot['approved_by']===null?null:(int)$snapshot['approved_by'];
        $snapshot['created_by']=(int)($record['created_by']??$record['cashier_id']??0);
        return hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
    }

    public function update(int $id,string $revision,array $quantities): array
    {
        $values=self::normalize($quantities);
        return $this->mutate($id,$revision,$values);
    }

    public function delete(int $id,string $revision): array
    {
        return $this->mutate($id,$revision,null);
    }

    /** Only a verified church reviewer may supply a review church ID. */
    public function history(int $id, ?int $reviewChurchId = null): array
    {
        $this->conn->begin_transaction();
        try {
            $stmt=$this->conn->prepare("SELECT analysis.*, account.name AS cashier_name, account.church_id FROM payment_analyses analysis JOIN users account ON account.id=analysis.created_by WHERE analysis.id=? AND analysis.payment_mode='cash'");
            $stmt->bind_param('i',$id);$stmt->execute();$record=$stmt->get_result()->fetch_assoc();$stmt->close();
            if (!$record || (!$this->superAdmin && (int)$record['created_by']!==$this->actorId
                && !($reviewChurchId>0 && (int)$record['church_id']===$reviewChurchId))) {
                throw new InvalidArgumentException('Submission not found or you do not have permission to view its history.');
            }
            $stmt=$this->conn->prepare("SELECT changes.previous_data, changes.created_at, changes.changed_by, account.name AS editor_name FROM payment_analysis_changes changes LEFT JOIN users account ON account.id=changes.changed_by WHERE changes.analysis_id=? AND changes.action='update' ORDER BY changes.id");
            $stmt->bind_param('i',$id);$stmt->execute();$changes=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
            $versions=[];
            foreach ($changes as $index=>$change) {
                $previous=json_decode($change['previous_data'],true,512,JSON_THROW_ON_ERROR);
                $versions[]=array_merge(self::historySnapshot($previous),[
                    'version'=>$index+1,'state'=>'superseded','superseded_at'=>$change['created_at'],
                    'changed_by'=>$change['editor_name'] ?: 'User #'.$change['changed_by']
                ]);
            }
            $current=array_merge(self::historySnapshot($record),['version'=>count($versions)+1,'state'=>'current']);
            $this->conn->commit();
            return ['success'=>true,'id'=>$id,'current'=>$current,'versions'=>array_reverse($versions)];
        } catch (Throwable $e) {$this->conn->rollback();throw $e;}
    }

    private static function historySnapshot(array $record): array
    {
        $counts=$record['denomination_data'] ?? [];
        if (is_string($counts)) $counts=json_decode($counts,true,512,JSON_THROW_ON_ERROR);
        return ['denominations'=>is_array($counts)?$counts:[], 'total'=>(float)$record['denomination_total'],
            'notes_total'=>(float)$record['notes_total'],'coins_total'=>(float)$record['coins_total'],
            'status'=>$record['status']];
    }

    private function mutate(int $id,string $revision,?array $values): array
    {
        if($id<=0||!preg_match('/^[a-f0-9]{64}$/',$revision))throw new InvalidArgumentException('Reload the page before changing this submission.');
        $this->conn->begin_transaction();
        try{
            $stmt=$this->conn->prepare('SELECT * FROM payment_analyses WHERE id=? FOR UPDATE');$stmt->bind_param('i',$id);$stmt->execute();$record=$stmt->get_result()->fetch_assoc();$stmt->close();
            if(!$record||!self::canManage($record,$this->actorId,$this->superAdmin))throw new InvalidArgumentException('Submission not found or you do not have permission to change it. Checked submissions are locked; corrections require a Super Admin.');
            if(!hash_equals(self::revision($record),$revision))throw new InvalidArgumentException('This submission has changed. Reload the page before trying again.');
            if($values!==null){
                $stmt=$this->conn->prepare("UPDATE payment_analyses SET denomination_data=?,denomination_total=?,notes_total=?,coins_total=?,status='submitted',approved_by=NULL,approved_at=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=? AND payment_mode='cash'");
                $stmt->bind_param('sdddi',$values['json'],$values['total'],$values['notes'],$values['coins'],$id);$stmt->execute();$stmt->close();
                $after=['denomination_data'=>$values['counts'],'denomination_total'=>$values['total'],'notes_total'=>$values['notes'],'coins_total'=>$values['coins'],'status'=>'submitted'];
            }else{
                $stmt=$this->conn->prepare("DELETE FROM payment_analyses WHERE id=? AND payment_mode='cash'");$stmt->bind_param('i',$id);$stmt->execute();$stmt->close();$after=null;
            }
            $action=$values!==null?'update':'delete';
            $beforeJson=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $afterJson=$after===null?null:json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $stmt=$this->conn->prepare('INSERT INTO payment_analysis_changes(analysis_id,changed_by,action,previous_data,updated_data) VALUES(?,?,?,?,?)');
            $stmt->bind_param('iisss',$id,$this->actorId,$action,$beforeJson,$afterJson);$stmt->execute();$stmt->close();
            $this->conn->commit();return ['success'=>true,'message'=>$values!==null?'Denomination submission updated.':'Denomination submission deleted.'];
        }catch(Throwable $e){$this->conn->rollback();throw $e;}
    }
}
