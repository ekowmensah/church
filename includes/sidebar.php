<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
global $conn;
//if (session_status() === PHP_SESSION_NONE) session_start();

// Super admin detection
$is_super_admin = is_super_admin();

// Fetch menu items from DB
$stmt = $conn->prepare("SELECT * FROM menu_items WHERE is_active = 1 ORDER BY menu_group, sort_order");
$stmt->execute();
$result = $stmt->get_result();
$menu = [];
while ($row = $result->fetch_assoc()) {
    $menu[$row['menu_group']][] = $row;
}
$stmt->close();

// Get user permissions
$user_permissions = $is_super_admin ? null : array_values(array_filter(array_column(get_user_permissions(), 'name')));

require __DIR__.'/communication_summary.php';
$menu['Communication'] = [
 ['url'=>'views/church_communications.php?type=announcement','label'=>'Announcements','icon'=>'fas fa-bullhorn','permission_name'=>'edit_church','communication_key'=>'announcement'],
 ['url'=>'views/church_communications.php?type=notice','label'=>'Noticeboard','icon'=>'fas fa-thumbtack','permission_name'=>'edit_church','communication_key'=>'notice'],
 ['url'=>'views/messages.php','label'=>'Church Chat','icon'=>'fas fa-comments','permission_name'=>'use_in_app_messages','communication_key'=>'chat'],
 ['url'=>'views/communication_feedback.php','label'=>'Feedbacks','icon'=>'fas fa-comment-dots','permission_name'=>'view_feedback_report','communication_key'=>'feedback']
];

$hasCashReviewMenuItem = false;
foreach ($menu as $items) {
  foreach ($items as $item) {
    if (($item['url'] ?? '') === 'views/payments_statistics.php?cash_review=1') {
      $hasCashReviewMenuItem = true;
      break 2;
    }
  }
}
$canViewCashReviewByServingRole = false;
if (!$is_super_admin && $hasCashReviewMenuItem
  && !in_array('view_cash_analysis_review', $user_permissions, true)
  && !empty($_SESSION['user_id'])) {
  $cashReviewStmt = $conn->prepare(
    "SELECT EXISTS (
      SELECT 1
        FROM users user_account
        JOIN member_roles_of_serving member_role ON member_role.member_id = user_account.member_id
        JOIN roles_of_serving serving_role ON serving_role.id = member_role.role_id
       WHERE user_account.id = ? AND user_account.status = 'active'
         AND UPPER(TRIM(serving_role.name)) IN ('CASH CHECKER', 'CASH CHECKERS')
    )"
  );
  $currentUserId = (int) $_SESSION['user_id'];
  $cashReviewStmt->bind_param('i', $currentUserId);
  $cashReviewStmt->execute();
  $cashReviewStmt->bind_result($canViewCashReviewByServingRole);
  $cashReviewStmt->fetch();
  $cashReviewStmt->close();
  $canViewCashReviewByServingRole = (bool) $canViewCashReviewByServingRole;
}
$can_view_menu_item = static function (array $item) use ($is_super_admin, $user_permissions, $canViewCashReviewByServingRole): bool {
    if ($is_super_admin) return true;
    if (!is_array($user_permissions)) return false;
    if (in_array((string) ($item['permission_name'] ?? ''), $user_permissions, true)) return true;

  if (($item['url'] ?? '') === 'views/payments_statistics.php?cash_review=1') {
    return $canViewCashReviewByServingRole;
  }

    // The Asset Approval Queue combines two independently governed decision
    // types. The destination still enforces the appropriate permission for
    // every row; this OR only makes the shared queue discoverable.
    if (($item['url'] ?? '') === 'views/asset_approval_list.php') {
        return (bool) array_intersect(
            ['approve_asset_request', 'request_asset_approval', 'approve_asset_use_request'],
            $user_permissions
        );
    }
    return false;
};

