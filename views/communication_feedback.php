<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/communication.php';
require_login();
$context=communication_context($conn);
if (!$context['feedback']) {http_response_code(403);require __DIR__.'/errors/403.php';exit;}
$ids=$context['church_ids'];if(!$ids){http_response_code(403);exit('No authorized church is available.');}
$isMember=$context['member'];$actorId=$context['actor_id'];
$marks=implode(',',array_fill(0,count($ids),'?'));$types=str_repeat('i',count($ids));$params=$ids;
$scope="feedback.church_id IN ($marks)";
if($isMember){$scope.=' AND feedback.member_id=?';$types.='i';$params[]=$actorId;}
$id=max(0,(int)($_GET['id']??0));$thread=null;$error='';
if($id){
    $stmt=$conn->prepare("SELECT feedback.*,CONCAT_WS(' ',member.first_name,member.middle_name,member.last_name) member_name,member.crn,church.name church_name FROM communication_feedback feedback JOIN members member ON member.id=feedback.member_id JOIN churches church ON church.id=feedback.church_id WHERE $scope AND feedback.id=?");
    $threadParams=array_merge($params,[$id]);$threadTypes=$types.'i';$stmt->bind_param($threadTypes,...$threadParams);$stmt->execute();$thread=$stmt->get_result()->fetch_assoc();$stmt->close();
    if(!$thread){http_response_code(404);exit('Feedback not found.');}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!csrf_is_valid($_POST['csrf_token']??null)){http_response_code(419);exit('Your form expired. Refresh and try again.');}
    $action=(string)($_POST['action']??'');
    if (!$isMember && in_array($action,['reply','status'],true) && !$context['feedback_reply']) {http_response_code(403);exit('You do not have permission to respond to feedback.');}
    try{
        if($action==='create'&&$isMember){
            $title=trim((string)($_POST['title']??''));$message=trim((string)($_POST['message']??''));
            if($title===''||mb_strlen($title)>200||$message===''||mb_strlen($message)>10000)throw new InvalidArgumentException('Enter a title (up to 200 characters) and feedback (up to 10,000 characters).');
            $churchId=$ids[0];$stmt=$conn->prepare('INSERT INTO communication_feedback(church_id,member_id,title,message) VALUES(?,?,?,?)');$stmt->bind_param('iiss',$churchId,$actorId,$title,$message);$stmt->execute();$newId=(int)$stmt->insert_id;$stmt->close();
            header('Location: communication_feedback.php?id='.$newId.'&saved=1');exit;
        }
        if($thread&&$action==='reply'){
            $message=trim((string)($_POST['message']??''));
            if($message===''||mb_strlen($message)>10000)throw new InvalidArgumentException('Enter a reply of up to 10,000 characters.');
            $sender=$isMember?'member':'user';
            $conn->begin_transaction();
            try{
                $stmt=$conn->prepare('INSERT INTO communication_feedback_replies(feedback_id,sender_type,sender_id,message) VALUES(?,?,?,?)');$stmt->bind_param('isis',$id,$sender,$actorId,$message);$stmt->execute();$stmt->close();
                $stmt=$conn->prepare("UPDATE communication_feedback SET status='open',updated_at=NOW() WHERE id=?");$stmt->bind_param('i',$id);$stmt->execute();$stmt->close();$conn->commit();
            }catch(Throwable $e){$conn->rollback();throw $e;}
            header('Location: communication_feedback.php?id='.$id.'&saved=1');exit;
        }
        if($thread&&!$isMember&&$action==='status'){
            $status=($_POST['status']??'')==='resolved'?'resolved':'open';
            $stmt=$conn->prepare('UPDATE communication_feedback SET status=?,updated_at=NOW() WHERE id=?');$stmt->bind_param('si',$status,$id);$stmt->execute();$stmt->close();header('Location: communication_feedback.php?id='.$id.'&saved=1');exit;
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Communication feedback: '.$e->getMessage());$error='Unable to save your feedback. Please try again.';}
}
$status=in_array($_GET['status']??'',['open','resolved'],true)?$_GET['status']:'';
$filter=$status?' AND feedback.status=?':'';$listParams=$params;$listTypes=$types;
if($status){$listParams[]=$status;$listTypes.='s';}
$stmt=$conn->prepare("SELECT COUNT(*) total FROM communication_feedback feedback WHERE $scope $filter");$stmt->bind_param($listTypes,...$listParams);$stmt->execute();$total=(int)$stmt->get_result()->fetch_assoc()['total'];$stmt->close();
$page=max(1,min((int)($_GET['page']??1),max(1,(int)ceil($total/20))));$offset=($page-1)*20;
$stmt=$conn->prepare("SELECT feedback.id,feedback.title,feedback.status,feedback.created_at,feedback.updated_at,CONCAT_WS(' ',member.first_name,member.last_name) member_name,church.name church_name FROM communication_feedback feedback JOIN members member ON member.id=feedback.member_id JOIN churches church ON church.id=feedback.church_id WHERE $scope $filter ORDER BY feedback.updated_at DESC,feedback.id DESC LIMIT 20 OFFSET ?");
$listTypes.='i';$listParams[]=$offset;$stmt->bind_param($listTypes,...$listParams);$stmt->execute();$items=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
$replies=[];if($thread){$stmt=$conn->prepare('SELECT sender_type,message,created_at FROM communication_feedback_replies WHERE feedback_id=? ORDER BY id');$stmt->bind_param('i',$id);$stmt->execute();$replies=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();}
$page_title='Feedbacks';ob_start();
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<header class="communication-hero mb-4"><div><small>COMMUNICATION / FEEDBACKS</small><h1><?= $isMember?'Your voice matters':'Member feedback inbox' ?></h1><p><?= $isMember?'Share a suggestion, question or concern with the church administration.':'Review, respond to and resolve feedback from your church members.' ?></p></div><?php if($thread):?><a class="btn btn-light" href="communication_feedback.php">All feedbacks</a><?php endif;?></header>
<?php if($error):?><div class="alert alert-danger" role="alert"><?= communication_h($error) ?></div><?php elseif(isset($_GET['saved'])):?><div class="alert alert-success">Feedback updated.</div><?php endif;?>
<?php if($thread):?>
<div class="card shadow-sm mb-4"><div class="card-header d-flex justify-content-between"><div><h2 class="h5"><?= communication_h($thread['title']) ?></h2><small><?= communication_h($thread['member_name']) ?> · <?= communication_h($thread['church_name']) ?></small></div><span class="badge badge-<?= $thread['status']==='resolved'?'success':'info' ?> align-self-start"><?= communication_h(ucfirst($thread['status'])) ?></span></div><div class="card-body">
<div class="feedback-history" tabindex="0" role="region" aria-label="Feedback conversation"><article class="feedback-message"><small class="text-muted">Member · <?= communication_h($thread['created_at']) ?></small><div class="communication-message"><?= communication_h($thread['message']) ?></div></article><?php foreach($replies as $reply):?><article class="feedback-message <?= $reply['sender_type']==='user'?'staff':'' ?>"><small class="text-muted"><?= $reply['sender_type']==='user'?'Church administration':'Member' ?> · <?= communication_h($reply['created_at']) ?></small><div class="communication-message"><?= communication_h($reply['message']) ?></div></article><?php endforeach;?></div>
<?php if($context['feedback_reply']):?><form method="post" class="mt-3"><?= csrf_input() ?><input type="hidden" name="action" value="reply"><label for="reply" class="font-weight-bold">Reply</label><textarea class="form-control mb-2" id="reply" name="message" rows="3" maxlength="10000" required><?= communication_h($_POST['message']??'') ?></textarea><small class="text-muted d-block mb-2">A new reply reopens resolved feedback.</small><button class="btn btn-primary">Send reply</button></form><?php endif;?>
<?php if(!$isMember && $context['feedback_reply']):?><form method="post" class="mt-3"><?= csrf_input() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $thread['status']==='resolved'?'open':'resolved' ?>"><button class="btn btn-outline-secondary"><?= $thread['status']==='resolved'?'Reopen feedback':'Mark resolved' ?></button></form><?php endif;?></div></div>
<?php elseif($isMember):?>
<div class="card shadow-sm mb-4"><div class="card-header"><h2 class="h5 mb-0">New feedback</h2></div><div class="card-body"><form method="post"><?= csrf_input() ?><input type="hidden" name="action" value="create"><div class="form-group"><label for="feedbackTitle">Title *</label><input class="form-control" id="feedbackTitle" name="title" required maxlength="200" value="<?= communication_h($_POST['title']??'') ?>"></div><div class="form-group"><label for="feedbackMessage">Your feedback *</label><textarea class="form-control" id="feedbackMessage" name="message" rows="4" maxlength="10000" required><?= communication_h($_POST['message']??'') ?></textarea></div><button class="btn btn-primary">Submit feedback</button></form></div></div><?php endif;?>
<div class="card"><div class="card-header"><h2 class="h5">Feedback history</h2><form method="get" class="form-inline"><label for="status" class="mr-2">Status</label><select class="form-control form-control-sm mr-2" id="status" name="status"><option value="">All</option><?php foreach(['open','resolved'] as $value):?><option value="<?= $value ?>" <?= $status===$value?'selected':'' ?>><?= ucfirst($value) ?></option><?php endforeach;?></select><button class="btn btn-sm btn-outline-primary">Filter</button></form></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Title</th><?php if(!$isMember):?><th>Member / church</th><?php endif;?><th>Status</th><th>Updated</th></tr></thead><tbody><?php foreach($items as $item):?><tr><td><a href="communication_feedback.php?id=<?= (int)$item['id'] ?>"><?= communication_h($item['title']) ?></a></td><?php if(!$isMember):?><td><?= communication_h($item['member_name']) ?><br><small><?= communication_h($item['church_name']) ?></small></td><?php endif;?><td><?= communication_h(ucfirst($item['status'])) ?></td><td><?= communication_h($item['updated_at']) ?></td></tr><?php endforeach;?></tbody></table><?php if(!$items):?><p class="p-3 text-muted">No feedback matches this view.</p><?php endif;?></div><div class="card-body d-flex justify-content-between"><small><?= $total ?> feedbacks</small><div><?php if($page>1):?><a class="btn btn-sm btn-light" href="?status=<?= communication_h($status) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif;?><?php if($offset+20<$total):?><a class="btn btn-sm btn-light" href="?status=<?= communication_h($status) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif;?></div></div></div>
<p class="small mt-3"><a href="<?= $isMember?'memberfeedback_my.php':'memberfeedback_list.php' ?>">Previous feedback conversations</a></p>
<?php $page_content=ob_get_clean();require __DIR__.'/../includes/layout.php';
