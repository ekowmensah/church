<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/member_auth.php';
require_once __DIR__.'/../helpers/event_board.php';

if (!isset($_SESSION['member_id'])) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$page_title = 'Church Events';
$member_id = (int) $_SESSION['member_id'];
// Member pages always use the signed-in member's church, including mixed sessions.
$memberScope=$conn->prepare("SELECT church_id FROM members WHERE id=? AND status='active' AND is_archived=0");
$memberScope->bind_param('i',$member_id);$memberScope->execute();$member=$memberScope->get_result()->fetch_assoc();$memberScope->close();
$church_id=(int)($member['church_id']??0);
if ($church_id<=0) {http_response_code(403);exit('Active church membership is required to view events.');}

// Fetch upcoming events with enhanced data
$today = date('Y-m-d');
$sql = "SELECT e.*, et.name AS type_name,
               (SELECT COUNT(*) FROM event_registrations registration
                 WHERE registration.event_id=e.id AND registration.registration_status IN ('registered','attended')) AS registration_count,
               EXISTS(SELECT 1 FROM event_registrations registration
                 WHERE registration.event_id=e.id AND registration.member_id=?
                   AND registration.registration_status IN ('registered','attended')) AS is_registered
        FROM events e
        LEFT JOIN event_types et ON e.event_type_id=et.id
        WHERE e.church_id=? AND e.status='active' AND e.event_date>=?
        ORDER BY e.event_date ASC,e.event_time ASC";

// Define color mapping for event types
$event_type_colors = [
    'worship' => '#667eea',
    'fellowship' => '#f093fb', 
    'service' => '#4facfe',
    'meeting' => '#43e97b',
    'special' => '#fa709a',
    'mini harvest' => '#ff6b6b',
    'brigade party' => '#4ecdc4',
    'general' => '#6c757d'
];

function getEventTypeColor($type_name, $event_type_colors) {
    if (!$type_name) return '#007bff';
    $key = strtolower(trim($type_name));
    return $event_type_colors[$key] ?? '#007bff';
}

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('Unable to prepare member events query: ' . $conn->error);
    http_response_code(500);
    exit('Church events are temporarily unavailable. Please try again later.');
}

$stmt->bind_param('iis', $member_id, $church_id, $today);
$stmt->execute();
$events = $stmt->get_result();
$stmt->close();

// Calculate event statistics
$total_events = 0;
$registered_events = 0;
$upcoming_this_week = 0;
$next_week = date('Y-m-d', strtotime('+6 days'));

if ($events && $events->num_rows > 0) {
    $events_array = [];
    while ($event = $events->fetch_assoc()) {
        $event['poster_url']=event_board_poster_path((string)($event['photo']??'')) ? BASE_URL.'/views/event_poster.php?id='.(int)$event['id'] : null;
        $events_array[] = $event;
        $total_events++;
        if ($event['is_registered']) {
            $registered_events++;
        }
        if ($event['event_date'] <= $next_week) {
            $upcoming_this_week++;
        }
    }
    // Reset for display
    $events = $events_array;
} else {
    $events = [];
}

// The list and calendar intentionally share this already-authorized dataset.
// Keeping one source prevents a separate AJAX permission/session failure from
// making an event visible in the list but absent from the calendar.
$calendar_events = [];
foreach ($events as $event) {
    $start = (string) $event['event_date'];
    if (!empty($event['event_time'])) {
        $start .= 'T' . $event['event_time'];
    }

    $photo_url = $event['poster_url'];

    $calendar_events[] = [
        'id' => (int) $event['id'],
        'title' => (string) $event['name'],
        'start' => $start,
        'allDay' => empty($event['event_time']),
        'url' => BASE_URL . '/views/event_register.php?event_id=' . (int) $event['id'],
        'backgroundColor' => getEventTypeColor($event['type_name'] ?? null, $event_type_colors),
        'borderColor' => getEventTypeColor($event['type_name'] ?? null, $event_type_colors),
        'extendedProps' => [
            'location' => (string) ($event['location'] ?? ''),
            'photo_url' => $photo_url,
            'is_registered' => !empty($event['is_registered']),
        ],
    ];
}