// Branding: logo, name, address
$logo_path = BASE_URL . '/uploads/logo.png';
$church_name = 'MyFreeman';
$church_address = '';
if (isset($_SESSION['church_id'])) {
    $addressColumnResult = $conn->query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'churches' AND COLUMN_NAME = 'address' LIMIT 1");
    $addressExpression = $addressColumnResult && $addressColumnResult->num_rows > 0
        ? 'address'
        : "'' AS address";
    $stmt = $conn->prepare("SELECT name, {$addressExpression}, logo FROM churches WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $_SESSION['church_id']);
    $stmt->execute();
    $stmt->bind_result($db_name, $db_address, $db_logo);
    if ($stmt->fetch()) {
        if ($db_logo && file_exists(__DIR__.'/../uploads/'.$db_logo)) {
            $logo_path = BASE_URL.'/uploads/'.rawurlencode($db_logo);
        }
        if ($db_name) $church_name = $db_name;
        if ($db_address) $church_address = $db_address;
    }
    $stmt->close();
}

// Current URL for active state
$current_url = $_SERVER['REQUEST_URI'] ?? '';
?>
<style>
  .main-sidebar {
    background: linear-gradient(180deg, #23272b 0%, #343a40 100%);
    box-shadow: 2px 0 8px rgba(0,0,0,0.07);
    transition: transform 0.3s;
    height: 100vh;
    display: flex;
    flex-direction: column;
  }
  .sidebar {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    padding-bottom: 2rem;
  }
  .sidebar::-webkit-scrollbar {
    width: 6px;
  }
  .sidebar::-webkit-scrollbar-track {
    background: rgba(255,255,255,0.1);
  }
  .sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.3);
    border-radius: 3px;
  }
  .sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(255,255,255,0.5);
  }
  .sidebar-brand {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 1.1rem 0.5rem 0.7rem 0.5rem;
    background: #1a1d20;
    border-bottom: 1px solid #222;
    margin-bottom: 0.5em;
  }
  .sidebar-brand img {
    max-height: 48px;
    margin-bottom: 0.4em;
    border-radius: 7px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    background: #fff;
    padding: 2px;
  }
  .sidebar-brand .church-name {
    color: #fff;
    font-size: 1.15em;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-align: center;
    margin-bottom: 0.15em;
    line-height: 1.2;
    word-break: break-word;
  }
  .sidebar-brand .church-address {
    color: #b0b7be;
    font-size: 0.98em;
    font-weight: 400;
    text-align: center;
    opacity: 0.85;
    margin-bottom: 0.1em;
    line-height: 1.15;
    word-break: break-word;
  }
  .sidebar-heading {
    color: #b0b7be;
    font-size: 0.95em;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    margin-top: 0.3em;
    margin-bottom: 0.2em;
    padding: 0.4em 0.9em;
    opacity: 0.85;
    cursor: pointer;
    user-select: none;
    transition: background 0.2s, color 0.2s;
    border-radius: 4px;
    margin-left: 0.4em;
    margin-right: 0.4em;
    display: flex;
    align-items: center;
    gap: 0.5em;
    position: relative;
  }
  .sidebar-heading:hover {
    background: rgba(255,255,255,0.1);
    color: #fff;
  }
  .sidebar-heading::after {
    content: '\f107';
    font-family: 'Font Awesome 5 Free';
    font-weight: 900;
    position: absolute;
    right: 0.7em;
    top: 50%;
    transform: translateY(-50%);
    transition: transform 0.3s ease;
  }
  .sidebar-heading.collapsed::after {
    transform: translateY(-50%) rotate(-90deg);
  }
  .menu-group {
    overflow: hidden;
    transition: max-height 0.3s ease-out;
  }
  .menu-group.collapsed {
    max-height: 0 !important;
  }
  .nav-sidebar .nav-link {
    color: #d1d5db;
    border-radius: 4px;
    margin: 0.05em 0.4em 0.05em 1.2em;
    padding: 0.4em 0.8em;
    transition: background 0.18s, color 0.18s;
    font-size: 0.98em;
  }
  .nav-sidebar .nav-link.active, .nav-sidebar .nav-link:active {
    background: #495464;
    color: #fff;
    font-weight: 600;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
  }
  .nav-sidebar .nav-link:hover {
    background: #3b4148;
    color: #fff;
  }
  .nav-sidebar .nav-icon {
    font-size: 1.1em;
    margin-right: 0.6em;
    opacity: 0.92;
  }
  .nav-sidebar .nav-item {
    margin-bottom: 0.05em;
  }
