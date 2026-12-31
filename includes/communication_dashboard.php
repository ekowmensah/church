<?php
require __DIR__.'/communication_summary.php';
if (!$communicationContext) return;
$communicationMember=$communicationContext['member'];
$communicationLinks=[
    ['announcement','Announcements','Written church updates','fas fa-bullhorn',($communicationMember?'member_communications.php':'church_communications.php').'?type=announcement',$communicationMember||$communicationContext['announcements']],
    ['notice','Noticeboard','Flyers and posters','fas fa-thumbtack',($communicationMember?'member_communications.php':'church_communications.php').'?type=notice',$communicationMember||$communicationContext['noticeboard']],
    ['event','Event Board','Upcoming church events','fas fa-calendar-alt','event_board.php',$communicationContext['event_board']],
    ['chat','Church Chat','Unread messages','fas fa-comments','messages.php',$communicationMember||is_super_admin()||has_permission('use_in_app_messages')],
    ['feedback','Feedbacks','Open feedback','fas fa-comment-dots','communication_feedback.php',$communicationContext['feedback']]
];
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<section class="mb-4" aria-labelledby="communicationDashboardHeading"><h2 class="h5 mb-3" id="communicationDashboardHeading">Communication</h2><div class="communication-dashboard">
<?php foreach($communicationLinks as [$key,$label,$copy,$icon,$url,$visible]):if(!$visible)continue;?><a class="communication-destination" href="<?= BASE_URL ?>/views/<?= communication_h($url) ?>"><i class="<?= $icon ?>" aria-hidden="true"></i><?= communication_badge($key,$communicationCounts[$key]) ?><strong><?= $label ?></strong><small><?= $copy ?></small></a><?php endforeach;?>
</div></section>
