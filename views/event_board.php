<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/communication.php';
require_once __DIR__.'/../helpers/event_board.php';
require_login();
try {$boardContext=event_board_context($conn);}
catch (InvalidArgumentException $e) {http_response_code(403);require __DIR__.'/errors/403.php';exit;}
$past=($_GET['period']??'')==='past';
$search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,100):'';
$board=$boardContext['service']->listBoardEvents($past,$search,max(1,(int)($_GET['page']??1)));
$canCreate=!$boardContext['member'] && ($boardContext['super'] || has_permission('create_event'));
$canEdit=!$boardContext['member'] && ($boardContext['super'] || has_permission('edit_event'));
$boardLink=static fn($page)=>'event_board.php?'.http_build_query(['period'=>$past?'past':'upcoming','q'=>$search,'page'=>$page]);
$page_title='Event Board';ob_start();
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/event-board.css">
<main class="event-board-workspace">
  <header class="communication-hero mb-4"><div><small>COMMUNICATION / EVENTS</small><h1>Event Board</h1><p>Discover what's happening at church. Click a poster to take a closer look.</p></div>
    <?php if($canCreate):?><a class="btn btn-light" href="event_form.php?return=board"><i class="fas fa-plus mr-1" aria-hidden="true"></i>Add event &amp; poster</a><?php endif;?>
  </header>
  <?php if(isset($_GET['saved'])):?><div class="alert alert-success" role="status">Event saved. Upcoming events appear on the board automatically.</div><?php endif;?>
  <div class="event-board-toolbar mb-4">
    <nav class="btn-group" aria-label="Event period"><a class="btn btn-<?= $past?'outline-primary':'primary' ?>" href="event_board.php" <?= !$past?'aria-current="page"':'' ?>>Upcoming</a><a class="btn btn-<?= $past?'primary':'outline-primary' ?>" href="event_board.php?period=past" <?= $past?'aria-current="page"':'' ?>>Past events</a></nav>
    <form method="get" class="event-board-search"><input type="hidden" name="period" value="<?= $past?'past':'upcoming' ?>"><label class="sr-only" for="eventBoardSearch">Search by event or venue</label><input type="search" class="form-control" id="eventBoardSearch" name="q" maxlength="100" value="<?= communication_h($search) ?>" placeholder="Search event or venue"><button class="btn btn-outline-primary">Search</button><?php if($search!==''):?><a class="btn btn-link" href="event_board.php?period=<?= $past?'past':'upcoming' ?>">Clear</a><?php endif;?></form>
  </div>
  <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0"><?= $past?'Past events':'Upcoming events' ?></h2><span class="text-muted small"><?= number_format($board['total']) ?> event<?= $board['total']===1?'':'s' ?></span></div>
  <?php if(!$board['events']):?><div class="event-board-empty"><i class="far fa-calendar-alt fa-3x mb-3" aria-hidden="true"></i><h3 class="h5"><?= $search!==''?'No matching events':'No '.($past?'past':'upcoming').' events yet' ?></h3><p class="mb-0"><?= $search!==''?'Try another event name or venue.':'Published church events will appear here with their posters and details.' ?></p></div><?php endif;?>
  <div class="event-board-grid">
    <?php foreach($board['events'] as $event):
      $eventDate=strtotime($event['event_date']);
      $poster=event_board_poster_path((string)$event['photo']);
      $posterUrl=BASE_URL.'/views/event_poster.php?id='.(int)$event['id'];
    ?>
    <article class="event-board-card">
      <?php if($poster):?><button type="button" class="event-board-image" data-toggle="modal" data-target="#communicationPosterPreview" data-poster-src="<?= communication_h($posterUrl) ?>" data-poster-title="<?= communication_h($event['name']) ?>" aria-label="Enlarge poster: <?= communication_h($event['name']) ?>"><img loading="lazy" src="<?= communication_h($posterUrl) ?>" alt="<?= communication_h($event['name']) ?> poster"><span class="event-board-enlarge"><i class="fas fa-expand-alt mr-1" aria-hidden="true"></i>Enlarge poster</span></button>
      <?php else:?><div class="event-board-placeholder"><span><?= communication_h($event['type_name'] ?: 'CHURCH EVENT') ?></span><strong><?= date('d',$eventDate) ?></strong><span><?= date('F Y',$eventDate) ?></span><h3><?= communication_h($event['name']) ?></h3><small>Poster to follow</small></div><?php endif;?>
      <div class="event-board-card-body">
        <div class="event-board-date"><i class="far fa-calendar-alt mr-1" aria-hidden="true"></i><?= date('D, j M Y',$eventDate) ?> <span>&middot; <?= communication_h(substr($event['event_time'],0,5)) ?></span></div>
        <h3><?= communication_h($event['name']) ?></h3>
        <p class="event-board-venue"><i class="fas fa-map-marker-alt mr-1" aria-hidden="true"></i><?= communication_h($event['location']) ?></p>
        <?php if($boardContext['super']):?><p class="small text-muted mb-2"><?= communication_h($event['church_name']) ?></p><?php endif;?>
        <?php if($event['description']):?><details class="event-board-details"><summary>Event details</summary><div><?= communication_h($event['description']) ?></div></details><?php endif;?>
        <div class="event-board-actions">
          <?php if($boardContext['member'] && !$past):?><a class="btn btn-sm btn-primary" href="event_register.php?event_id=<?= (int)$event['id'] ?>">View event<?= $event['registration_enabled']?' / Register':'' ?></a><?php endif;?>
          <?php if($canEdit):?><a class="btn btn-sm btn-outline-primary" href="event_form.php?id=<?= (int)$event['id'] ?>&amp;return=board"><i class="fas fa-pen mr-1" aria-hidden="true"></i>Edit event / poster</a><?php endif;?>
        </div>
      </div>
    </article>
    <?php endforeach;?>
  </div>
  <?php if($board['pages']>1):?><nav class="d-flex justify-content-between align-items-center mt-4" aria-label="Event Board pages"><span>Page <?= $board['page'] ?> of <?= $board['pages'] ?></span><div><?php if($board['page']>1):?><a class="btn btn-outline-primary mr-2" href="<?= communication_h($boardLink($board['page']-1)) ?>">Previous</a><?php endif;?><?php if($board['page']<$board['pages']):?><a class="btn btn-outline-primary" href="<?= communication_h($boardLink($board['page']+1)) ?>">Next</a><?php endif;?></div></nav><?php endif;?>
</main>
<?php require __DIR__.'/../includes/communication_poster_preview.php'; ?>
<?php $page_content=ob_get_clean();require __DIR__.'/../includes/layout.php';