ob_start();
?>

<div class="member-events-page">
<!-- Page Header with Gradient Background -->
<div class="content-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; margin: -20px -20px 30px -20px; padding: 40px 30px;">
    <div class="container-fluid">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="mb-2 font-weight-bold">
                    <i class="fas fa-calendar-alt mr-3"></i>
                    Church Events
                </h1>
                <p class="mb-0 opacity-75">Discover and register for upcoming church events and activities</p>
            </div>
            <div class="col-md-4 text-md-right mt-3 mt-md-0">
                <a href="event_board.php" class="btn btn-outline-light mb-2"><i class="fas fa-images mr-1"></i>Event Board</a>
                <a href="member_registered_events.php" class="btn btn-light btn-lg shadow-sm">
                    <i class="fas fa-list mr-2"></i>My Registered Events
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container-fluid">
    <!-- Event Statistics Cards -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <div class="card-body text-white text-center">
                    <div class="mb-2">
                        <i class="fas fa-calendar-check" style="font-size: 2.5rem; opacity: 0.8;"></i>
                    </div>
                    <h3 class="mb-1 font-weight-bold"><?= $total_events ?></h3>
                    <p class="mb-0 small opacity-75">Total Upcoming Events</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #f093fb, #f5576c);">
                <div class="card-body text-white text-center">
                    <div class="mb-2">
                        <i class="fas fa-user-check" style="font-size: 2.5rem; opacity: 0.8;"></i>
                    </div>
                    <h3 class="mb-1 font-weight-bold"><?= $registered_events ?></h3>
                    <p class="mb-0 small opacity-75">My Registrations</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #4facfe, #00f2fe);">
                <div class="card-body text-white text-center">
                    <div class="mb-2">
                        <i class="fas fa-clock" style="font-size: 2.5rem; opacity: 0.8;"></i>
                    </div>
                    <h3 class="mb-1 font-weight-bold"><?= $upcoming_this_week ?></h3>
                    <p class="mb-0 small opacity-75">Next 7 Days</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="card h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #43e97b, #38f9d7);">
                <div class="card-body text-white text-center">
                    <div class="mb-2">
                        <i class="fas fa-calendar-day" style="font-size: 2.5rem; opacity: 0.8;"></i>
                    </div>
                    <h3 class="mb-1 font-weight-bold"><?= date('d') ?></h3>
                    <p class="mb-0 small opacity-75"><?= date('M Y') ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Calendar and Events Section -->
    <div class="row">
        <div class="col-lg-8 mb-4">
            <!-- Enhanced Calendar -->
            <?php include __DIR__.'/partials/event_calendar.php'; ?>
        </div>
        
        <div class="col-lg-4 mb-4">
            <!-- Upcoming Events List -->
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 pb-0">
                    <div class="d-flex align-items-center justify-content-between">
                        <h5 class="mb-0 font-weight-bold text-dark">
                            <i class="fas fa-list-ul mr-2 text-primary"></i>
                            Upcoming Events
                        </h5>
                        <small class="text-muted"><?= count($events) ?> events</small>
                    </div>
                </div>
                <div class="card-body pt-3" style="max-height: 500px; overflow-y: auto;">
                    <?php if (!empty($events)): ?>
                        <?php foreach (array_slice($events, 0, 10) as $event): ?>
                            <div class="event-item mb-3 p-3 border rounded" style="border-left: 4px solid <?= getEventTypeColor($event['type_name'], $event_type_colors) ?>; transition: all 0.3s ease;" 
                                 onmouseover="this.style.backgroundColor='#f8f9fa'; this.style.transform='translateX(5px)'" 
                                 onmouseout="this.style.backgroundColor=''; this.style.transform='translateX(0)'">
                                <?php if($event['poster_url']):?><button type="button" class="member-event-poster" data-toggle="modal" data-target="#communicationPosterPreview" data-poster-src="<?= htmlspecialchars($event['poster_url'],ENT_QUOTES,'UTF-8') ?>" data-poster-title="<?= htmlspecialchars($event['name'],ENT_QUOTES,'UTF-8') ?>" aria-label="Enlarge poster: <?= htmlspecialchars($event['name'],ENT_QUOTES,'UTF-8') ?>"><img loading="lazy" src="<?= htmlspecialchars($event['poster_url'],ENT_QUOTES,'UTF-8') ?>" alt="<?= htmlspecialchars($event['name'],ENT_QUOTES,'UTF-8') ?> poster"></button><?php endif;?>
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="mb-1 font-weight-bold text-dark"><?= htmlspecialchars($event['name']) ?></h6>
                                    <?php if ($event['is_registered']): ?>
                                        <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Registered</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small mb-2">
                                    <div class="mb-1">
                                        <i class="fas fa-calendar mr-1"></i>
                                        <?= date('M j, Y', strtotime($event['event_date'])) ?>
                                        <?php if ($event['event_time']): ?>
                                            <i class="fas fa-clock ml-2 mr-1"></i>
                                            <?= date('g:i A', strtotime($event['event_time'])) ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($event['location']): ?>
                                        <div class="mb-1">
                                            <i class="fas fa-map-marker-alt mr-1"></i>
                                            <?= htmlspecialchars($event['location']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($event['type_name']): ?>
                                        <div class="mb-1">
                                            <i class="fas fa-tag mr-1"></i>
                                            <span class="badge badge-light" style="background-color: <?= getEventTypeColor($event['type_name'], $event_type_colors) ?>; color: white;">
                                                <?= htmlspecialchars($event['type_name']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($event['description']): ?>
                                    <p class="text-muted small mb-2"><?= htmlspecialchars(mb_substr($event['description'], 0, 100)) ?><?= mb_strlen($event['description']) > 100 ? '...' : '' ?></p>
                                <?php endif; ?>
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-muted">
                                        <i class="fas fa-users mr-1"></i>
                                        <?= number_format((int)$event['registration_count']) ?> registered
                                    </small>
                                    <a href="event_register.php?event_id=<?= $event['id'] ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-eye mr-1"></i>View Details
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (count($events) > 10): ?>
                            <div class="text-center mt-3">
                                <small class="text-muted">Showing first 10 of <?= count($events) ?> events</small><br><a class="btn btn-sm btn-outline-primary mt-2" href="event_board.php">Browse all event posters</a>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <div class="mb-3">
                                <i class="fas fa-calendar-times text-muted" style="font-size: 3rem;"></i>
                            </div>
                            <h6 class="text-muted mb-2">No Upcoming Events</h6>
                            <p class="text-muted small mb-0">Check back later for new events and activities.</p><a href="event_board.php?period=past" class="btn btn-sm btn-outline-primary mt-3">View past events</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

</div>
<?php require __DIR__.'/../includes/communication_poster_preview.php'; ?>
<style>
.member-event-poster{float:left;width:84px;height:112px;margin:0 .75rem .5rem 0;padding:0;border:1px solid #dce5e5;border-radius:8px;overflow:hidden;background:#f0f5f2;cursor:zoom-in}
.member-event-poster img{width:100%;height:100%;object-fit:contain;display:block}
.member-event-poster:focus-visible{outline:3px solid #21746d;outline-offset:2px}
.member-events-page .event-item:after{content:"";display:block;clear:both}
.member-events-page .event-item:hover {
    cursor: pointer;
    box-shadow: 0 4px 8px rgba(0,0,0,0.1) !important;
}

.member-events-page .card {
    transition: all 0.3s ease;
}

.member-events-page .card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1) !important;
}

.opacity-75 {
    opacity: 0.75;
}

@media (max-width: 768px) {
    .content-header {
        margin: -15px -15px 20px -15px !important;
        padding: 30px 20px !important;
    }
    
    .event-item {
        margin-bottom: 15px !important;
    }
}
</style>

<?php
$page_content = ob_get_clean();
include __DIR__.'/../includes/layout.php';

