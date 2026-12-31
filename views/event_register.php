<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/member_auth.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/event_board.php';
if (empty($_SESSION['member_id'])) {header('Location: '.BASE_URL.'/login.php');exit;}
$memberId=(int)$_SESSION['member_id'];
$memberStmt=$conn->prepare("SELECT id FROM members WHERE id=? AND status='active' AND is_archived=0 AND church_id>0");
$memberStmt->bind_param('i',$memberId);$memberStmt->execute();$activeMember=$memberStmt->get_result()->fetch_assoc();$memberStmt->close();
if (!$activeMember) {http_response_code(403);exit('Active church membership is required.');}
$eventValue=$_GET['event_id']??$_POST['event_id']??null;
$eventId=is_scalar($eventValue)?(int)filter_var($eventValue,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;
// A member detail page always uses member ownership, including mixed sessions.
$eventService=new EventManagementService($conn,null,$memberId,false);
$event=$eventId>0?$eventService->getEvent($eventId,true):null;
$message='';$error='';
$loadRegistration=static function() use($conn,$eventId,$memberId): ?array {
    $stmt=$conn->prepare('SELECT * FROM event_registrations WHERE event_id=? AND member_id=? LIMIT 1');
    $stmt->bind_param('ii',$eventId,$memberId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();return $row?:null;
};
$registration=$event?$loadRegistration():null;
if (!$event) {http_response_code(404);$error='This event is unavailable in your church.';}
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && $event) {
    if (!csrf_is_valid($_POST['csrf_token']??null)) {http_response_code(419);$error='Your form expired. Refresh the page before trying again.';}
    else try {
        $action=$_POST['action']??'';
        if ($action==='cancel') {
            if (!$registration) throw new RuntimeException('No registration was found.');
            $reason=is_string($_POST['reason']??null)?mb_substr(trim($_POST['reason']),0,500):'';
            $eventService->cancelRegistration((int)$registration['id'],$memberId,false,$reason);
            $message='Your registration has been cancelled.';
        } elseif ($action==='register') {
            $result=$eventService->registerMember($eventId,$memberId,'portal');
            $message=$result['created']?'You are registered. Your place is confirmed.':'You are already registered for this event.';
        } else throw new InvalidArgumentException('Choose a valid registration action.');
        $_SESSION['event_registration_flash']=['member_id'=>$memberId,'event_id'=>$eventId,'message'=>$message];
        header('Location: event_register.php?event_id='.$eventId,true,303);exit;
    } catch (mysqli_sql_exception $e) {error_log('Event registration: '.$e->getMessage());http_response_code(500);$error='We could not save your registration. Please try again.';}
    catch (RuntimeException|InvalidArgumentException $e) {http_response_code(422);$error=$e->getMessage();}
    catch (Throwable $e) {error_log('Event registration: '.$e->getMessage());http_response_code(500);$error='We could not save your registration. Please try again.';}
    $event=$eventService->getEvent($eventId,true);$registration=$event?$loadRegistration():null;
}
$flash=$_SESSION['event_registration_flash']??null;
if (is_array($flash) && ($flash['member_id']??0)===$memberId && ($flash['event_id']??0)===$eventId) {$message=(string)$flash['message'];unset($_SESSION['event_registration_flash']);}
$activeCount=0;$availability=null;$poster=null;$details=[];$canCancel=false;
if ($event) {
    $stmt=$conn->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND registration_status IN ('registered','attended')");
    $stmt->bind_param('i',$eventId);$stmt->execute();$activeCount=(int)$stmt->get_result()->fetch_row()[0];$stmt->close();
    $availability=EventManagementService::registrationAvailability($event,$activeCount);
    $poster=event_board_poster_path((string)($event['photo']??''));
    $stmt=$conn->prepare('SELECT church.name AS church_name,event_type.name AS type_name FROM churches church LEFT JOIN event_types event_type ON event_type.id=? WHERE church.id=?');
    $stmt->bind_param('ii',$event['event_type_id'],$event['church_id']);$stmt->execute();$details=$stmt->get_result()->fetch_assoc()?:[];$stmt->close();
    $canCancel=$registration && $registration['registration_status']==='registered' && !$availability['has_started'] && $event['status']==='active';
}
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$status=$registration['registration_status']??'';
$statusLabels=['registered'=>'Registered','attended'=>'Attendance recorded','cancelled'=>'Registration cancelled','no_show'=>'Marked absent'];
$isActiveRegistration=in_array($status,['registered','attended'],true);
$page_title=$event?$event['name'].' - Event registration':'Event unavailable';
ob_start();
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/event-registration.css">
<main class="event-registration-page">
  <nav class="event-registration-nav" aria-label="Event navigation"><a href="event_board.php"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Event Board</a><a href="member_events.php">Events calendar</a><a href="member_registered_events.php">My registered events</a></nav>
  <?php if($message):?><div class="alert alert-success" role="status"><?= $h($message) ?></div><?php endif;?>
  <?php if($error):?><div class="alert alert-danger" role="alert"><?= $h($error) ?></div><?php endif;?>
  <?php if($event):
    $eventStamp=strtotime($event['event_date'].' '.$event['event_time']);
    $posterUrl=BASE_URL.'/views/event_poster.php?id='.$eventId;
  ?>
  <header class="communication-hero mb-4"><div><small><?= $h($details['type_name']??'CHURCH EVENT') ?></small><h1><?= $h($event['name']) ?></h1><p><?= $h($details['church_name']??'') ?></p></div><span class="event-registration-state"><?= $event['status']==='cancelled'?'Event cancelled':($availability['has_started']?'Event has started':'Upcoming event') ?></span></header>
  <?php if($event['status']==='cancelled'):?><div class="alert alert-warning" role="status"><strong>This event has been cancelled.</strong><?php if($event['cancellation_reason']):?> <?= $h($event['cancellation_reason']) ?><?php endif;?> Registrations are closed.</div><?php endif;?>
  <div class="event-registration-layout">
    <section class="event-registration-details" aria-label="Event details">
      <?php if($poster):?><button type="button" class="event-registration-poster" data-toggle="modal" data-target="#communicationPosterPreview" data-poster-src="<?= $h($posterUrl) ?>" data-poster-title="<?= $h($event['name']) ?>" aria-label="Enlarge poster: <?= $h($event['name']) ?>"><img src="<?= $h($posterUrl) ?>" alt="<?= $h($event['name']) ?> poster"><span><i class="fas fa-expand-alt mr-1" aria-hidden="true"></i>Enlarge poster</span></button><?php else:?><div class="event-registration-date-art"><i class="far fa-calendar-alt" aria-hidden="true"></i><strong><?= date('d',$eventStamp) ?></strong><span><?= date('F Y',$eventStamp) ?></span></div><?php endif;?>
      <div class="event-registration-facts"><div><i class="far fa-calendar-alt" aria-hidden="true"></i><div><small>Date</small><strong><?= date('l, j F Y',$eventStamp) ?></strong></div></div><div><i class="far fa-clock" aria-hidden="true"></i><div><small>Time</small><strong><?= date('g:i A',$eventStamp) ?></strong></div></div><div class="event-registration-venue"><i class="fas fa-map-marker-alt" aria-hidden="true"></i><div><small>Venue</small><strong><?= $h($event['location']) ?></strong></div></div></div>
      <section class="event-registration-about"><h2 class="h5">About this event</h2><div><?= $h($event['description']?:'Further details will be shared by the church.') ?></div></section>
    </section>
    <aside class="event-registration-summary" aria-labelledby="registrationSummaryTitle">
      <h2 class="h5" id="registrationSummaryTitle">Your registration</h2>
      <?php if($registration):?><div class="event-registration-ticket <?= $isActiveRegistration?'confirmed':'' ?>"><i class="fas <?= $isActiveRegistration?'fa-check-circle':'fa-info-circle' ?>" aria-hidden="true"></i><strong><?= $h($statusLabels[$status]??ucfirst($status)) ?></strong><small>Reference: EVT-<?= $eventId ?>-<?= (int)$registration['id'] ?></small><?php if($registration['registered_at']):?><small>Registered <?= $h(date('j M Y, g:i A',strtotime($registration['registered_at']))) ?></small><?php endif;?></div><?php else:?><p class="text-muted">You have not registered for this event yet.</p><?php endif;?>
      <div class="event-registration-capacity"><div class="d-flex justify-content-between"><strong><?= number_format($activeCount) ?> registered</strong><span><?= $availability['capacity']?'of '.number_format($availability['capacity']).' places':'No capacity limit' ?></span></div><?php if($availability['capacity']):?><progress max="<?= $availability['capacity'] ?>" value="<?= min($activeCount,$availability['capacity']) ?>" aria-label="Event registration capacity"></progress><small><?= number_format($availability['remaining']) ?> place<?= $availability['remaining']===1?'':'s' ?> remaining</small><?php endif;?></div>
      <?php if($event['registration_deadline']):?><p class="small text-muted"><i class="far fa-clock mr-1" aria-hidden="true"></i>Registration closes <?= $h(date('j M Y, g:i A',strtotime($event['registration_deadline']))) ?></p><?php endif;?>
      <?php if(!$isActiveRegistration && $availability['can_register']):?><p class="small">Confirm below to reserve your place. You can cancel before the event starts.</p><form method="post" class="event-registration-form"><?= csrf_input() ?><input type="hidden" name="event_id" value="<?= $eventId ?>"><input type="hidden" name="action" value="register"><button type="submit" class="btn btn-primary btn-block"><i class="fas fa-user-plus mr-1" aria-hidden="true"></i><?= $registration?'Register again':'Confirm registration' ?></button></form>
      <?php elseif(!$isActiveRegistration):?><div class="alert alert-light border mb-0" role="status"><?= $h($availability['message']) ?></div><?php endif;?>
      <?php if($canCancel):?><details class="event-registration-cancel mt-3"><summary>Cancel my registration</summary><form method="post" class="event-registration-form mt-3" data-confirm="Cancel your registration for this event?"><?= csrf_input() ?><input type="hidden" name="event_id" value="<?= $eventId ?>"><input type="hidden" name="action" value="cancel"><label class="small" for="cancelReason">Reason (optional)</label><textarea class="form-control mb-2" id="cancelReason" name="reason" rows="2" maxlength="500"></textarea><button type="submit" class="btn btn-outline-danger btn-block">Cancel registration</button></form></details><?php elseif($isActiveRegistration && $availability['has_started']):?><p class="small text-muted mt-3 mb-0">Online cancellation has closed. Contact the church office if your registration needs attention.</p><?php endif;?>
    </aside>
  </div>
  <?php endif;?>
</main>
<?php if($event && $poster) require __DIR__.'/../includes/communication_poster_preview.php'; ?>
<script>
document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('.event-registration-form').forEach(function(form){
        form.addEventListener('submit',function(event){
            if(form.dataset.confirm && !window.confirm(form.dataset.confirm)){event.preventDefault();return;}
            var button=form.querySelector('button[type="submit"]');
            if(button){button.disabled=true;button.textContent='Saving...';form.setAttribute('aria-busy','true');}
        });
    });
});
</script>
<?php $page_content=ob_get_clean();include __DIR__.'/../includes/layout.php';