</style>
<aside class="main-sidebar sidebar-dark-primary elevation-4">
  <div class="sidebar-brand">
    <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo" onerror="this.style.display='none'">
    <div class="church-name"><?php echo htmlspecialchars($church_name); ?></div>
    <?php if ($church_address): ?>
      <div class="church-address"><?php echo htmlspecialchars($church_address); ?></div>
    <?php endif; ?>
  </div>
  <div class="sidebar">
    <?php 
    // First, render Dashboard items as standalone (not in a group)
    if (isset($menu['Dashboard'])) {
      $dashboard_items = [];
      foreach ($menu['Dashboard'] as $item) {
        if ($can_view_menu_item($item)) {
          $dashboard_items[] = $item;
        }
      }
      
      if (!empty($dashboard_items)) {
        echo '<ul class="nav nav-pills nav-sidebar flex-column" role="menu" style="margin-bottom: 1em;">';
        foreach ($dashboard_items as $item) {
          $is_active = strpos($current_url, basename($item['url'])) !== false;
          echo '<li class="nav-item">';
          echo '<a href="' . BASE_URL . '/' . $item['url'] . '" class="nav-link' . ($is_active ? ' active' : '') . '">';
          echo '<i class="nav-icon ' . htmlspecialchars($item['icon']) . '"></i>';
          echo '<p>' . htmlspecialchars($item['label']) . '</p>';
          echo '</a>';
          echo '</li>';
        }
        echo '</ul>';
      }
    }

    // Reports are discovered inside one searchable, permission-aware centre.
    // Keep this as a standalone destination instead of rendering a long
    // accordion containing every individual report route.
    if (isset($menu['Reports'])) {
      foreach ($menu['Reports'] as $item) {
        if ($item['url'] !== 'views/reports.php') continue;
        if (!$can_view_menu_item($item)) continue;
        $is_active = strpos($current_url, '/views/reports') !== false;
        echo '<ul class="nav nav-pills nav-sidebar flex-column" role="menu" style="margin-bottom: 1em;">';
        echo '<li class="nav-item">';
        echo '<a href="' . BASE_URL . '/' . $item['url'] . '" class="nav-link' . ($is_active ? ' active' : '') . '">';
        echo '<i class="nav-icon ' . htmlspecialchars($item['icon']) . '"></i>';
        echo '<p>' . htmlspecialchars($item['label']) . '</p>';
        echo '</a>';
        echo '</li>';
        echo '</ul>';
        break;
      }
    }
    
    // Add Leader Navigation Links (Bible Class & Organization Leaders)
    require_once __DIR__.'/../helpers/leader_helpers.php';
    
    $bible_class_leader = is_bible_class_leader($conn);
    $org_leader = is_organization_leader($conn);
    $unit_attendance_leader = false;
    $sidebar_member_id = (int) ($_SESSION['member_id'] ?? 0);
    if ($sidebar_member_id <= 0 && !empty($_SESSION['user_id'])) {
      $linked_member_stmt = $conn->prepare('SELECT member_id FROM users WHERE id = ? LIMIT 1');
      $sidebar_user_id = (int) $_SESSION['user_id'];
      $linked_member_stmt->bind_param('i', $sidebar_user_id);
      $linked_member_stmt->execute();
      $sidebar_member_id = (int) ($linked_member_stmt->get_result()->fetch_assoc()['member_id'] ?? 0);
      $linked_member_stmt->close();
    }
    if ($sidebar_member_id > 0) {
      $unit_leader_stmt = $conn->prepare("SELECT 1 FROM organization_unit_leaders WHERE member_id = ? AND status = 'active' AND (effective_to IS NULL OR effective_to >= CURDATE()) LIMIT 1");
      $unit_leader_stmt->bind_param('i', $sidebar_member_id);
      $unit_leader_stmt->execute();
      $unit_attendance_leader = (bool) $unit_leader_stmt->get_result()->fetch_assoc();
      $unit_leader_stmt->close();
    }
    
    if ($bible_class_leader || $org_leader || $unit_attendance_leader) {
      echo '<div class="sidebar-heading" onclick="toggleMenuGroup(\'menu-group-leadership\', this)">';
      echo '<i class="fas fa-user-tie"></i>';
      echo '<span>My Leadership</span>';
      echo '</div>';
      echo '<div class="menu-group" id="menu-group-leadership">';
      echo '<ul class="nav nav-pills nav-sidebar flex-column" role="menu">';
      
      if ($bible_class_leader) {
        $is_active = strpos($current_url, 'my_bible_class_leader.php') !== false || strpos($current_url, 'my_bible_class_attendance.php') !== false;
        echo '<li class="nav-item">';
        echo '<a href="' . BASE_URL . '/views/my_bible_class_leader.php" class="nav-link' . ($is_active ? ' active' : '') . '">';
        echo '<i class="nav-icon fas fa-chalkboard-teacher"></i>';
        echo '<p>My Bible Class</p>';
        echo '</a>';
        echo '</li>';
      }
      
      if ($org_leader) {
        $is_active = strpos($current_url, 'my_organization') !== false;
        $org_count = count($org_leader);
        
        // The organization dashboard contains its own selector when a leader
        // serves more than one organization, so both paths use the deployed
        // singular route.
        if ($org_count > 1) {
          echo '<li class="nav-item">';
          echo '<a href="' . BASE_URL . '/views/my_organization_leader.php" class="nav-link' . ($is_active ? ' active' : '') . '">';
          echo '<i class="nav-icon fas fa-users-cog"></i>';
          echo '<p>My Organizations <span class="badge badge-info right">' . $org_count . '</span></p>';
          echo '</a>';
          echo '</li>';
        } else {
          echo '<li class="nav-item">';
          echo '<a href="' . BASE_URL . '/views/my_organization_leader.php" class="nav-link' . ($is_active ? ' active' : '') . '">';
          echo '<i class="nav-icon fas fa-users-cog"></i>';
          echo '<p>My Organization</p>';
          echo '</a>';
          echo '</li>';
        }
      }

      if ($org_leader || $unit_attendance_leader) {
        $is_active = strpos($current_url, 'my_organization_attendance.php') !== false;
        echo '<li class="nav-item">';
        echo '<a href="' . BASE_URL . '/views/my_organization_attendance.php" class="nav-link' . ($is_active ? ' active' : '') . '">';
        echo '<i class="nav-icon fas fa-clipboard-check"></i>';
        echo '<p>Organization Attendance</p>';
        echo '</a>';
        echo '</li>';
      }
      
      echo '</ul>';
      echo '</div>';
    }
    
    // Then render other groups as collapsible accordion
    foreach ($menu as $group => $items): 
      // Dashboard and Reports are rendered as standalone destinations above.
      if ($group === 'Dashboard' || $group === 'Reports') continue;
      
      $visible_items = [];
      foreach ($items as $item) {
        if ($can_view_menu_item($item)) {
          $visible_items[] = $item;
        }
      }
      if (empty($visible_items)) continue;
      
      // Generate unique ID for this group
      $group_id = 'menu-group-' . preg_replace('/[^a-zA-Z0-9]/', '-', strtolower($group));
      
      // Define group icons
      $group_icons = [
        'Members' => 'fas fa-users',
        'Attendance' => 'fas fa-calendar-check',
        'Bible Classes' => 'fas fa-book',
        'Churches' => 'fas fa-church',
        'Organizations' => 'fas fa-sitemap',
        'Payments' => 'fas fa-money-bill-wave',
        'Reports' => 'fas fa-chart-bar',
        'Communication' => 'fas fa-comments',
        'System' => 'fas fa-cogs',
        'Administration' => 'fas fa-shield-alt',
        'Health' => 'fas fa-heartbeat',
        'Events' => 'fas fa-calendar-alt',
        'Bulk Operations' => 'fas fa-layer-group',
        'Advanced' => 'fas fa-tools'
      ];
      $group_icon = $group_icons[$group] ?? 'fas fa-folder';
      ?>
      <div class="sidebar-heading" onclick="toggleMenuGroup('<?php echo $group_id; ?>', this)">
        <i class="<?php echo $group_icon; ?>"></i>
        <span><?php echo htmlspecialchars($group); ?></span>
      </div>
      <div class="menu-group" id="<?php echo $group_id; ?>">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu">
          <?php foreach ($visible_items as $item): ?>
            <?php $is_active = strpos($current_url, basename($item['url'])) !== false; ?>
            <li class="nav-item">
              <a href="<?php echo BASE_URL . '/' . $item['url']; ?>" class="nav-link<?php echo $is_active ? ' active' : ''; ?>">
                <i class="nav-icon <?php echo htmlspecialchars($item['icon']); ?>"></i>
                <p><?php echo htmlspecialchars($item['label']); ?><?php if(isset($item['communication_key']))echo communication_badge($item['communication_key'],$communicationCounts[$item['communication_key']]); ?></p>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</aside>

