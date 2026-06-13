


<?php
include_once '../config/session.php';
include_once '../config/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if ($_SESSION['role'] !== 'admin') {
    header('Location: rsvp.php');
    exit;
}
// ── Users ──────────────────────────────────────────────────────────────────
$users = $pdo->query("
    SELECT u.user_id, u.name, u.email, u.role, u.is_active,
           wm.role AS workspace_role,
           w.name  AS workspace_name
    FROM users u
    LEFT JOIN workspace_members wm ON wm.user_id = u.user_id
    LEFT JOIN workspaces w ON w.workspace_id = wm.workspace_id
    ORDER BY u.user_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ── Stats ──────────────────────────────────────────────────────────────────
$totalEvents    = $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$totalRsvps     = $pdo->query("SELECT COUNT(*) FROM rsvp")->fetchColumn();
$confirmed      = $pdo->query("SELECT COUNT(*) FROM rsvp WHERE response = 'Attending'")->fetchColumn();
$maybe          = $pdo->query("SELECT COUNT(*) FROM rsvp WHERE response = 'Maybe'")->fetchColumn();
$notAttending   = $pdo->query("SELECT COUNT(*) FROM rsvp WHERE response = 'Not Attending'")->fetchColumn();

// ── Workspace-aware stats ──────────────────────────────────────────────────
$totalWorkspaces = $pdo->query("SELECT COUNT(*) FROM workspaces WHERE status='active'")->fetchColumn();
$totalMembers    = $pdo->query("SELECT COUNT(*) FROM workspace_members WHERE role='member'")->fetchColumn();
$membersPresent  = $pdo->query("
    SELECT COUNT(*) FROM users u
    JOIN workspace_members wm ON wm.user_id = u.user_id
    WHERE wm.role = 'member' AND u.is_active = 1
")->fetchColumn();
// ── All active workspaces (for dropdowns) ─────────────────────────────────
$allWorkspaces = $pdo->query("
    SELECT workspace_id, name FROM workspaces WHERE status = 'active' ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// ── Workspace overview for dashboard ──────────────────────────────────────
$wsOverview = $pdo->query("
    SELECT w.workspace_id, w.name,
           COUNT(DISTINCT CASE WHEN wm.role='member' THEN wm.user_id END) AS total_members,
           COUNT(DISTINCT CASE WHEN wm.role='organizer' THEN wm.user_id END) AS organizers,
           SUM(CASE WHEN wm.role='member' AND u.is_active=1 THEN 1 ELSE 0 END) AS present_now,
           COUNT(DISTINCT e.event_id) AS total_events,
           MAX(e.title) AS event_name,
           MAX(e.status) AS event_status
    FROM workspaces w
    LEFT JOIN workspace_members wm ON wm.workspace_id = w.workspace_id
    LEFT JOIN users u ON u.user_id = wm.user_id
    LEFT JOIN events e ON e.workspace_id = w.workspace_id
    WHERE w.status = 'active'
    GROUP BY w.workspace_id, w.name
    ORDER BY w.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);
// ── Attendance data ────────────────────────────────────────────────────────
$attendanceByEvent = [];
$attRows = $pdo->query("
    SELECT a.event_id, a.user_id, a.status, u.name, u.email
    FROM attendance a
    JOIN users u ON u.user_id = a.user_id
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($attRows as $row) {
    $attendanceByEvent[$row['event_id']][$row['user_id']] = $row;
}

// ── Invited/Attending users per event (for marking) ───────────────────────
$rsvpByEvent = [];
$rsvpRows = $pdo->query("
    SELECT r.event_id, r.user_id, r.response, u.name, u.email
    FROM rsvp r
    JOIN users u ON u.user_id = r.user_id
    WHERE r.response IN ('Attending','Pending','Maybe')
    ORDER BY u.name ASC
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rsvpRows as $row) {
    $rsvpByEvent[$row['event_id']][] = $row;
}

// ── Events list for invite dropdown ───────────────────────────────────────
$eventsList = $pdo->query("SELECT event_id, title FROM events ORDER BY date ASC")->fetchAll(PDO::FETCH_ASSOC);

// ── Workspace filter (from Manage Workspace button) ────────────────────────
$filterWorkspaceId = isset($_GET['workspace_id']) ? (int)$_GET['workspace_id'] : null;

// ── Events with workspace + organizer info ─────────────────────────────────
if ($filterWorkspaceId) {
    $stmt = $pdo->prepare("
        SELECT e.*,
               w.name  AS workspace_name,
               u.name  AS organizer_name,
               u.email AS organizer_email,
               (SELECT COUNT(*) FROM rsvp r 
                WHERE r.event_id = e.event_id 
                AND r.response = 'Attending') AS attending_count
        FROM events e
        LEFT JOIN workspaces w ON w.workspace_id = e.workspace_id
        LEFT JOIN workspace_members wm 
               ON wm.workspace_id = e.workspace_id AND wm.role = 'organizer'
        LEFT JOIN users u ON u.user_id = wm.user_id
        WHERE e.workspace_id = ?
        ORDER BY e.date ASC
    ");
    $stmt->execute([$filterWorkspaceId]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt2 = $pdo->prepare("SELECT name FROM workspaces WHERE workspace_id = ?");
    $stmt2->execute([$filterWorkspaceId]);
    $filterWorkspaceName = $stmt2->fetchColumn();
} else {
    $events = $pdo->query("
        SELECT e.*,
               w.name  AS workspace_name,
               u.name  AS organizer_name,
               u.email AS organizer_email,
               (SELECT COUNT(*) FROM rsvp r 
                WHERE r.event_id = e.event_id 
                AND r.response = 'Attending') AS attending_count
        FROM events e
        JOIN workspaces w ON w.workspace_id = e.workspace_id
        LEFT JOIN workspace_members wm 
               ON wm.workspace_id = e.workspace_id AND wm.role = 'organizer'
        LEFT JOIN users u ON u.user_id = wm.user_id
        ORDER BY e.date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $filterWorkspaceName = null;
}

// ── Recent RSVPs ───────────────────────────────────────────────────────────
$recentRsvps = $pdo->query("
    SELECT r.*, u.name AS user_name, u.email AS user_email, e.title AS event_title
    FROM rsvp r
    JOIN users u  ON u.user_id  = r.user_id
    JOIN events e ON e.event_id = r.event_id
    ORDER BY r.rsvp_id DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// ── Active tab (default: dashboard) ───────────────────────────────────────
$tab = isset($_GET['tab']) && in_array($_GET['tab'], ['dashboard','workspaces','events','users'])
     ? $_GET['tab'] : 'workspaces';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard — Event RSVP</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
  <style>
    * { box-sizing: border-box; }
    body { background: #f3f4f6; font-family: 'Inter', sans-serif; margin: 0; }

    /* ── Sidebar ── */
    .sidebar {
      width: 240px; background: #111827; position: fixed;
      inset: 0 auto 0 0; display: flex; flex-direction: column; z-index: 100;
    }
    .sidebar-brand {
      padding: 1.25rem 1.25rem 1rem;
      border-bottom: 1px solid rgba(255,255,255,0.08);
      display: flex; align-items: center; gap: 0.75rem;
    }
    .brand-icon {
      width: 36px; height: 36px; background: #3b82f6; border-radius: 10px;
      display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .brand-title { color: #fff; font-weight: 600; font-size: 0.9rem; line-height: 1.2; }
    .brand-sub   { color: rgba(255,255,255,0.4); font-size: 0.72rem; }
    .sidebar-nav { flex: 1; padding: 0.75rem 0.75rem 0; }
    .nav-item {
      display: flex; align-items: center; gap: 0.75rem;
      padding: 0.65rem 1rem; border-radius: 10px; margin-bottom: 2px;
      color: rgba(255,255,255,0.55); font-size: 0.875rem; font-weight: 500;
      text-decoration: none; transition: all 0.15s;
    }
    .nav-item:hover { color: #fff; background: rgba(255,255,255,0.06); }
    .nav-item.active { color: #fff; background: rgba(255,255,255,0.1); }
    .nav-item svg { flex-shrink: 0; }
    .nav-icon { width: 17px; height: 17px; }
    .sidebar-footer {
      padding: 0.75rem; border-top: 1px solid rgba(255,255,255,0.08); margin-top: auto;
    }
    .user-row {
      display: flex; align-items: center; gap: 0.6rem; padding: 0.5rem 0.75rem; margin-bottom: 4px;
    }
    .user-avatar {
      width: 32px; height: 32px; border-radius: 8px; background: rgba(59,130,246,0.2);
      display: flex; align-items: center; justify-content: center;
      color: #60a5fa; font-weight: 700; font-size: 0.8rem; flex-shrink: 0;
    }
    .user-name  { color: #fff; font-size: 0.8rem; font-weight: 500; }
    .user-email { color: rgba(255,255,255,0.35); font-size: 0.7rem; }
    .btn-logout {
      display: flex; align-items: center; gap: 0.6rem; width: 100%;
      padding: 0.6rem 1rem; border-radius: 10px; border: none; background: none;
      color: rgba(255,255,255,0.5); font-size: 0.875rem; cursor: pointer;
      font-family: 'Inter', sans-serif; transition: all 0.15s; text-align: left;
    }
    .btn-logout:hover { color: #fff; background: rgba(255,255,255,0.06); }

    /* ── Main ── */
    .main { margin-left: 240px; min-height: 100vh; }
    .topbar {
      position: sticky; top: 0; z-index: 50;
      background: rgba(255,255,255,0.85); backdrop-filter: blur(8px);
      border-bottom: 1px solid rgba(0,0,0,0.05);
      padding: 1rem 2rem; display: flex; align-items: center; justify-content: space-between;
    }
    .topbar-title { font-size: 1rem; font-weight: 600; color: #111827; text-transform: capitalize; }
    .topbar-sub   { font-size: 0.75rem; color: #9ca3af; }
    .content { padding: 2rem; }

    /* ── Stat Cards ── */
    .stat-card {
      background: #fff; border-radius: 16px; padding: 1.25rem;
      box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.03);
    }
    .stat-icon {
      width: 40px; height: 40px; border-radius: 10px;
      display: flex; align-items: center; justify-content: center; margin-bottom: 0.75rem;
    }
    .stat-value { font-size: 1.75rem; font-weight: 700; color: #111827; }
    .stat-label { font-size: 0.72rem; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 2px; }

    /* ── Content Card ── */
    .content-card {
      background: #fff; border-radius: 16px;
      box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.03);
      overflow: hidden;
    }
    .card-header-bar {
      padding: 1rem 1.25rem; border-bottom: 1px solid rgba(0,0,0,0.03);
      display: flex; align-items: center; justify-content: space-between;
    }
    .card-header-bar h5 { margin: 0; font-size: 0.9rem; font-weight: 600; color: #111827; }

    /* ── Table ── */
    .data-table { width: 100%; border-collapse: collapse; }
    .data-table thead tr { background: #f9fafb; }
    .data-table th {
      padding: 0.65rem 1.25rem; font-size: 0.72rem; font-weight: 500;
      color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; text-align: left;
    }
    .data-table td {
      padding: 0.9rem 1.25rem; font-size: 0.875rem; color: #374151;
      border-top: 1px solid rgba(0,0,0,0.03);
    }
    .data-table tbody tr:hover { background: #f9fafb; }
    .cell-main  { color: #111827; font-weight: 500; }
    .cell-sub   { font-size: 0.75rem; color: #9ca3af; margin-top: 2px; }

    /* ── Badge ── */
    .badge-status {
      display: inline-block; font-size: 0.72rem; font-weight: 500;
      padding: 0.25rem 0.65rem; border-radius: 20px;
    }
    .badge-active   { background: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; }
    .badge-upcoming { background: #fef9c3; color: #ca8a04; border: 1px solid #fde68a; }
    .badge-completed{ background: #f3f4f6; color: #6b7280; border: 1px solid #e5e7eb; }
    .badge-attending    { background: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; }
    .badge-not-attending{ background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; }
    .badge-maybe        { background: #fef9c3; color: #ca8a04; border: 1px solid #fde68a; }

    /* ── Action Buttons ── */
    .btn-icon {
      background: none; border: none; padding: 0.35rem; border-radius: 8px;
      color: #9ca3af; cursor: pointer; transition: all 0.15s; line-height: 1;
    }
    .btn-icon:hover          { background: #f3f4f6; color: #111827; }
    .btn-icon.danger:hover   { background: #fee2e2; color: #dc2626; }

    /* ── New Event Button ── */
    .btn-dark {
      background: #111827; color: #fff; border: none; border-radius: 10px;
      padding: 0.55rem 1.1rem; font-size: 0.875rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer;
      display: inline-flex; align-items: center; gap: 0.4rem;
      transition: background 0.2s;
    }
    .btn-dark:hover { background: #1f2937; }

    /* ── Attendance Progress ── */
    .progress-bar-wrap { height: 8px; background: #f3f4f6; border-radius: 99px; overflow: hidden; }
    .progress-bar-fill { height: 100%; background: #111827; border-radius: 99px; }

    /* ── Search ── */
    .search-wrap { position: relative; }
    .search-wrap svg { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #9ca3af; }
    .search-wrap input {
      padding-left: 2.25rem; height: 40px; border: 1.5px solid #e5e7eb;
      border-radius: 10px; font-size: 0.875rem; font-family: 'Inter', sans-serif;
      outline: none; width: 280px; transition: border-color 0.2s;
    }
    .search-wrap input:focus { border-color: #111827; }

    /* ── Modal ── */
    .modal-overlay {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,0.45); backdrop-filter: blur(4px);
      z-index: 200; align-items: center; justify-content: center; padding: 1rem;
    }
    .modal-overlay.show { display: flex; }
    .modal-box {
      background: #fff; border-radius: 20px; padding: 1.75rem;
      width: 100%; max-width: 440px; box-shadow: 0 24px 60px rgba(0,0,0,0.15);
      animation: slideUp 0.35s cubic-bezier(0.16,1,0.3,1);
    }
    @keyframes slideUp {
      from { opacity:0; transform:translateY(20px); }
      to   { opacity:1; transform:translateY(0); }
    }
    .modal-box h5 { font-size: 1rem; font-weight: 600; color: #111827; margin: 0 0 1.25rem; }
    .modal-box input, .modal-box textarea, .modal-box select {
      width: 100%; border: 1.5px solid #e5e7eb; border-radius: 10px;
      padding: 0.65rem 0.9rem; font-size: 0.875rem; font-family: 'Inter', sans-serif;
      outline: none; margin-bottom: 0.75rem; transition: border-color 0.2s;
      color: #111827;
    }
    .modal-box input:focus, .modal-box textarea:focus { border-color: #111827; }
    .modal-box textarea { resize: vertical; min-height: 80px; }
    .modal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
    .modal-grid input { margin-bottom: 0; }
    .btn-cancel {
      flex: 1; height: 42px; border: 1.5px solid #e5e7eb; background: none;
      border-radius: 10px; font-size: 0.875rem; font-family: 'Inter', sans-serif;
      cursor: pointer; color: #374151; transition: background 0.15s;
    }
    .btn-cancel:hover { background: #f9fafb; }
    .btn-save {
      flex: 1; height: 42px; background: #111827; color: #fff; border: none;
      border-radius: 10px; font-size: 0.875rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer; transition: background 0.2s;
    }
    .btn-save:hover { background: #1f2937; }
    .modal-danger-icon {
      width: 48px; height: 48px; background: #fee2e2; border-radius: 50%;
      display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;
    }
    .btn-delete {
      flex: 1; height: 42px; background: #ef4444; color: #fff; border: none;
      border-radius: 10px; font-size: 0.875rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer; transition: background 0.2s;
    }
    .btn-delete:hover { background: #dc2626; }

    /* ── Chart cards ── */
    .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; margin-bottom: 1.25rem; }
    .chart-card {
      background: #fff; border-radius: 16px; padding: 1.25rem;
      box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.03);
    }
    .chart-card h6 { font-size: 0.85rem; font-weight: 600; color: #111827; margin: 0 0 1rem; }
    .legend-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
  </style>
</head>
<body>

<!-- ── SIDEBAR ─────────────────────────────────────────────── -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">📅</div>
    <div>
      <div class="brand-title">RSVP Admin</div>
      <div class="brand-sub">Management Portal</div>
    </div>
  </div>

<nav class="sidebar-nav">
  <a href="?tab=workspaces" class="nav-item <?= $tab === 'workspaces' ? 'active' : '' ?>">
    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    Workspaces
  </a>
  <a href="?tab=dashboard" class="nav-item <?= $tab === 'dashboard' ? 'active' : '' ?>">
    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
    Dashboard
  </a>
  <a href="?tab=events" class="nav-item <?= $tab === 'events' ? 'active' : '' ?>">
    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
    Events
  </a>
  <a href="?tab=users" class="nav-item <?= $tab === 'users' ? 'active' : '' ?>">
    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    Users
  </a>
</nav>

  <div class="sidebar-footer">
    <div class="user-row">
      <div class="user-avatar"><?= strtoupper(substr($_SESSION['name'], 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= htmlspecialchars($_SESSION['name']) ?></div>
        <div class="user-email"><?= htmlspecialchars($_SESSION['email'] ?? '') ?></div>
      </div>
    </div>
    <a href="../API/login/logout.php">
      <button class="btn-logout">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Sign out
      </button>
    </a>
  </div>
</aside>

<!-- ── MAIN ──────────────────────────────────────────────────── -->
<main class="main">
  <div class="topbar">
    <div>
      <div class="topbar-title"><?= $tab ?></div>
      <div class="topbar-sub">Community Workspace Management</div>
    </div>
<?php if ($tab === 'events' && $filterWorkspaceId): ?>
    <button class="btn-dark" onclick="document.getElementById('modalNewEvent').classList.add('show')">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      New Event
    </button>
    <?php endif; ?>

    <?php if ($tab === 'users'): ?>
    <button class="btn-dark" onclick="document.getElementById('modalNewUser').classList.add('show')">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Add User
    </button>
    <?php endif; ?>
  </div>

  <div class="content">

  <!-- ====================== WORKSPACES TAB ====================== -->
<?php if ($tab === 'workspaces'): ?>

  <!-- Header -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:2rem">
    <div>
      <h4 style="margin:0;font-size:1.1rem;font-weight:700;color:#111827">Workspaces</h4>
      <p style="margin:0.2rem 0 0;font-size:0.78rem;color:#9ca3af">All active event workspaces</p>
    </div>
    <button class="btn-dark" onclick="document.getElementById('modalNewWorkspace').classList.add('show')">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      New Workspace
    </button>
  </div>

  <?php
  $workspaces = $pdo->query("
      SELECT w.*,
             COUNT(DISTINCT wm.user_id) as total_members,
             COUNT(DISTINCT CASE WHEN wm.role='organizer' THEN wm.user_id END) as organizers,
             COUNT(DISTINCT e.event_id) as total_events
      FROM workspaces w
      LEFT JOIN workspace_members wm ON wm.workspace_id = w.workspace_id
      LEFT JOIN events e ON e.workspace_id = w.workspace_id
      WHERE w.status = 'active'
      GROUP BY w.workspace_id
      ORDER BY w.created_at DESC
  ")->fetchAll(PDO::FETCH_ASSOC);

  $wsColors = ['#6366f1','#3b82f6','#10b981','#f59e0b','#ec4899','#8b5cf6'];
  ?>

  <?php if (empty($workspaces)): ?>
  <div style="background:#fff;border-radius:20px;border:2px dashed #e5e7eb;padding:4rem 2rem;text-align:center">
    <div style="width:56px;height:56px;background:#f3f4f6;border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem">🏠</div>
    <div style="font-size:0.95rem;font-weight:600;color:#111827;margin-bottom:0.35rem">No workspaces yet</div>
    <div style="font-size:0.8rem;color:#9ca3af;margin-bottom:1.25rem">Create your first workspace to start building event communities</div>
    <button class="btn-dark" onclick="document.getElementById('modalNewWorkspace').classList.add('show')">+ New Workspace</button>
  </div>
  <?php else: ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:1.25rem">
    <?php foreach ($workspaces as $i => $ws):
      $accent = $wsColors[$i % count($wsColors)];
      $initials = strtoupper(substr($ws['name'], 0, 2));
    ?>
    <div style="
      background:#fff;border-radius:20px;overflow:hidden;
      border:1px solid rgba(0,0,0,0.05);
      box-shadow:0 2px 16px rgba(0,0,0,0.05);
      transition:box-shadow 0.2s,transform 0.2s;
      display:flex;flex-direction:column;
    " onmouseover="this.style.boxShadow='0 8px 32px rgba(0,0,0,0.10)';this.style.transform='translateY(-2px)'"
       onmouseout="this.style.boxShadow='0 2px 16px rgba(0,0,0,0.05)';this.style.transform='none'">

      <!-- Colour bar -->
      <div style="height:5px;background:<?= $accent ?>"></div>

      <!-- Card body -->
      <div style="padding:1.5rem;flex:1;display:flex;flex-direction:column">

        <!-- Top row -->
        <div style="display:flex;align-items:flex-start;gap:1rem;margin-bottom:1rem">
          <div style="
            width:46px;height:46px;border-radius:14px;flex-shrink:0;
            background:<?= $accent ?>18;
            display:flex;align-items:center;justify-content:center;
            font-size:0.85rem;font-weight:800;color:<?= $accent ?>;
            letter-spacing:-0.5px;
          "><?= $initials ?></div>
          <div style="flex:1;min-width:0">
            <div style="font-size:0.95rem;font-weight:700;color:#111827;line-height:1.3;margin-bottom:0.2rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              <?= htmlspecialchars($ws['name']) ?>
            </div>
            <div style="font-size:0.75rem;color:#9ca3af;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">
              <?= htmlspecialchars($ws['description'] ?? 'No description') ?>
            </div>
          </div>
          <span style="
            display:inline-flex;align-items:center;gap:0.3rem;
            background:#dcfce7;color:#16a34a;border:1px solid #bbf7d0;
            font-size:0.68rem;font-weight:600;padding:0.2rem 0.55rem;
            border-radius:20px;white-space:nowrap;flex-shrink:0;
          ">
            <span style="width:5px;height:5px;border-radius:50%;background:#22c55e;display:inline-block"></span>
            Active
          </span>
        </div>

        <!-- Divider -->
        <div style="height:1px;background:rgba(0,0,0,0.05);margin-bottom:1rem"></div>
        <!-- Event date/time/location strip -->
        <?php
        $linkedEvent = null;
        if ($ws['total_events'] > 0) {
            $evStmt = $pdo->prepare("
                SELECT date, time, location FROM events
                WHERE workspace_id = ? ORDER BY date ASC LIMIT 1
            ");
            $evStmt->execute([$ws['workspace_id']]);
            $linkedEvent = $evStmt->fetch(PDO::FETCH_ASSOC);
        }
        ?>
        <?php if ($linkedEvent): ?>
        <div style="
          display:flex;flex-wrap:wrap;gap:0.75rem;
          background:#f9fafb;border-radius:10px;
          padding:0.65rem 0.85rem;margin-bottom:0.85rem;
        ">
          <div style="display:flex;align-items:center;gap:0.35rem;font-size:0.75rem;color:#374151">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                 stroke="<?= $accent ?>" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="18" rx="2"/>
              <line x1="16" y1="2" x2="16" y2="6"/>
              <line x1="8"  y1="2" x2="8"  y2="6"/>
              <line x1="3"  y1="10" x2="21" y2="10"/>
            </svg>
            <?= date('M j, Y', strtotime($linkedEvent['date'])) ?>
          </div>
          <div style="display:flex;align-items:center;gap:0.35rem;font-size:0.75rem;color:#374151">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                 stroke="<?= $accent ?>" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"/>
              <polyline points="12 6 12 12 16 14"/>
            </svg>
            <?= date('g:i A', strtotime($linkedEvent['time'])) ?>
          </div>
          <div style="display:flex;align-items:center;gap:0.35rem;font-size:0.75rem;color:#374151">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                 stroke="<?= $accent ?>" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
              <circle cx="12" cy="10" r="3"/>
            </svg>
            <?= htmlspecialchars($linkedEvent['location']) ?>
          </div>
        </div>
        <?php else: ?>
        <div style="
          background:#fff8f0;border:1px dashed #fed7aa;border-radius:10px;
          padding:0.55rem 0.85rem;margin-bottom:0.85rem;
          font-size:0.73rem;color:#c2410c;
        ">
          ⚠ No event date set — edit this workspace to add one
        </div>
        <?php endif; ?>
        <!-- Stats row -->
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:0.5rem;margin-bottom:1.25rem">
          <?php
          $stats = [
            ['val'=>$ws['total_events'], 'lbl'=>'Events',     'icon'=>'<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
            ['val'=>$ws['organizers'],   'lbl'=>'Organizers',  'icon'=>'<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>'],
            ['val'=>$ws['total_members'],'lbl'=>'Members',     'icon'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
          ];
          foreach ($stats as $s): ?>
          <div style="background:#f9fafb;border-radius:12px;padding:0.75rem 0.5rem;text-align:center">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="<?= $accent ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:0.3rem;display:block;margin-left:auto;margin-right:auto"><?= $s['icon'] ?></svg>
            <div style="font-size:1.1rem;font-weight:700;color:#111827;line-height:1"><?= $s['val'] ?></div>
            <div style="font-size:0.65rem;color:#9ca3af;margin-top:0.2rem;text-transform:uppercase;letter-spacing:0.4px"><?= $s['lbl'] ?></div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Manage button -->
        <button onclick="manageWorkspace(<?= $ws['workspace_id'] ?>)" style="
          width:100%;height:40px;background:#111827;color:#fff;border:none;
          border-radius:12px;font-size:0.85rem;font-weight:600;
          font-family:'Inter',sans-serif;cursor:pointer;
          display:flex;align-items:center;justify-content:center;gap:0.5rem;
          transition:background 0.2s;margin-top:auto;
        " onmouseover="this.style.background='#1f2937'" onmouseout="this.style.background='#111827'">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>
          Manage Workspace
        </button>

      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php endif; ?>

   <!-- ───────────── DASHBOARD ───────────── -->
  <?php if ($tab === 'dashboard'): ?>

    <!-- ── 4 Stat Cards ── -->
    <div class="row g-3 mb-4">
      <?php
      $cards = [
        ['label'=>'Workspaces',    'value'=>$totalWorkspaces,'color'=>'#eff6ff','icon-color'=>'#3b82f6',
         'icon'=>'<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>'],
        ['label'=>'Total Members', 'value'=>$totalMembers,  'color'=>'#faf5ff','icon-color'=>'#a855f7',
         'icon'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
        ['label'=>'Present Now',   'value'=>$membersPresent,'color'=>'#f0fdf4','icon-color'=>'#22c55e',
         'icon'=>'<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>'],
        ['label'=>'Total Events',  'value'=>$totalEvents,   'color'=>'#fffbeb','icon-color'=>'#f59e0b',
         'icon'=>'<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
      ];
      foreach ($cards as $c): ?>
      <div class="col-md-3">
        <div class="stat-card">
          <div class="stat-icon" style="background:<?= $c['color'] ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="<?= $c['icon-color'] ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $c['icon'] ?></svg>
          </div>
          <div class="stat-value"><?= $c['value'] ?></div>
          <div class="stat-label"><?= $c['label'] ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ── Workspace Overview Table ── -->
    <div class="content-card" style="margin-bottom:1.25rem">
      <div class="card-header-bar">
        <h5>Workspace Overview</h5>
        <a href="?tab=workspaces" style="font-size:0.8rem;color:#6b7280;text-decoration:none">Manage →</a>
      </div>
      <?php if (empty($wsOverview)): ?>
      <div style="padding:3rem;text-align:center;color:#9ca3af;font-size:0.875rem">No workspaces yet</div>
      <?php else: ?>
      <table class="data-table">
        <thead><tr>
          <th>Workspace</th>
          <th>Event</th>
          <th>Members</th>
          <th>Present Now</th>
          <th>Presence Rate</th>
          <th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($wsOverview as $ws):
          $present   = (int)$ws['present_now'];
          $members   = (int)$ws['total_members'];
          $rate      = $members > 0 ? round(($present / $members) * 100) : 0;
          $evStatus  = $ws['event_status'] ?? 'upcoming';
          $evCls     = $evStatus === 'active' ? 'badge-active' : ($evStatus === 'completed' ? 'badge-completed' : 'badge-upcoming');
        ?>
        <tr>
          <td>
            <div class="cell-main"><?= htmlspecialchars($ws['name']) ?></div>
            <div class="cell-sub"><?= $ws['organizers'] ?> organizer<?= $ws['organizers'] != 1 ? 's' : '' ?></div>
          </td>
          <td>
            <?php if ($ws['event_name']): ?>
            <div class="cell-main" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($ws['event_name']) ?></div>
            <?php else: ?>
            <span style="color:#d1d5db;font-size:0.8rem">No event yet</span>
            <?php endif; ?>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:0.4rem">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
              <?= $members ?>
            </div>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:0.4rem">
              <span style="width:8px;height:8px;border-radius:50%;background:<?= $present > 0 ? '#22c55e' : '#e5e7eb' ?>;display:inline-block"></span>
              <strong style="color:<?= $present > 0 ? '#16a34a' : '#6b7280' ?>"><?= $present ?></strong>
              <span style="color:#9ca3af;font-size:0.78rem">/ <?= $members ?></span>
            </div>
          </td>
          <td style="min-width:120px">
            <div style="display:flex;align-items:center;gap:0.6rem">
              <div style="flex:1;height:6px;background:#f3f4f6;border-radius:99px;overflow:hidden">
                <div style="height:100%;width:<?= $rate ?>%;background:<?= $rate >= 70 ? '#22c55e' : ($rate >= 40 ? '#f59e0b' : '#e5e7eb') ?>;border-radius:99px;transition:width 0.4s"></div>
              </div>
              <span style="font-size:0.75rem;font-weight:600;color:#374151;white-space:nowrap"><?= $rate ?>%</span>
            </div>
          </td>
          <td>
            <?php if ($ws['event_name']): ?>
            <span class="badge-status <?= $evCls ?>"><?= ucfirst($evStatus) ?></span>
            <?php else: ?>
            <span style="color:#d1d5db;font-size:0.78rem">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- ── Recent Events ── -->
    <div class="content-card">
      <div class="card-header-bar">
        <h5>Recent Events</h5>
        <a href="?tab=events" style="font-size:0.8rem;color:#6b7280;text-decoration:none">View all →</a>
      </div>
      <table class="data-table">
        <thead><tr>
          <th>Event</th><th>Date &amp; Time</th><th>Location</th><th>Members Present</th><th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach (array_slice($events, 0, 5) as $ev):
          $statusClass = $ev['status'] === 'active' ? 'badge-active' : ($ev['status'] === 'upcoming' ? 'badge-upcoming' : 'badge-completed');
          $evPresent = $pdo->query("
            SELECT COUNT(*) FROM users u
            JOIN workspace_members wm ON wm.user_id = u.user_id AND wm.role='member'
            WHERE u.is_active = 1
          ")->fetchColumn();
        ?>
        <tr>
          <td>
            <div class="cell-main"><?= htmlspecialchars($ev['title']) ?></div>
            <div class="cell-sub"><?= htmlspecialchars(substr($ev['description'] ?? '', 0, 50)) ?><?= strlen($ev['description'] ?? '') > 50 ? '…' : '' ?></div>
          </td>
          <td>
            <div><?= date('M j, Y', strtotime($ev['date'])) ?></div>
            <div class="cell-sub"><?= date('g:i A', strtotime($ev['time'])) ?></div>
          </td>
          <td><?= htmlspecialchars($ev['location']) ?></td>
          <td>
            <div style="display:flex;align-items:center;gap:0.4rem">
              <span style="width:7px;height:7px;border-radius:50%;background:<?= $evPresent > 0 ? '#22c55e' : '#e5e7eb' ?>;display:inline-block"></span>
              <?= $evPresent ?> present
            </div>
          </td>
          <td><span class="badge-status <?= $statusClass ?>"><?= ucfirst($ev['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <!-- ───────────── EVENTS ───────────── -->
  <?php elseif ($tab === 'events'): ?>

    <div class="d-flex align-items-center gap-3 mb-4">
      <div class="search-wrap">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="search" id="searchInput" placeholder="Search events…" oninput="filterTable()">
      </div>
    </div>

    <div class="content-card">
      <?php if ($filterWorkspaceName): ?>
<div style="
  background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px;
  padding: 0.85rem 1.25rem; margin-bottom: 1.25rem;
  display: flex; align-items: center; justify-content: space-between;
">
  <div style="display:flex;align-items:center;gap:0.6rem">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    <span style="font-size:0.85rem;font-weight:600;color:#1d4ed8">
      Showing events for: <?= htmlspecialchars($filterWorkspaceName) ?>
    </span>
  </div>
  <a href="?tab=events" style="font-size:0.78rem;color:#6b7280;text-decoration:none">
    &times; Clear filter
  </a>
</div>
<?php endif; ?>

<table class="data-table" id="eventsTable">
<thead><tr>
    <th>Event Name</th>
    <th>Date &amp; Time</th>
    <th>Location</th>
    <th>Total Members</th>
    <th>Status</th>
    <th>Actions</th>
  </tr></thead>
        <tbody>
        <?php foreach ($events as $ev):
          $statusClass = $ev['status'] === 'active' ? 'badge-active' : ($ev['status'] === 'upcoming' ? 'badge-upcoming' : 'badge-completed');
        ?>
         <tr>
            <td>
              <div class="cell-main"><?= htmlspecialchars($ev['title']) ?></div>
              <div class="cell-sub"><?= htmlspecialchars(substr($ev['description'] ?? '', 0, 60)) ?><?= strlen($ev['description'] ?? '') > 60 ? '…' : '' ?></div>
            </td>
            <td>
              <div style="font-weight:500"><?= date('M j, Y', strtotime($ev['date'])) ?></div>
              <div class="cell-sub"><?= date('g:i A', strtotime($ev['time'])) ?></div>
            </td>
            <td><?= htmlspecialchars($ev['location']) ?></td>

            <td>
              <?php
                $memberCount = 0;
                if (!empty($ev['workspace_id'])) {
                    $mStmt = $pdo->prepare("
                        SELECT COUNT(*) FROM workspace_members
                        WHERE workspace_id = ? AND role = 'member'
                    ");
                    $mStmt->execute([$ev['workspace_id']]);
                    $memberCount = (int)$mStmt->fetchColumn();
                }
              ?>
              <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;font-weight:500;color:#111827">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                  <circle cx="9" cy="7" r="4"/>
                  <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                  <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <?= $memberCount ?>
              </div>
            </td>
            <td><span class="badge-status <?= $statusClass ?>"><?= ucfirst($ev['status']) ?></span></td>
            <td>
              <div style="display:flex;gap:4px">
                <button class="btn-icon" title="Edit"
                  onclick="openEdit(<?= htmlspecialchars(json_encode($ev), ENT_QUOTES) ?>)">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                </button>
                <button class="btn-icon danger" title="Delete"
                  onclick="openDelete(<?= (int)$ev['event_id'] ?>, '<?= addslashes($ev['title']) ?>')">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <script>
      function filterTable() {
        const q = document.getElementById('searchInput').value.toLowerCase();
        document.querySelectorAll('#eventsTable tbody tr').forEach(row => {
          row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
      }
    </script>

  <!-- ───────────── RSVPs ───────────── -->
  <?php elseif ($tab === 'rsvps'): ?>

    <div class="content-card">
      <table class="data-table">
        <thead><tr>
          <th>Attendee</th><th>Event</th><th>Response</th><th>Submitted</th>
        </tr></thead>
        <tbody>
        <?php foreach ($recentRsvps as $r):
          $rClass = $r['response'] === 'Attending' ? 'badge-attending' : ($r['response'] === 'Not Attending' ? 'badge-not-attending' : 'badge-maybe');
        ?>
          <tr>
            <td>
              <div class="cell-main"><?= htmlspecialchars($r['user_name']) ?></div>
              <div class="cell-sub"><?= htmlspecialchars($r['user_email']) ?></div>
            </td>
            <td><?= htmlspecialchars($r['event_title']) ?></td>
            <td><span class="badge-status <?= $rClass ?>"><?= htmlspecialchars($r['response']) ?></span></td>
            <td><?= isset($r['created_at']) ? date('M j, g:i A', strtotime($r['created_at'])) : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <!-- ───────────── ATTENDANCE ───────────── -->
  <?php elseif ($tab === 'attendance'): ?>

    <div class="row g-3">
    <?php foreach ($events as $ev):
      $pct = min(100, round(($ev['attending_count'] / max(1, $ev['max_attendees'] ?? 100)) * 100));
      $statusClass = $ev['status'] === 'active' ? 'badge-active' : ($ev['status'] === 'upcoming' ? 'badge-upcoming' : 'badge-completed');
    ?>
      <div class="col-md-4">
        <div class="stat-card">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:0.75rem">
            <div>
              <div style="font-size:0.875rem;font-weight:600;color:#111827;line-height:1.3"><?= htmlspecialchars($ev['title']) ?></div>
              <div style="font-size:0.75rem;color:#9ca3af;margin-top:2px"><?= htmlspecialchars($ev['location']) ?></div>
            </div>
            <span class="badge-status <?= $statusClass ?>"><?= ucfirst($ev['status']) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;font-size:0.75rem;color:#6b7280;margin-bottom:6px">
            <span>Confirmed Attendees</span>
            <span style="font-weight:600;color:#111827"><?= (int)$ev['attending_count'] ?> / <?= (int)($ev['max_attendees'] ?? 100) ?></span>
          </div>
          <div class="progress-bar-wrap">
            <div class="progress-bar-fill" style="width:<?= $pct ?>%"></div>
          </div>
          <div style="font-size:0.72rem;color:#9ca3af;margin-top:4px"><?= $pct ?>% capacity filled</div>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
<!-- ───────────── USERS ───────────── -->
<?php elseif ($tab === 'users'): ?>

  <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.5rem;flex-wrap:wrap">

    <!-- Search -->
    <div class="search-wrap" style="flex:1;min-width:200px">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="search" id="userSearch" placeholder="Search by name or email…" oninput="filterUsers()">
    </div>

    <!-- Role filter -->
    <select id="filterRole" onchange="filterUsers()" style="
      height:40px;padding:0 2rem 0 0.85rem;border:1.5px solid #e5e7eb;
      border-radius:10px;font-size:0.875rem;font-family:'Inter',sans-serif;
      color:#374151;background:#fff url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2212%22 height=%2212%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22%239ca3af%22 stroke-width=%222%22><polyline points=%226 9 12 15 18 9%22/></svg>') no-repeat right 0.7rem center;
      -webkit-appearance:none;appearance:none;outline:none;cursor:pointer;
      transition:border-color 0.2s;min-width:150px;
    " onfocus="this.style.borderColor='#111827'" onblur="this.style.borderColor='#e5e7eb'">
      <option value="">All Roles</option>
      <option value="admin">Admin</option>
      <option value="organizer">Organizer</option>
      <option value="member">Member</option>
    </select>

    <!-- Workspace filter -->
    <select id="filterWorkspace" onchange="filterUsers()" style="
      height:40px;padding:0 2rem 0 0.85rem;border:1.5px solid #e5e7eb;
      border-radius:10px;font-size:0.875rem;font-family:'Inter',sans-serif;
      color:#374151;background:#fff url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2212%22 height=%2212%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22%239ca3af%22 stroke-width=%222%22><polyline points=%226 9 12 15 18 9%22/></svg>') no-repeat right 0.7rem center;
      -webkit-appearance:none;appearance:none;outline:none;cursor:pointer;
      transition:border-color 0.2s;min-width:180px;
    " onfocus="this.style.borderColor='#111827'" onblur="this.style.borderColor='#e5e7eb'">
      <option value="">All Workspaces</option>
      <?php foreach ($wsOverview as $ws): ?>
      <option value="<?= htmlspecialchars($ws['name']) ?>"><?= htmlspecialchars($ws['name']) ?></option>
      <?php endforeach; ?>
    </select>

    <!-- Clear filters -->
    <button onclick="clearFilters()" style="
      height:40px;padding:0 1rem;border:1.5px solid #e5e7eb;border-radius:10px;
      background:#fff;font-size:0.825rem;font-family:'Inter',sans-serif;
      color:#6b7280;cursor:pointer;display:inline-flex;align-items:center;gap:0.4rem;
      transition:all 0.15s;white-space:nowrap;
    " onmouseover="this.style.borderColor='#111827';this.style.color='#111827'"
       onmouseout="this.style.borderColor='#e5e7eb';this.style.color='#6b7280'">
      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      Clear
    </button>

    <!-- Results count -->
    <span id="filterCount" style="font-size:0.8rem;color:#9ca3af;white-space:nowrap;margin-left:auto"></span>

  </div>

  <div class="content-card">
    <table class="data-table" id="usersTable">
      <thead><tr>
        <th>Member</th>
        <th>Email</th>
        <th>Role</th>
        <th>Workspace</th>
        <th>Presence</th>
        <th>Actions</th>
      </tr></thead>
      <tbody>
      <?php foreach ($users as $u):
        $wsRole = $u['workspace_role'] ?? $u['role'];
      ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:0.65rem">
              <div style="width:34px;height:34px;border-radius:50%;
                background:<?= $wsRole==='admin' ? 'rgba(59,130,246,0.12)' : ($wsRole==='organizer' ? 'rgba(99,102,241,0.12)' : 'rgba(16,185,129,0.12)') ?>;
                display:flex;align-items:center;justify-content:center;
                color:<?= $wsRole==='admin' ? '#3b82f6' : ($wsRole==='organizer' ? '#6366f1' : '#10b981') ?>;
                font-weight:700;font-size:0.8rem;flex-shrink:0">
                <?= strtoupper(substr($u['name'], 0, 1)) ?>
              </div>
              <div class="cell-main"><?= htmlspecialchars($u['name']) ?></div>
            </div>
          </td>
          <td style="color:#6b7280"><?= htmlspecialchars($u['email']) ?></td>
          <td>
            <?php if ($wsRole === 'admin'): ?>
              <span class="badge-status" style="background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe">Admin</span>
            <?php elseif ($wsRole === 'organizer'): ?>
              <span class="badge-status" style="background:rgba(99,102,241,0.1);color:#6366f1;border:1px solid rgba(99,102,241,0.25)">Organizer</span>
            <?php else: ?>
              <span class="badge-status" style="background:rgba(16,185,129,0.1);color:#059669;border:1px solid rgba(16,185,129,0.25)">Member</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($u['workspace_name']): ?>
              <span style="font-size:0.82rem;color:#374151"><?= htmlspecialchars($u['workspace_name']) ?></span>
            <?php else: ?>
              <span style="color:#d1d5db;font-size:0.8rem">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($u['role'] === 'admin' || $wsRole === 'organizer'): ?>
              <span style="color:#d1d5db;font-size:0.8rem">N/A</span>
            <?php elseif ($u['is_active']): ?>
              <span style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.8rem;color:#16a34a;font-weight:500">
                <span style="width:7px;height:7px;border-radius:50%;background:#22c55e;display:inline-block"></span>
                Present
              </span>
            <?php else: ?>
              <span style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.8rem;color:#9ca3af">
                <span style="width:7px;height:7px;border-radius:50%;background:#e5e7eb;display:inline-block"></span>
                Away
              </span>
            <?php endif; ?>
          </td>
          <td>
            <button type="button" class="btn-icon danger" title="Delete user"
              onclick="openDeleteUser(<?= (int)$u['user_id'] ?>, '<?= addslashes($u['name']) ?>')">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/>
                <path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/>
              </svg>
            </button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <script>
    function filterUsers() {
      const q         = document.getElementById('userSearch').value.toLowerCase().trim();
      const role      = document.getElementById('filterRole').value.toLowerCase();
      const workspace = document.getElementById('filterWorkspace').value.toLowerCase();
      let visible = 0;

      document.querySelectorAll('#usersTable tbody tr').forEach(row => {
        const cells      = row.querySelectorAll('td');
        const name       = cells[0]?.textContent.toLowerCase()  ?? '';
        const email      = cells[1]?.textContent.toLowerCase()  ?? '';
        const roleText   = cells[2]?.textContent.toLowerCase()  ?? '';
        const wsText     = cells[3]?.textContent.toLowerCase()  ?? '';

        const matchQ  = !q         || name.includes(q)         || email.includes(q);
        const matchR  = !role      || roleText.includes(role);
        const matchWS = !workspace || wsText.includes(workspace);

        const show = matchQ && matchR && matchWS;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
      });

      const total = document.querySelectorAll('#usersTable tbody tr').length;
      const lbl   = document.getElementById('filterCount');
      lbl.textContent = visible < total ? `${visible} of ${total} users` : `${total} users`;
    }

    function clearFilters() {
      document.getElementById('userSearch').value        = '';
      document.getElementById('filterRole').value        = '';
      document.getElementById('filterWorkspace').value   = '';
      filterUsers();
    }

    filterUsers(); // init count on load
  </script>
  <?php endif; ?>
  </div><!-- /content -->
</main>

<!-- ── MODAL: New Event ───────────────────────────────────── -->
<div class="modal-overlay" id="modalNewEvent" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box">
    <h5>Add New Event</h5>
    <form method="POST" action="../API/admin/create_event.php">
      <input type="hidden" name="workspace_id" 
             value="<?= htmlspecialchars($filterWorkspaceId ?? '') ?>">
      <input type="text"   name="title"       placeholder="Event Title"   required>
      <textarea            name="description" placeholder="Description"   required></textarea>
      <div class="modal-grid">
        <input type="date" name="date"         required>
        <input type="time" name="time"         required>
      </div>
      <input type="text"   name="location"    placeholder="Location"      required>
      <input type="number" name="max_attendees" placeholder="Max Attendees" value="100" min="1">
      <div style="display:flex;gap:0.75rem;margin-top:0.5rem">
        <button type="button" class="btn-cancel" onclick="document.getElementById('modalNewEvent').classList.remove('show')">Cancel</button>
        <button type="submit" class="btn-save">Save Event</button>
      </div>
    </form>
  </div>
</div>

<!-- ── MODAL: Edit Event ──────────────────────────────────── -->
<div class="modal-overlay" id="modalEditEvent" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box">
    <h5>Edit Event</h5>
    <form method="POST" action="../API/admin/update_event.php">
      <input type="hidden" name="event_id" id="editId">
      <input type="text"   name="title"       id="editTitle"
             placeholder="Event Title" required>
      <textarea            name="description" id="editDescription"
             placeholder="Description"></textarea>
      <div class="modal-grid">
        <input type="date" name="date" id="editDate" required>
        <input type="time" name="time" id="editTime" required>
      </div>
      <input type="text" name="location" id="editLocation"
             placeholder="Location" required>
      <select name="status" id="editStatus">
        <option value="upcoming">Upcoming</option>
        <option value="active">Active</option>
        <option value="completed">Completed</option>
      </select>
      <select name="workspace_id" id="editWorkspace">
        <option value="">— No Workspace —</option>
        <?php foreach ($allWorkspaces as $ws): ?>
        <option value="<?= (int)$ws['workspace_id'] ?>">
          <?= htmlspecialchars($ws['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <div style="display:flex;gap:0.75rem;margin-top:0.5rem">
        <button type="button" class="btn-cancel"
          onclick="document.getElementById('modalEditEvent').classList.remove('show')">
          Cancel
        </button>
        <button type="submit" class="btn-save">Update Event</button>
      </div>
    </form>
  </div>
</div>
<!-- ── MODAL: Mark Attendance ─────────────────────────────── -->
<div class="modal-overlay" id="modalMarkAttendance" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box" style="max-width:500px;max-height:85vh;display:flex;flex-direction:column">
    <h5 id="markEventTitle" style="margin-bottom:0.25rem">Mark Attendance</h5>
    <p style="font-size:0.78rem;color:#9ca3af;margin-bottom:1rem">Check the users who showed up</p>
    <form id="markAttendanceForm" method="POST" action="../API/admin/mark_attendance.php"
      style="display:flex;flex-direction:column;flex:1;overflow:hidden">
      <input type="hidden" name="event_id" id="markEventId">
      <label style="display:flex;align-items:center;gap:0.65rem;margin-bottom:0.65rem;font-size:0.8rem;color:#6b7280;cursor:pointer">
        <input type="checkbox" id="checkAllAttend" onchange="toggleAllAttend(this)"
          style="width:16px;height:16px;accent-color:#22c55e;cursor:pointer">
        Select all / Deselect all
      </label>
      <div id="attendanceList" style="overflow-y:auto;flex:1;max-height:340px;padding-right:4px"></div>
      <div style="display:flex;gap:0.75rem;margin-top:1rem;padding-top:0.75rem;border-top:1px solid #f3f4f6">
        <button type="button" class="btn-cancel"
          onclick="document.getElementById('modalMarkAttendance').classList.remove('show')">Cancel</button>
        <button type="submit" class="btn-save">Save Attendance</button>
      </div>
    </form>
  </div>
</div>

<!-- ── MODAL: Delete Confirm ─────────────────────────────── -->
<div class="modal-overlay" id="modalDelete" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box" style="text-align:center">
    <div class="modal-danger-icon">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/>
      </svg>
    </div>
    <h5 style="margin-bottom:0.5rem">Delete Event?</h5>
    <p id="deleteEventName" style="font-size:0.875rem;color:#6b7280;margin-bottom:1.25rem"></p>
    <p style="font-size:0.8rem;color:#9ca3af;margin-bottom:1.25rem">This will also remove all associated RSVPs. This cannot be undone.</p>
    <form method="POST" action="../api/events/delete.php" style="display:flex;gap:0.75rem">
      <input type="hidden" name="event_id" id="deleteEventId">
      <button type="button" class="btn-cancel" onclick="document.getElementById('modalDelete').classList.remove('show')">Cancel</button>
      <button type="submit" class="btn-delete">Delete</button>
    </form>
  </div>
</div>

<script>

  function openDeleteUser(id, name) {
  document.getElementById('deleteUserId').value = id;
  document.getElementById('deleteUserName').textContent = '"' + name + '"';
  document.getElementById('modalDeleteUser').classList.add('show');
}

function openInvite(name, email) {
  const loginUrl = window.location.origin + '/RSVP/public/login.php';
  const msg = `Hi ${name}! 👋\n\nYou're invited to our event. Please log in to view and RSVP to available events.\n\n🔗 Login link: ${loginUrl}\n📧 Email: ${email}\n🔑 Password: (the password set for your account)\n\nWe look forward to seeing you there!`;
  document.getElementById('inviteText').value = msg;
  document.getElementById('modalInvite').classList.add('show');
}

function copyInvite() {
  const txt = document.getElementById('inviteText');
  txt.select();
  document.execCommand('copy');
  Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1800, timerProgressBar: true })
    .fire({ icon: 'success', title: 'Message copied!' });
}

function openEdit(ev) {
    document.getElementById('editId').value          = ev.event_id;
    document.getElementById('editTitle').value       = ev.title;
    document.getElementById('editDescription').value = ev.description ?? '';
    document.getElementById('editDate').value        = ev.date;
    document.getElementById('editTime').value        = ev.time;
    document.getElementById('editLocation').value    = ev.location;
    document.getElementById('editStatus').value      = ev.status;
    document.getElementById('editWorkspace').value   = ev.workspace_id ?? '';
    document.getElementById('modalEditEvent').classList.add('show');
  }
  function openDelete(id, title) {
    document.getElementById('deleteEventId').value   = id;
    document.getElementById('deleteEventName').textContent = '"' + title + '"';
    document.getElementById('modalDelete').classList.add('show');
  }
</script>
<!-- ── MODAL: Add User ────────────────────────────────────── -->
<div class="modal-overlay" id="modalNewUser" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box">
    <h5>Add New User</h5>
    <form method="POST" action="../API/admin/create_user.php">
      <input type="text"     name="name"     placeholder="Full Name"  required>
      <input type="email"    name="email"    placeholder="Email"      required>
      <input type="password" name="password" placeholder="Password"   required>
      <select name="role">
        <option value="user">User (Invitee)</option>
        <option value="admin">Admin</option>
      </select>
      <div style="display:flex;gap:0.75rem;margin-top:0.5rem">
        <button type="button" class="btn-cancel" onclick="document.getElementById('modalNewUser').classList.remove('show')">Cancel</button>
        <button type="submit" class="btn-save">Save User</button>
      </div>
    </form>
  </div>
</div>

<!-- ── MODAL: Delete User ─────────────────────────────────── -->
<div class="modal-overlay" id="modalDeleteUser" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box" style="text-align:center">
    <div class="modal-danger-icon">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/>
        <path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/>
      </svg>
    </div>
    <h5 style="margin-bottom:0.5rem">Delete User?</h5>
    <p id="deleteUserName" style="font-size:0.875rem;color:#6b7280;margin-bottom:1.25rem"></p>
    <p style="font-size:0.8rem;color:#9ca3af;margin-bottom:1.25rem">This will also remove all their RSVPs. This cannot be undone.</p>
    <form method="POST" action="../API/admin/delete_user.php" style="display:flex;gap:0.75rem">
      <input type="hidden" name="user_id" id="deleteUserId">
      <button type="button" class="btn-cancel" onclick="document.getElementById('modalDeleteUser').classList.remove('show')">Cancel</button>
      <button type="submit" class="btn-delete">Delete</button>
    </form>
  </div>
</div>

<!-- ── MODAL: Invite Message ──────────────────────────────── -->
<div class="modal-overlay" id="modalInvite" onclick="if(event.target===this)this.classList.remove('show')">
  <div class="modal-box">
    <h5>📨 Invite Message</h5>
    <p style="font-size:0.8rem;color:#6b7280;margin-bottom:0.75rem">Copy and send this message via Messenger, SMS, or Email:</p>
    <textarea id="inviteText" rows="6"
      style="width:100%;border:1.5px solid #e5e7eb;border-radius:10px;padding:0.75rem;font-size:0.85rem;font-family:'Inter',sans-serif;color:#111827;resize:none;outline:none;background:#f9fafb"
      readonly></textarea>
    <div style="display:flex;gap:0.75rem;margin-top:0.75rem">
      <button type="button" class="btn-cancel" onclick="document.getElementById('modalInvite').classList.remove('show')">Close</button>
      <button type="button" class="btn-save" onclick="copyInvite()">Copy Message</button>
    </div>
  </div>
</div>



<!-- ── MODAL: New Workspace + Organizer (stepped) ─────────────────────────── -->
<div class="modal-overlay" id="modalNewWorkspace">
  <div class="modal-box" style="max-width:500px;">

    <!-- Step indicator -->
    <div style="display:flex;align-items:center;gap:0;margin-bottom:1.75rem">
      <!-- Step 1 -->
      <div style="display:flex;flex-direction:column;align-items:center;flex:1">
        <div id="stepDot1" style="
          width:32px;height:32px;border-radius:50%;background:#111827;
          display:flex;align-items:center;justify-content:center;
          font-size:0.78rem;font-weight:700;color:#fff;transition:all 0.3s;flex-shrink:0;
        ">1</div>
        <div style="font-size:0.72rem;font-weight:600;color:#111827;margin-top:0.4rem;text-align:center">Workspace</div>
      </div>
      <!-- Connector -->
      <div style="flex:1;height:2px;background:#e5e7eb;position:relative;top:-10px">
        <div id="stepLine" style="height:100%;background:#111827;width:0%;transition:width 0.4s ease"></div>
      </div>
      <!-- Step 2 -->
      <div style="display:flex;flex-direction:column;align-items:center;flex:1">
        <div id="stepDot2" style="
          width:32px;height:32px;border-radius:50%;background:#e5e7eb;
          display:flex;align-items:center;justify-content:center;
          font-size:0.78rem;font-weight:700;color:#9ca3af;transition:all 0.3s;flex-shrink:0;
        ">2</div>
        <div id="stepLabel2" style="font-size:0.72rem;font-weight:600;color:#9ca3af;margin-top:0.4rem;text-align:center;transition:color 0.3s">Organizer</div>
      </div>
    </div>

    <form id="workspaceForm" onsubmit="return false">

 <!-- ── STEP 1: Workspace ── -->
      <div id="wsStep1">
        <h5 style="margin:0 0 0.25rem">Workspace & Event Details</h5>
        <p style="font-size:0.78rem;color:#9ca3af;margin:0 0 1.25rem">
          This workspace name will also be the event name
        </p>

        <input type="text" id="ws_name"
               placeholder="Event Name (e.g. Tech Summit 2026)"
               required style="margin-bottom:0.75rem">

        <textarea id="ws_description"
                  placeholder="Description (optional)"
                  rows="2" style="margin-bottom:0.75rem"></textarea>

        <!-- Date & Time side by side -->
        <div class="modal-grid" style="margin-bottom:0.75rem">
          <div>
            <div style="font-size:0.72rem;font-weight:600;color:#374151;margin-bottom:0.35rem">
              Event Date <span style="color:#ef4444">*</span>
            </div>
            <input type="date" id="ws_event_date"
                   style="margin-bottom:0;width:100%" required>
          </div>
          <div>
            <div style="font-size:0.72rem;font-weight:600;color:#374151;margin-bottom:0.35rem">
              Event Time <span style="color:#ef4444">*</span>
            </div>
            <input type="time" id="ws_event_time"
                   style="margin-bottom:0;width:100%" required>
          </div>
        </div>

        <input type="text" id="ws_location"
               placeholder="Location / Venue"
               required style="margin-bottom:0">

        <div style="display:flex;gap:0.75rem;margin-top:1.25rem">
          <button type="button" class="btn-cancel" onclick="closeWorkspaceModal()">
            Cancel
          </button>
          <button type="button" class="btn-save" onclick="wsNextStep()">
            Proceed
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round"
                 style="margin-left:4px">
              <line x1="5" y1="12" x2="19" y2="12"/>
              <polyline points="12 5 19 12 12 19"/>
            </svg>
          </button>
        </div>
      </div>

      <!-- ── STEP 2: Organizer ── -->
      <div id="wsStep2" style="display:none">
        <h5 style="margin:0 0 0.25rem">Organizer Account</h5>
        <p style="font-size:0.78rem;color:#9ca3af;margin:0 0 1.25rem">This person will manage the workspace</p>
        <div class="modal-grid" style="margin-bottom:0.75rem">
          <input type="text"  id="first_name"  placeholder="First Name"            required style="margin-bottom:0">
          <input type="text"  id="middle_name" placeholder="Middle Name (optional)"         style="margin-bottom:0">
        </div>
        <input type="text"  id="last_name" placeholder="Last Name"        required>
        <input type="email" id="org_email" placeholder="Organizer Email"  required>
        <div style="display:flex;gap:0.75rem;margin-top:1.25rem">
          <button type="button" class="btn-cancel" onclick="wsPrevStep()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            Back
          </button>
          <button type="button" class="btn-save" onclick="createWorkspace()">Create Workspace & Organizer</button>
        </div>
      </div>

    </form>
  </div>
</div>

<script>
function manageWorkspace(id) {
  window.location.href = '?tab=events&workspace_id=' + id;
}

  function closeWorkspaceModal() {
    document.getElementById('modalNewWorkspace').classList.remove('show');
    wsPrevStep(true);
  }

function wsNextStep() {
    const wsName    = document.getElementById('ws_name').value.trim();
    const eventDate = document.getElementById('ws_event_date').value.trim();
    const eventTime = document.getElementById('ws_event_time').value.trim();
    const location  = document.getElementById('ws_location').value.trim();

    if (!wsName || !eventDate || !eventTime || !location) {
      Swal.fire({ icon: 'warning', title: 'Required Fields',
                  text: 'Please fill in the event name, date, time, and location.',
                  confirmButtonColor: '#111827' });
      return;
    }
    document.getElementById('wsStep1').style.display = 'none';
    document.getElementById('wsStep2').style.display = '';
    document.getElementById('stepDot2').style.background  = '#111827';
    document.getElementById('stepDot2').style.color       = '#fff';
    document.getElementById('stepLabel2').style.color     = '#111827';
    document.getElementById('stepLine').style.width       = '100%';
  }

  function wsPrevStep(reset) {
    document.getElementById('wsStep2').style.display = 'none';
    document.getElementById('wsStep1').style.display = '';
    document.getElementById('stepDot2').style.background = '#e5e7eb';
    document.getElementById('stepDot2').style.color      = '#9ca3af';
    document.getElementById('stepLabel2').style.color    = '#9ca3af';
    document.getElementById('stepLine').style.width      = '0%';
    if (reset === true) {
      document.getElementById('workspaceForm').reset();
    }
  }

function createWorkspace() {
    const wsName     = document.getElementById('ws_name').value.trim();
    const description= document.getElementById('ws_description').value.trim();
    const eventDate  = document.getElementById('ws_event_date').value.trim();
    const eventTime  = document.getElementById('ws_event_time').value.trim();
    const location   = document.getElementById('ws_location').value.trim();
    const firstName  = document.getElementById('first_name').value.trim();
    const middleName = document.getElementById('middle_name').value.trim();
    const lastName   = document.getElementById('last_name').value.trim();
    const email      = document.getElementById('org_email').value.trim();

    if (!firstName || !lastName || !email) {
      Swal.fire({ icon: 'warning', title: 'Missing Fields',
                  text: 'Please fill all required organizer fields.',
                  confirmButtonColor: '#111827' });
      return;
    }

    const formData = new FormData();
    formData.append('name',        wsName);
    formData.append('description', description);
    formData.append('event_date',  eventDate);
    formData.append('event_time',  eventTime);
    formData.append('location',    location);
    formData.append('first_name',  firstName);
    formData.append('middle_name', middleName);
    formData.append('last_name',   lastName);
    formData.append('email',       email);

    fetch('../API/admin/create_workspace.php', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        closeWorkspaceModal();
        Swal.fire({
          icon: 'success',
          title: 'Workspace Created!',
          html: `
            <strong>Organizer Login Details:</strong><br>
            Name: ${data.organizer.name}<br>
            Email: ${data.organizer.email}<br>
            Password: <strong>${data.organizer.password}</strong>
          `,
          confirmButtonColor: '#111827'
        }).then(() => location.reload());
      } else {
        Swal.fire({ icon: 'error', title: 'Error', text: data.message, confirmButtonColor: '#111827' });
      }
    })
    .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Connection error.', confirmButtonColor: '#111827' }));
  }
</script>
</body>
</html>

</script>
</body>
</html>
