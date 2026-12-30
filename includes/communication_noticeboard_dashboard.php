<?php
if (empty($communicationContext) || (!$communicationContext['member'] && !$communicationContext['noticeboard'])) return;
try {
    $dashboardPosters=communication_dashboard_posters($conn,$communicationContext);
} catch (Throwable $e) {
    error_log('Dashboard noticeboard: '.$e->getMessage());
    echo '<div class="alert alert-light mb-4">The noticeboard is temporarily unavailable.</div>';
    return;
}
$dashboardBoardUrl=BASE_URL.'/views/'.($communicationContext['member']?'member_communications.php':'church_communications.php').'?type=notice';
?>
<section class="dashboard-noticeboard mb-4" aria-labelledby="dashboardNoticeboardHeading">
  <div class="d-flex align-items-center justify-content-between flex-wrap mb-3">
    <div><h2 class="h5 mb-1" id="dashboardNoticeboardHeading">Church noticeboard</h2><p class="text-muted small mb-0">Latest flyers and posters. Click an image to enlarge it.</p></div>
    <a class="btn btn-sm btn-outline-primary mt-2 mt-sm-0" href="<?= communication_h($dashboardBoardUrl) ?>">Open noticeboard <i class="fas fa-arrow-right ml-1" aria-hidden="true"></i></a>
  </div>
  <div class="church-noticeboard"><div class="noticeboard-sign"><i class="fas fa-thumbtack mr-2" aria-hidden="true"></i>CHURCH NOTICEBOARD</div>
    <div class="noticeboard-pins">
      <?php foreach($dashboardPosters as $poster):
          $posterUrl=BASE_URL.'/views/communication_attachment.php?id='.(int)$poster['id'].'&inline=1';
          $posterExpiry=$poster['expires_at']?strtotime($poster['expires_at']):0;
      ?>
      <article class="pinned-poster" <?= $posterExpiry?'data-communication-expires="'.$posterExpiry.'"':'' ?>>
        <span class="poster-pin" aria-hidden="true"></span>
        <?php if($poster['urgent']):?><span class="poster-urgent">URGENT</span><?php endif;?>
        <button type="button" class="poster-image-button" data-toggle="modal" data-target="#communicationPosterPreview" data-poster-src="<?= communication_h($posterUrl) ?>" data-poster-title="<?= communication_h($poster['title']) ?>" data-poster-expires="<?= $posterExpiry ?>" aria-label="View poster: <?= communication_h($poster['title']) ?>">
          <img loading="lazy" src="<?= communication_h($posterUrl) ?>" alt="<?= communication_h($poster['title']) ?>">
        </button>
        <div class="poster-caption"><h3><?= communication_h($poster['title']) ?></h3>
          <?php if(count($communicationContext['church_ids'])>1):?><small class="d-block font-weight-bold"><?= communication_h($poster['church_name']) ?></small><?php endif;?>
          <small><?= $posterExpiry?'On the board until '.communication_h(date('j M Y, H:i',$posterExpiry)):'Until further notice' ?></small>
        </div>
      </article>
      <?php endforeach;?>
      <div class="noticeboard-empty <?= $dashboardPosters?'d-none':'' ?>" data-communication-empty><i class="fas fa-thumbtack fa-2x mb-3" aria-hidden="true"></i><h3 class="h5">No current posters</h3><p class="mb-0">Church flyers and event posters will appear here when published.</p></div>
    </div>
  </div>
</section>
<?php require __DIR__.'/communication_poster_preview.php'; ?>