<script>
function toggleMenuGroup(groupId, headerElement) {
  const menuGroup = document.getElementById(groupId);
  const isCollapsed = headerElement.classList.contains('collapsed');
  
  if (isCollapsed) {
    // Close all other groups first (accordion behavior)
    const allHeaders = document.querySelectorAll('.sidebar-heading');
    const allGroups = document.querySelectorAll('.menu-group');
    
    allHeaders.forEach(function(header) {
      if (header !== headerElement) {
        header.classList.add('collapsed');
      }
    });
    
    allGroups.forEach(function(group) {
      if (group !== menuGroup) {
        group.style.maxHeight = '0px';
        group.classList.add('collapsed');
      }
    });
    
    // Now expand the clicked group
    headerElement.classList.remove('collapsed');
    menuGroup.style.maxHeight = menuGroup.scrollHeight + 'px';
    menuGroup.classList.remove('collapsed');
    
    // Store which group is open (only one at a time)
    localStorage.setItem('sidebar-open-group', groupId);
  } else {
    // Collapse the clicked group
    headerElement.classList.add('collapsed');
    menuGroup.style.maxHeight = '0px';
    menuGroup.classList.add('collapsed');
    
    // Clear the stored open group
    localStorage.removeItem('sidebar-open-group');
  }
}

// Restore menu state on page load (only one group open)
document.addEventListener('DOMContentLoaded', function() {
  const menuGroups = document.querySelectorAll('.menu-group');
  const menuHeaders = document.querySelectorAll('.sidebar-heading');
  const openGroupId = localStorage.getItem('sidebar-open-group');
  
  // First, collapse all groups
  menuHeaders.forEach(function(header) {
    header.classList.add('collapsed');
  });
  
  menuGroups.forEach(function(group) {
    group.style.maxHeight = '0px';
    group.classList.add('collapsed');
  });
  
  // Then expand only the saved open group (or Dashboard by default)
  let groupToOpen = null;
  if (openGroupId) {
    groupToOpen = document.getElementById(openGroupId);
  } else {
    // Default to opening Dashboard group if no saved state
    groupToOpen = document.getElementById('menu-group-dashboard');
  }
  
  if (groupToOpen) {
    const header = groupToOpen.previousElementSibling;
    header.classList.remove('collapsed');
    groupToOpen.style.maxHeight = groupToOpen.scrollHeight + 'px';
    groupToOpen.classList.remove('collapsed');
    
    // Save the default open group
    if (!openGroupId) {
      localStorage.setItem('sidebar-open-group', groupToOpen.id);
    }
  }
});
</script>
