<?php
include_once '../config/session.php';
include_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    header('Location: login.php');
    exit;
}

$workspace_id = $_SESSION['workspace_id'] ?? null;

if (!$workspace_id) {
    $stmt = $pdo->prepare("
        SELECT workspace_id FROM workspace_members 
        WHERE user_id = ? AND role = 'organizer' 
        LIMIT 1
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $wm = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($wm) {
        $workspace_id = $wm['workspace_id'];
        $_SESSION['workspace_id'] = $workspace_id;
    }
}

if (!$workspace_id) {
    die("Error: No workspace assigned to this organizer.");
}

$stmt = $pdo->prepare("SELECT * FROM workspaces WHERE workspace_id = ?");
$stmt->execute([$workspace_id]);
$workspace = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT u.user_id, u.name, u.email, u.avatar, u.is_active, wm.role, wm.joined_at
    FROM workspace_members wm
    JOIN users u ON u.user_id = wm.user_id
    WHERE wm.workspace_id = ?
    ORDER BY wm.role ASC, wm.joined_at DESC
");
$stmt->execute([$workspace_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT a.*, u.name AS posted_by_name
    FROM announcements a
    JOIN users u ON u.user_id = a.posted_by
    WHERE a.workspace_id = ?
    ORDER BY a.created_at DESC
");
$stmt->execute([$workspace_id]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalMembers       = count(array_filter($members, fn($m) => $m['role'] === 'member'));
$totalAnnouncements = count($announcements);
$galleryItems = array_filter($announcements, fn($a) => !empty($a['image_url']));

// Gallery photos
$stmt = $pdo->prepare("
    SELECT gp.*, u.name AS uploaded_by_name
    FROM gallery_photos gp
    JOIN users u ON u.user_id = gp.uploaded_by
    WHERE gp.workspace_id = ?
    ORDER BY gp.uploaded_at DESC
");
$stmt->execute([$workspace_id]);
$galleryPhotos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$galleryByDate = [];
foreach ($galleryPhotos as $photo) {
    $dateKey = date('Y-m-d', strtotime($photo['uploaded_at']));
    $galleryByDate[$dateKey][] = $photo;
}

$activeMembers = count(array_filter($members, fn($m) => $m['is_active'] == 1 && $m['role'] === 'member'));

// ── Reaction counts per announcement ─────────────────────────
$annReactionCounts  = [];
$annCommentCounts   = [];

if (!empty($announcements)) {
    $annIds = array_column($announcements, 'announcement_id');
    $placeholders = implode(',', array_fill(0, count($annIds), '?'));

    // Reactions grouped by announcement + emoji
    $stmt = $pdo->prepare("
        SELECT target_id, emoji, COUNT(*) AS cnt
        FROM reactions
        WHERE target_type = 'announcement' AND target_id IN ($placeholders)
        GROUP BY target_id, emoji
    ");
    $stmt->execute($annIds);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $annReactionCounts[$row['target_id']][$row['emoji']] = (int)$row['cnt'];
    }

    // Comment counts per announcement
    $stmt = $pdo->prepare("
        SELECT target_id, COUNT(*) AS cnt
        FROM comments
        WHERE target_type = 'announcement' AND target_id IN ($placeholders)
        GROUP BY target_id
    ");
    $stmt->execute($annIds);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $annCommentCounts[$row['target_id']] = (int)$row['cnt'];
    }
}

$tab = isset($_GET['tab']) && in_array($_GET['tab'], ['dashboard','members','announcements','gallery','attendance'])
     ? $_GET['tab'] : 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($workspace['name']) ?> — Organizer</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { background: #f3f4f6; font-family: 'Inter', sans-serif; margin: 0; }

    /* ── Sidebar ── */
    .sidebar {
      width: 240px; background: #111827; position: fixed;
      inset: 0 auto 0 0; display: flex; flex-direction: column; z-index: 100;
    }
    .sidebar-brand {
      padding: 1.25rem 1.25rem 1rem;
      border-bottom: 1px solid rgba(255,255,255,0.07);
    }
    .brand-badge {
      display: inline-flex; align-items: center; gap: 0.5rem;
      background: rgba(99,102,241,0.15); border: 1px solid rgba(99,102,241,0.25);
      border-radius: 8px; padding: 0.3rem 0.6rem; margin-bottom: 0.75rem;
    }
    .brand-badge span { color: #818cf8; font-size: 0.7rem; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase; }
    .brand-dot { width: 6px; height: 6px; border-radius: 50%; background: #818cf8; }
    .brand-title { color: #fff; font-weight: 600; font-size: 0.9rem; line-height: 1.3; }
    .brand-sub   { color: rgba(255,255,255,0.35); font-size: 0.7rem; margin-top: 0.1rem; }

    .sidebar-nav { flex: 1; padding: 0.75rem; overflow-y: auto; }
    .nav-section-label {
      color: rgba(255,255,255,0.25); font-size: 0.65rem; font-weight: 600;
      text-transform: uppercase; letter-spacing: 1px;
      padding: 0.75rem 0.75rem 0.35rem;
    }
    .gallery-item:hover .gallery-del-btn { opacity: 1 !important; }
    .nav-item {
      display: flex; align-items: center; gap: 0.75rem;
      padding: 0.65rem 0.85rem; border-radius: 10px; margin-bottom: 2px;
      color: rgba(255,255,255,0.5); font-size: 0.85rem; font-weight: 500;
      text-decoration: none; transition: all 0.15s; cursor: pointer;
    }
    .nav-item:hover  { color: #fff; background: rgba(255,255,255,0.06); }
    .nav-item.active { color: #fff; background: rgba(99,102,241,0.2); }
    .nav-item.active .nav-icon { color: #818cf8; }
    .nav-icon { width: 18px; height: 18px; flex-shrink: 0; }
    .nav-badge {
      margin-left: auto; background: rgba(99,102,241,0.25); color: #818cf8;
      font-size: 0.65rem; font-weight: 600; padding: 0.15rem 0.45rem;
      border-radius: 20px;
    }

    .sidebar-footer {
      padding: 0.75rem; border-top: 1px solid rgba(255,255,255,0.07); margin-top: auto;
    }
    .user-card {
      background: rgba(255,255,255,0.04); border-radius: 10px;
      padding: 0.75rem; margin-bottom: 0.5rem;
      display: flex; align-items: center; gap: 0.65rem;
    }
    .user-avatar {
      width: 34px; height: 34px; border-radius: 9px;
      background: rgba(99,102,241,0.2); display: flex; align-items: center;
      justify-content: center; color: #818cf8; font-weight: 700; font-size: 0.85rem; flex-shrink: 0;
    }
    .user-name  { color: #fff; font-size: 0.8rem; font-weight: 500; }
    .user-role  { color: rgba(255,255,255,0.3); font-size: 0.68rem; }
    .btn-logout {
      display: flex; align-items: center; gap: 0.6rem; width: 100%;
      padding: 0.55rem 0.85rem; border-radius: 10px; border: none; background: none;
      color: rgba(255,255,255,0.4); font-size: 0.82rem; cursor: pointer;
      font-family: 'Inter', sans-serif; transition: all 0.15s; text-align: left;
    }
    .btn-logout:hover { color: #f87171; background: rgba(248,113,113,0.08); }

    /* ── Main ── */
    .main { margin-left: 240px; min-height: 100vh; }
    .topbar {
      position: sticky; top: 0; z-index: 50;
      background: rgba(255,255,255,0.88); backdrop-filter: blur(10px);
      border-bottom: 1px solid rgba(0,0,0,0.05);
      padding: 1rem 2rem; display: flex; align-items: center; justify-content: space-between;
    }
    .topbar-left h5 { margin: 0; font-size: 1rem; font-weight: 600; color: #111827; }
    .topbar-left p  { margin: 0; font-size: 0.75rem; color: #9ca3af; }
    .topbar-actions { display: flex; align-items: center; gap: 0.75rem; }

    .btn-primary-dark {
      background: #111827; color: #fff; border: none; border-radius: 10px;
      padding: 0.55rem 1.1rem; font-size: 0.85rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer;
      display: inline-flex; align-items: center; gap: 0.4rem;
      transition: background 0.2s, transform 0.15s;
    }
    .btn-primary-dark:hover { background: #1f2937; transform: translateY(-1px); }

    .content { padding: 2rem; }

    /* ── Stat Cards ── */
    .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; margin-bottom: 2rem; }
    .stat-card {
      background: #fff; border-radius: 16px; padding: 1.25rem;
      box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
      transition: box-shadow 0.2s, transform 0.2s;
    }
    .stat-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,0.08); transform: translateY(-2px); }
    .stat-icon-wrap {
      width: 42px; height: 42px; border-radius: 12px;
      display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;
    }
    .stat-value { font-size: 1.8rem; font-weight: 700; color: #111827; line-height: 1; }
    .stat-label { font-size: 0.72rem; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 0.25rem; }
    .stat-trend { font-size: 0.72rem; color: #10b981; margin-top: 0.5rem; display: flex; align-items: center; gap: 0.25rem; }

    /* ── Content Card ── */
    .content-card {
      background: #fff; border-radius: 16px;
      box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
      overflow: hidden; margin-bottom: 1.5rem;
    }
    .card-header-bar {
      padding: 1rem 1.25rem; border-bottom: 1px solid rgba(0,0,0,0.04);
      display: flex; align-items: center; justify-content: space-between;
    }
    .card-header-bar h6 { margin: 0; font-size: 0.875rem; font-weight: 600; color: #111827; }
    .card-header-bar p  { margin: 0; font-size: 0.72rem; color: #9ca3af; }

    /* ── Table ── */
    .data-table { width: 100%; border-collapse: collapse; }
    .data-table thead tr { background: #f9fafb; }
    .data-table th {
      padding: 0.65rem 1.25rem; font-size: 0.7rem; font-weight: 600;
      color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; text-align: left;
    }
    .data-table td {
      padding: 0.9rem 1.25rem; font-size: 0.85rem; color: #374151;
      border-top: 1px solid rgba(0,0,0,0.04);
    }
    .data-table tbody tr { transition: background 0.15s; }
    .data-table tbody tr:hover { background: #f9fafb; }

    .member-avatar {
      width: 34px; height: 34px; border-radius: 9px;
      background: #f3f4f6; display: inline-flex; align-items: center;
      justify-content: center; font-weight: 700; font-size: 0.8rem; color: #6b7280;
      margin-right: 0.65rem; flex-shrink: 0;
    }
    .member-info { display: flex; align-items: center; }
    .member-name  { font-weight: 500; color: #111827; }
    .member-email { font-size: 0.73rem; color: #9ca3af; }

    .role-badge {
      display: inline-block; font-size: 0.68rem; font-weight: 600;
      padding: 0.2rem 0.6rem; border-radius: 20px; text-transform: capitalize;
    }
    .role-organizer { background: rgba(99,102,241,0.1); color: #6366f1; border: 1px solid rgba(99,102,241,0.2); }
    .role-member    { background: rgba(16,185,129,0.1); color: #059669; border: 1px solid rgba(16,185,129,0.2); }

    .status-dot {
      width: 7px; height: 7px; border-radius: 50%; display: inline-block; margin-right: 0.4rem;
    }
    .status-active   { background: #10b981; }
    .status-inactive { background: #d1d5db; }

    /* ── Announcements ── */
    .announcement-card {
      border: 1px solid rgba(0,0,0,0.06); border-radius: 14px;
      overflow: hidden;
      margin-bottom: 1rem; transition: box-shadow 0.2s, transform 0.2s;
      background: #fff;
    }
    .announcement-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,0.07); transform: translateY(-1px); }
    .ann-card-body-pad { padding: 1.25rem; }
    .announcement-header { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 0.6rem; }
    .announcement-title { font-size: 0.95rem; font-weight: 600; color: #111827; margin: 0; }
    .announcement-meta  { font-size: 0.72rem; color: #9ca3af; margin-top: 0.2rem; }
    .announcement-body  { font-size: 0.85rem; color: #4b5563; line-height: 1.6; }
    .announcement-img   { width: 100%; border-radius: 0; margin-top: 0.85rem; max-height: 240px; object-fit: cover; display: block; }

    /* ── Reaction + Comment Stats Bar (organizer read-only) ── */
    .ann-stats-bar {
      display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;
      padding: 0.6rem 1.25rem; border-top: 1px solid rgba(0,0,0,0.05);
      background: #fafafa;
    }
    .stat-pill {
      display: inline-flex; align-items: center; gap: 0.3rem;
      background: #fff; border: 1px solid #e5e7eb; border-radius: 20px;
      padding: 0.22rem 0.6rem; font-size: 0.78rem; color: #374151; font-weight: 500;
      cursor: default; user-select: none;
    }
    .stat-pill.has-data { border-color: #c7d2fe; background: #eef2ff; color: #4f46e5; }
    .stat-pill .pill-count { font-weight: 700; font-size: 0.75rem; }
    .view-comments-btn {
      margin-left: auto; display: inline-flex; align-items: center; gap: 0.35rem;
      background: none; border: 1px solid #e5e7eb; border-radius: 20px;
      padding: 0.22rem 0.7rem; font-size: 0.75rem; font-weight: 600;
      color: #6b7280; cursor: pointer; font-family: 'Inter', sans-serif;
      transition: all 0.15s;
    }
    .view-comments-btn:hover { border-color: #6366f1; color: #6366f1; background: #eef2ff; }
    .view-comments-btn .vc-count {
      background: #e0e7ff; color: #6366f1; font-size: 0.65rem;
      padding: 0.05rem 0.35rem; border-radius: 10px; font-weight: 700;
    }

    /* ── Gallery ── */
    .gallery-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; }
    .gallery-item {
      border-radius: 14px; overflow: hidden; position: relative;
      aspect-ratio: 4/3; cursor: pointer;
      box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    }
    .gallery-item img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s; }
    .gallery-item:hover img { transform: scale(1.05); }
    .gallery-overlay {
      position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,0.6), transparent);
      opacity: 0; transition: opacity 0.3s; display: flex; align-items: flex-end; padding: 1rem;
    }
    .gallery-item:hover .gallery-overlay { opacity: 1; }
    .gallery-caption { color: #fff; font-size: 0.8rem; font-weight: 500; }

    /* ── Attendance ── */
    .attendance-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; }
    .attendance-member {
      display: flex; align-items: center; gap: 0.85rem;
      background: #fff; border: 1px solid rgba(0,0,0,0.05);
      border-radius: 14px; padding: 1rem; transition: box-shadow 0.2s;
    }
    .attendance-member:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.07); }
    .present-badge {
      margin-left: auto; font-size: 0.7rem; font-weight: 600;
      padding: 0.25rem 0.65rem; border-radius: 20px;
    }
    .badge-present  { background: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; }
    .badge-absent   { background: #f3f4f6; color: #6b7280; border: 1px solid #e5e7eb; }

    /* ── Empty State ── */
    .empty-state { padding: 3.5rem 1rem; text-align: center; }
    .empty-icon {
      width: 56px; height: 56px; border-radius: 16px; background: #f3f4f6;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 1rem; font-size: 1.5rem;
    }
    .empty-title { font-size: 0.95rem; font-weight: 600; color: #111827; margin-bottom: 0.35rem; }
    .empty-sub   { font-size: 0.82rem; color: #9ca3af; }

    /* ── Search ── */
    .search-wrap { position: relative; }
    .search-wrap svg { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #9ca3af; pointer-events: none; }
    .search-wrap input {
      padding-left: 2.25rem; height: 38px; border: 1.5px solid #e5e7eb;
      border-radius: 10px; font-size: 0.85rem; font-family: 'Inter', sans-serif;
      outline: none; width: 240px; transition: border-color 0.2s; background: #fafafa;
    }
    .search-wrap input:focus { border-color: #6366f1; background: #fff; }

    /* ── Modal ── */
    .modal-overlay {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,0.4); backdrop-filter: blur(4px);
      z-index: 200; align-items: center; justify-content: center; padding: 1rem;
    }
    .modal-overlay.show { display: flex; }
    .modal-box {
      background: #fff; border-radius: 20px; padding: 2rem;
      width: 100%; max-width: 480px; box-shadow: 0 24px 64px rgba(0,0,0,0.15);
      animation: slideUp 0.3s cubic-bezier(0.16,1,0.3,1);
    }
    @keyframes slideUp {
      from { opacity:0; transform:translateY(16px); }
      to   { opacity:1; transform:translateY(0); }
    }
    .modal-box h5 { font-size: 1rem; font-weight: 700; color: #111827; margin: 0 0 0.25rem; }
    .modal-box p  { font-size: 0.8rem; color: #9ca3af; margin: 0 0 1.5rem; }
    .form-label-sm { font-size: 0.75rem; font-weight: 600; color: #374151; margin-bottom: 0.4rem; display: block; }
    .form-ctrl {
      width: 100%; border: 1.5px solid #e5e7eb; border-radius: 10px;
      padding: 0.65rem 0.9rem; font-size: 0.875rem; font-family: 'Inter', sans-serif;
      outline: none; margin-bottom: 1rem; transition: border-color 0.2s; color: #111827;
      background: #fafafa;
    }
    .form-ctrl:focus { border-color: #6366f1; background: #fff; }
    .modal-footer { display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 0.5rem; }
    .btn-cancel {
      background: #f3f4f6; color: #374151; border: none; border-radius: 10px;
      padding: 0.6rem 1.1rem; font-size: 0.85rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer; transition: background 0.15s;
    }
    .btn-cancel:hover { background: #e5e7eb; }
    .btn-submit {
      background: #111827; color: #fff; border: none; border-radius: 10px;
      padding: 0.6rem 1.25rem; font-size: 0.85rem; font-weight: 500;
      font-family: 'Inter', sans-serif; cursor: pointer;
      display: inline-flex; align-items: center; gap: 0.4rem;
      transition: background 0.2s;
    }
    .btn-submit:hover { background: #1f2937; }

    .btn-icon {
      background: none; border: none; padding: 0.35rem; border-radius: 8px;
      color: #9ca3af; cursor: pointer; transition: all 0.15s; line-height: 1;
    }
    .btn-icon:hover         { background: #f3f4f6; color: #111827; }
    .btn-icon.danger:hover  { background: #fee2e2; color: #dc2626; }

    /* ── Dashboard ── */
    .activity-item {
      display: flex; align-items: center; gap: 0.85rem;
      padding: 0.85rem 0; border-bottom: 1px solid rgba(0,0,0,0.04);
    }
    .activity-item:last-child { border-bottom: none; }
    .activity-icon {
      width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0;
      display: flex; align-items: center; justify-content: center; font-size: 0.9rem;
    }
    .activity-text  { font-size: 0.83rem; color: #374151; }
    .activity-time  { font-size: 0.72rem; color: #9ca3af; margin-top: 0.1rem; }

    .tab-content { animation: fadeIn 0.25s ease; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

    .ws-status {
      display: inline-flex; align-items: center; gap: 0.4rem;
      background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.2);
      color: #059669; font-size: 0.7rem; font-weight: 600;
      padding: 0.2rem 0.6rem; border-radius: 20px;
    }
    .ws-status-dot { width: 5px; height: 5px; border-radius: 50%; background: #10b981; }

    /* ── Read-only Comments Panel ── */
    .comments-overlay {
      position: fixed; inset: 0; z-index: 500;
      background: rgba(0,0,0,0.35); backdrop-filter: blur(3px);
      opacity: 0; pointer-events: none; transition: opacity 0.3s;
    }
    .comments-overlay.open { opacity: 1; pointer-events: all; }
    .comments-panel {
      position: fixed; top: 0; right: -440px; bottom: 0;
      width: 420px; background: #fff; z-index: 501;
      display: flex; flex-direction: column;
      box-shadow: -8px 0 40px rgba(0,0,0,0.12);
      transition: right 0.35s cubic-bezier(0.16,1,0.3,1);
    }
    .comments-panel.open { right: 0; }
    .cp-header {
      padding: 1.25rem 1.5rem; border-bottom: 1px solid rgba(0,0,0,0.06);
      display: flex; align-items: center; justify-content: space-between; flex-shrink: 0;
    }
    .cp-title    { font-size: 1rem; font-weight: 700; color: #111827; }
    .cp-subtitle { font-size: 0.72rem; color: #9ca3af; margin-top: 0.1rem; }
    .cp-close {
      width: 32px; height: 32px; border-radius: 8px; border: none;
      background: #f1f5f9; color: #64748b; cursor: pointer; font-size: 1rem;
      display: flex; align-items: center; justify-content: center; transition: all 0.15s;
    }
    .cp-close:hover { background: #fee2e2; color: #dc2626; }
    .cp-context {
      padding: 0.85rem 1.5rem; background: #fafafa;
      border-bottom: 1px solid rgba(0,0,0,0.05); flex-shrink: 0;
    }
    .cp-context-label { font-size: 0.65rem; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 0.2rem; }
    .cp-context-title { font-size: 0.83rem; font-weight: 600; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cp-body { flex: 1; overflow-y: auto; padding: 1rem 1.5rem; display: flex; flex-direction: column; gap: 0.85rem; }
    .cp-read-only-note {
      font-size: 0.72rem; color: #94a3b8; text-align: center;
      padding: 0.65rem 1rem; border-top: 1px solid rgba(0,0,0,0.06);
      flex-shrink: 0; background: #fafafa;
      display: flex; align-items: center; justify-content: center; gap: 0.4rem;
    }
    .cp-empty { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.5rem; color: #94a3b8; }
    .cp-empty p { font-size: 0.82rem; margin: 0; }

    /* comment bubble */
    .cm-bubble { display: flex; gap: 0.65rem; animation: cmIn 0.22s ease; }
    @keyframes cmIn { from{opacity:0;transform:translateY(4px)} to{opacity:1;transform:none} }
    .cm-avatar {
      width: 30px; height: 30px; border-radius: 8px; flex-shrink: 0;
      background: linear-gradient(135deg, #6366f1, #8b5cf6);
      display: flex; align-items: center; justify-content: center;
      color: #fff; font-weight: 700; font-size: 0.75rem;
    }
    .cm-body-wrap { flex: 1; min-width: 0; }
    .cm-meta { display: flex; align-items: baseline; gap: 0.5rem; margin-bottom: 0.2rem; }
    .cm-name { font-size: 0.78rem; font-weight: 700; color: #0f172a; }
    .cm-time { font-size: 0.67rem; color: #94a3b8; }
    .cm-text { font-size: 0.83rem; color: #334155; line-height: 1.55; background: #f8fafc; border-radius: 0 10px 10px 10px; padding: 0.55rem 0.75rem; }

    ::-webkit-scrollbar { width: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: rgba(0,0,0,0.11); border-radius: 10px; }
  </style>
</head>
<body>

<!-- ── SIDEBAR ─────────────────────────────────────────────── -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-badge">
      <div class="brand-dot"></div>
      <span>Organizer</span>
    </div>
    <div class="brand-title"><?= htmlspecialchars($workspace['name']) ?></div>
    <div class="brand-sub">Event Workspace</div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Navigation</div>
    <a href="?tab=dashboard" class="nav-item <?= $tab==='dashboard'?'active':'' ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
      Dashboard
    </a>
    <a href="?tab=members" class="nav-item <?= $tab==='members'?'active':'' ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Members
      <span class="nav-badge"><?= $totalMembers ?></span>
    </a>
    <a href="?tab=announcements" class="nav-item <?= $tab==='announcements'?'active':'' ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3z"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Announcements
      <span class="nav-badge"><?= $totalAnnouncements ?></span>
    </a>
    <a href="?tab=gallery" class="nav-item <?= $tab==='gallery'?'active':'' ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
      Gallery
      <span class="nav-badge"><?= count($galleryItems) ?></span>
    </a>
    <a href="?tab=attendance" class="nav-item <?= $tab==='attendance'?'active':'' ?>">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
      Attendance
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="user-avatar"><?= strtoupper(substr($_SESSION['name'] ?? 'O', 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= htmlspecialchars($_SESSION['name'] ?? 'Organizer') ?></div>
        <div class="user-role">Organizer</div>
      </div>
    </div>
    <a href="../API/login/logout.php" style="text-decoration:none">
      <button class="btn-logout">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Sign out
      </button>
    </a>
  </div>
</aside>

<!-- ── MAIN ────────────────────────────────────────────────── -->
<main class="main">

  <div class="topbar">
    <div class="topbar-left">
      <h5>
        <?php $labels = ['dashboard'=>'Dashboard','members'=>'Members','announcements'=>'Announcements','gallery'=>'Gallery','attendance'=>'Attendance']; ?>
        <?= $labels[$tab] ?? 'Dashboard' ?>
      </h5>
      <p><?= htmlspecialchars($workspace['name']) ?> &mdash; <?= date('F j, Y') ?></p>
    </div>
    <div class="topbar-actions">
      <span class="ws-status"><div class="ws-status-dot"></div> Active</span>
      <?php if ($tab === 'members'): ?>
        <button class="btn-primary-dark" onclick="document.getElementById('addMemberModal').classList.add('show')">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Member
        </button>
      <?php elseif ($tab === 'announcements'): ?>
        <button class="btn-primary-dark" onclick="document.getElementById('postModal').classList.add('show')">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          New Post
        </button>
      <?php endif; ?>
    </div>
  </div>

  <div class="content tab-content">

  <!-- ═══════════════════════ DASHBOARD TAB ═══════════════════════ -->
  <?php if ($tab === 'dashboard'): ?>

    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon-wrap" style="background:rgba(99,102,241,0.1)">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div class="stat-value"><?= $totalMembers ?></div>
        <div class="stat-label">Total Members</div>
        <div class="stat-trend">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
          <?= $activeMembers ?> active
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon-wrap" style="background:rgba(245,158,11,0.1)">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3z"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        </div>
        <div class="stat-value"><?= $totalAnnouncements ?></div>
        <div class="stat-label">Announcements</div>
        <div class="stat-trend" style="color:#f59e0b">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          Latest post
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon-wrap" style="background:rgba(16,185,129,0.1)">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
        </div>
        <div class="stat-value"><?= count($galleryItems) ?></div>
        <div class="stat-label">Gallery Items</div>
        <div class="stat-trend" style="color:#10b981">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
          Media posts
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon-wrap" style="background:rgba(239,68,68,0.1)">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        </div>
        <div class="stat-value"><?= count(array_filter($members, fn($m) => $m['is_active'] == 1)) ?></div>
        <div class="stat-label">Active Users</div>
        <div class="stat-trend" style="color:#6b7280">In workspace</div>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem">
      <div class="content-card">
        <div class="card-header-bar">
          <div><h6>Recent Members</h6><p>Latest to join the workspace</p></div>
          <a href="?tab=members" style="font-size:0.78rem;color:#6366f1;text-decoration:none;font-weight:500">View all</a>
        </div>
        <div style="padding:0.5rem 0">
          <?php
          $recentMembers = array_filter($members, fn($m) => $m['role'] === 'member');
          $recentMembers = array_slice(array_values($recentMembers), 0, 5);
          if (empty($recentMembers)): ?>
            <div class="empty-state" style="padding:2rem">
              <div class="empty-icon">👥</div>
              <div class="empty-title">No members yet</div>
            </div>
          <?php else: foreach ($recentMembers as $m): ?>
          <div class="activity-item" style="padding:0.75rem 1.25rem">
            <div class="member-avatar"><?= strtoupper(substr($m['name'],0,1)) ?></div>
            <div>
              <div class="activity-text" style="font-weight:500;color:#111827"><?= htmlspecialchars($m['name']) ?></div>
              <div class="activity-time"><?= htmlspecialchars($m['email']) ?></div>
            </div>
            <span class="status-dot <?= $m['is_active']?'status-active':'status-inactive' ?>" style="margin-left:auto"></span>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <div class="content-card">
        <div class="card-header-bar">
          <div><h6>Recent Announcements</h6><p>Latest posts in workspace</p></div>
          <a href="?tab=announcements" style="font-size:0.78rem;color:#6366f1;text-decoration:none;font-weight:500">View all</a>
        </div>
        <div style="padding:0.5rem 0">
          <?php $recentAnn = array_slice($announcements, 0, 5);
          if (empty($recentAnn)): ?>
            <div class="empty-state" style="padding:2rem">
              <div class="empty-icon">📢</div>
              <div class="empty-title">No announcements yet</div>
            </div>
          <?php else: foreach ($recentAnn as $a): ?>
          <div class="activity-item" style="padding:0.75rem 1.25rem">
            <div class="activity-icon" style="background:rgba(245,158,11,0.1)">📢</div>
            <div style="flex:1;min-width:0">
              <div class="activity-text" style="font-weight:500;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($a['title'] ?? 'Announcement') ?></div>
              <div class="activity-time"><?= date('M j', strtotime($a['created_at'])) ?></div>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

  <!-- ═══════════════════════ MEMBERS TAB ═══════════════════════ -->
  <?php elseif ($tab === 'members'): ?>

    <div class="content-card">
      <div class="card-header-bar">
        <div>
          <h6>Workspace Members</h6>
          <p><?= count($members) ?> total &mdash; <?= $totalMembers ?> members, <?= count($members) - $totalMembers ?> organizer(s)</p>
        </div>
        <div class="search-wrap">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="text" id="memberSearch" placeholder="Search members…" oninput="filterMembers(this.value)">
        </div>
      </div>
      <table class="data-table" id="membersTable">
        <thead>
          <tr>
            <th>Member</th><th>Role</th><th>Status</th><th>Joined</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($members)): ?>
          <tr><td colspan="5">
            <div class="empty-state">
              <div class="empty-icon">👥</div>
              <div class="empty-title">No members yet</div>
              <div class="empty-sub">Add your first member using the button above</div>
            </div>
          </td></tr>
          <?php else: foreach ($members as $m): ?>
          <tr class="member-row" data-name="<?= htmlspecialchars(strtolower($m['name'])) ?>" data-email="<?= htmlspecialchars(strtolower($m['email'])) ?>">
            <td>
              <div class="member-info">
                <div class="member-avatar"><?= strtoupper(substr($m['name'],0,1)) ?></div>
                <div>
                  <div class="member-name"><?= htmlspecialchars($m['name']) ?></div>
                  <div class="member-email"><?= htmlspecialchars($m['email']) ?></div>
                </div>
              </div>
            </td>
            <td><span class="role-badge role-<?= $m['role'] ?>"><?= ucfirst($m['role']) ?></span></td>
            <td>
              <span class="status-dot <?= $m['is_active']?'status-active':'status-inactive' ?>"></span>
              <?= $m['is_active'] ? 'Active' : 'Inactive' ?>
            </td>
            <td style="color:#9ca3af;font-size:0.8rem"><?= date('M j, Y', strtotime($m['joined_at'])) ?></td>
            <td style="text-align:right">
              <?php if ($m['role'] === 'member'): ?>
              <button class="btn-icon danger" title="Remove" onclick="removeMember(<?= $m['user_id'] ?>, '<?= htmlspecialchars($m['name'], ENT_QUOTES) ?>')">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
              </button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

  <!-- ═══════════════════════ ANNOUNCEMENTS TAB ═══════════════════════ -->
  <?php elseif ($tab === 'announcements'): ?>

    <?php if (empty($announcements)): ?>
    <div class="content-card">
      <div class="empty-state">
        <div class="empty-icon">📢</div>
        <div class="empty-title">No announcements yet</div>
        <div class="empty-sub">Click "New Post" to share something with your workspace</div>
      </div>
    </div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;align-items:start">
      <?php
      $emojis = ['❤️','👍','😮','😂'];
      foreach ($announcements as $a):
        $aid        = (int)$a['announcement_id'];
        $rCounts    = $annReactionCounts[$aid] ?? [];
        $cCount     = $annCommentCounts[$aid]  ?? 0;
        $totalReactions = array_sum($rCounts);
      ?>
      <div class="announcement-card" id="ann-<?= $aid ?>">
        <div class="ann-card-body-pad">
          <div class="announcement-header">
            <div style="flex:1;min-width:0">
              <div class="announcement-title"><?= htmlspecialchars($a['title'] ?? 'Announcement') ?></div>
              <div class="announcement-meta">
                Posted by <?= htmlspecialchars($a['posted_by_name']) ?> &middot;
                <?= date('M j, Y \a\t g:i A', strtotime($a['created_at'])) ?>
              </div>
            </div>
            <button class="btn-icon danger" onclick="deleteAnnouncement(<?= $aid ?>)" title="Delete">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
            </button>
          </div>
          <?php if (!empty($a['content'])): ?>
          <div class="announcement-body"><?= nl2br(htmlspecialchars($a['content'])) ?></div>
          <?php endif; ?>
        </div>

        <?php if (!empty($a['image_url'])): ?>
          <img src="<?= htmlspecialchars($a['image_url']) ?>" alt="Announcement image" class="announcement-img"
               onclick="viewImage('<?= htmlspecialchars($a['image_url']) ?>', '<?= htmlspecialchars($a['title'] ?? '', ENT_QUOTES) ?>')"
               style="cursor:pointer">
        <?php endif; ?>

        <!-- ── Reactions + Comments stats bar ── -->
        <div class="ann-stats-bar">
          <?php if (empty($rCounts) && $cCount === 0): ?>
            <span style="font-size:0.75rem;color:#c4c4c4;font-style:italic">No reactions or comments yet</span>
          <?php else: ?>
            <?php foreach ($emojis as $emoji):
              $cnt = $rCounts[$emoji] ?? 0;
              if ($cnt === 0) continue;
            ?>
            <span class="stat-pill has-data" title="<?= $cnt ?> <?= $emoji ?> reaction<?= $cnt!==1?'s':'' ?>">
              <?= $emoji ?> <span class="pill-count"><?= $cnt ?></span>
            </span>
            <?php endforeach; ?>

            <?php if ($totalReactions > 0): ?>
            <span class="stat-pill" style="color:#6b7280;border-color:#e5e7eb;background:#f9fafb" title="Total reactions">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
              <?= $totalReactions ?> total
            </span>
            <?php endif; ?>
          <?php endif; ?>

          <!-- Comment count + view button -->
          <button class="view-comments-btn"
                  onclick="viewComments(<?= $aid ?>, '<?= htmlspecialchars(addslashes($a['title'] ?? 'Announcement')) ?>')">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            View Comments
            <?php if ($cCount > 0): ?>
            <span class="vc-count"><?= $cCount ?></span>
            <?php endif; ?>
          </button>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  <!-- ═══════════════════════ GALLERY TAB ═══════════════════════ -->
  <?php elseif ($tab === 'gallery'): ?>

    <div style="display:grid;grid-template-columns:1fr 360px;gap:1.5rem;align-items:start">
      <div>
        <?php if (empty($galleryByDate)): ?>
        <div class="content-card">
          <div class="empty-state">
            <div class="empty-icon">🖼️</div>
            <div class="empty-title">No photos yet</div>
            <div class="empty-sub">Upload the first event photo using the panel on the right</div>
          </div>
        </div>
        <?php else:
          $today     = date('Y-m-d');
          $yesterday = date('Y-m-d', strtotime('-1 day'));
          foreach ($galleryByDate as $dateKey => $photos):
            if ($dateKey === $today)         $dateLabel = 'Today';
            elseif ($dateKey === $yesterday) $dateLabel = 'Yesterday';
            else                             $dateLabel = date('F j, Y', strtotime($dateKey));
        ?>
        <div style="margin-bottom:2rem">
          <div style="font-size:0.75rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:0.85rem;display:flex;align-items:center;gap:0.6rem">
            <span><?= $dateLabel ?></span>
            <span style="flex:1;height:1px;background:rgba(0,0,0,0.07)"></span>
            <span style="font-weight:400;color:#9ca3af"><?= count($photos) ?> photo<?= count($photos) !== 1 ? 's' : '' ?></span>
          </div>
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:0.75rem">
            <?php foreach ($photos as $photo): ?>
            <div class="gallery-item" onclick="viewImage('<?= htmlspecialchars($photo['image_url']) ?>', '<?= htmlspecialchars($photo['caption'] ?? '', ENT_QUOTES) ?>')" style="position:relative">
              <img src="<?= htmlspecialchars($photo['image_url']) ?>" alt="<?= htmlspecialchars($photo['caption'] ?? '') ?>" loading="lazy">
              <div class="gallery-overlay">
                <div style="width:100%">
                  <?php if (!empty($photo['caption'])): ?>
                  <div class="gallery-caption"><?= htmlspecialchars($photo['caption']) ?></div>
                  <?php endif; ?>
                  <div style="font-size:0.68rem;color:rgba(255,255,255,0.6);margin-top:0.2rem"><?= htmlspecialchars($photo['uploaded_by_name']) ?></div>
                </div>
              </div>
              <?php if ($_SESSION['role'] === 'organizer'): ?>
              <button onclick="event.stopPropagation();deleteGalleryPhoto(<?= $photo['photo_id'] ?>, this.closest('.gallery-item'))"
                style="position:absolute;top:0.5rem;right:0.5rem;background:rgba(0,0,0,0.5);border:none;border-radius:6px;padding:0.3rem;cursor:pointer;opacity:0;transition:opacity 0.2s;line-height:1"
                class="gallery-del-btn" title="Delete">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- Upload panel -->
      <div class="content-card" style="position:sticky;top:80px">
        <div class="card-header-bar">
          <div><h6>Upload Photo</h6><p>Add event memories to the gallery</p></div>
        </div>
        <div style="padding:1.25rem">
          <form id="galleryUploadForm" onsubmit="uploadGalleryPhoto(event)">
            <div id="galUploadZone" onclick="document.getElementById('galImageInput').click()" style="border:2px dashed #e5e7eb;border-radius:12px;padding:1.5rem;text-align:center;cursor:pointer;transition:border-color 0.2s,background 0.2s;background:#fafafa;margin-bottom:1rem">
              <div id="galUploadPlaceholder">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:0.5rem"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                <div style="font-size:0.82rem;color:#6b7280;font-weight:500">Click to choose photo</div>
                <div style="font-size:0.72rem;color:#9ca3af;margin-top:0.2rem">JPG, PNG, GIF, WEBP — max 5MB</div>
              </div>
              <img id="galImagePreview" src="" alt="" style="display:none;max-width:100%;max-height:180px;border-radius:8px;object-fit:contain">
            </div>
            <input type="file" id="galImageInput" name="image" accept="image/*" style="display:none" onchange="previewGalImage(this)">
            <label class="form-label-sm">Caption <span style="color:#9ca3af;font-weight:400">(optional)</span></label>
            <input type="text" name="caption" class="form-ctrl" placeholder="What's happening here?">
            <button type="submit" class="btn-submit" id="galUploadBtn" style="width:100%;justify-content:center">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
              Upload Photo
            </button>
          </form>
          <?php if (!empty($galleryPhotos)): ?>
          <div style="margin-top:1.25rem;padding-top:1rem;border-top:1px solid rgba(0,0,0,0.06)">
            <div style="font-size:0.72rem;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.5rem">Stats</div>
            <div style="display:flex;gap:1rem">
              <div><div style="font-size:1.25rem;font-weight:700;color:#111827"><?= count($galleryPhotos) ?></div><div style="font-size:0.7rem;color:#9ca3af">Total photos</div></div>
              <div><div style="font-size:1.25rem;font-weight:700;color:#111827"><?= count($galleryByDate) ?></div><div style="font-size:0.7rem;color:#9ca3af">Days with photos</div></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  <!-- ═══════════════════════ ATTENDANCE TAB ═══════════════════════ -->
  <?php elseif ($tab === 'attendance'): ?>

    <div class="content-card" style="margin-bottom:1.5rem">
      <div class="card-header-bar">
        <div><h6>Member Attendance</h6><p>Track who is present in this workspace</p></div>
        <span style="font-size:0.78rem;color:#6b7280"><?= $activeMembers ?> of <?= $totalMembers ?> active</span>
      </div>
      <div style="padding:1.25rem">
        <div class="attendance-grid">
          <?php
          $onlyMembers = array_filter($members, fn($m) => $m['role'] === 'member');
          if (empty($onlyMembers)): ?>
          <div style="grid-column:1/-1">
            <div class="empty-state">
              <div class="empty-icon">📋</div>
              <div class="empty-title">No members to track</div>
              <div class="empty-sub">Add members first to track their attendance</div>
            </div>
          </div>
          <?php else: foreach ($onlyMembers as $m): ?>
          <div class="attendance-member">
            <div class="member-avatar" style="width:40px;height:40px;border-radius:11px;font-size:0.9rem"><?= strtoupper(substr($m['name'],0,1)) ?></div>
            <div>
              <div style="font-weight:500;color:#111827;font-size:0.875rem"><?= htmlspecialchars($m['name']) ?></div>
              <div style="font-size:0.72rem;color:#9ca3af"><?= htmlspecialchars($m['email']) ?></div>
            </div>
            <span class="present-badge <?= $m['is_active'] ? 'badge-present' : 'badge-absent' ?>">
              <?= $m['is_active'] ? 'Present' : 'Absent' ?>
            </span>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

  <?php endif; ?>
  </div>
</main>

<!-- ── READ-ONLY COMMENTS PANEL ───────────────────────────── -->
<div class="comments-overlay" id="commentsOverlay" onclick="closeComments()"></div>
<div class="comments-panel" id="commentsPanel">
  <div class="cp-header">
    <div>
      <div class="cp-title">Member Comments</div>
      <div class="cp-subtitle">Read-only view — organizer</div>
    </div>
    <button class="cp-close" onclick="closeComments()">✕</button>
  </div>
  <div class="cp-context" id="cpContext">
    <div class="cp-context-label">Announcement</div>
    <div class="cp-context-title" id="cpContextTitle"></div>
  </div>
  <div class="cp-body" id="cpBody">
    <div class="cp-empty">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <p>No comments yet</p>
    </div>
  </div>
  <div class="cp-read-only-note">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
    Viewing member comments — organizer view only
  </div>
</div>

<!-- ── ADD MEMBER MODAL ───────────────────────────────────── -->
<div class="modal-overlay" id="addMemberModal">
  <div class="modal-box">
    <h5>Add Member</h5>
    <p>Invite someone to join this workspace</p>
    <form id="addMemberForm" onsubmit="addMember(event)">
      <label class="form-label-sm">Full Name</label>
      <input type="text" name="name" class="form-ctrl" placeholder="e.g. Maria Santos" required>
      <label class="form-label-sm">Email Address</label>
      <input type="email" name="email" class="form-ctrl" placeholder="member@example.com" required>
      <label class="form-label-sm">Password</label>
      <input type="text" name="password" class="form-ctrl" placeholder="Temporary password" required>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="document.getElementById('addMemberModal').classList.remove('show')">Cancel</button>
        <button type="submit" class="btn-submit">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Member
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ── POST ANNOUNCEMENT MODAL ───────────────────────────── -->
<div class="modal-overlay" id="postModal">
  <div class="modal-box" style="max-width:520px">
    <h5>New Announcement</h5>
    <p>Share something with your workspace members</p>
    <form id="postForm" onsubmit="postAnnouncement(event)" enctype="multipart/form-data">
      <label class="form-label-sm">Title</label>
      <input type="text" name="title" class="form-ctrl" placeholder="Announcement title" required>
      <label class="form-label-sm">Content</label>
      <textarea name="content" class="form-ctrl" rows="3" placeholder="Write your announcement… (optional if uploading an image)" style="resize:vertical"></textarea>
      <label class="form-label-sm">Image <span style="color:#9ca3af;font-weight:400">(optional)</span></label>
      <div id="uploadZone" onclick="document.getElementById('imageInput').click()" style="border:2px dashed #e5e7eb;border-radius:12px;padding:1.25rem;text-align:center;cursor:pointer;transition:border-color 0.2s,background 0.2s;margin-bottom:1rem;background:#fafafa;">
        <div id="uploadPlaceholder">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:0.5rem"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
          <div style="font-size:0.82rem;color:#6b7280;font-weight:500">Click to upload image</div>
          <div style="font-size:0.72rem;color:#9ca3af;margin-top:0.2rem">JPG, PNG, GIF, WEBP — max 5MB</div>
        </div>
        <img id="imagePreview" src="" alt="Preview" style="display:none;max-width:100%;max-height:180px;border-radius:8px;object-fit:contain;">
      </div>
      <input type="file" id="imageInput" name="image" accept="image/*" style="display:none" onchange="previewImage(this)">
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closePostModal()">Cancel</button>
        <button type="submit" class="btn-submit" id="postBtn">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          Post
        </button>
      </div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.modal-overlay').forEach(overlay => {
  overlay.addEventListener('click', e => { if (e.target === overlay) overlay.classList.remove('show'); });
});

// ── Member search ──
function filterMembers(q) {
  q = q.toLowerCase();
  document.querySelectorAll('.member-row').forEach(row => {
    const match = (row.dataset.name || '').includes(q) || (row.dataset.email || '').includes(q);
    row.style.display = match ? '' : 'none';
  });
}

// ── Add Member ──
async function addMember(e) {
  e.preventDefault();
  const form = e.target;
  const btn  = form.querySelector('button[type=submit]');
  btn.disabled = true; btn.textContent = 'Adding…';
  const fd = new FormData(form);
  fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/add_member.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      document.getElementById('addMemberModal').classList.remove('show');
      Swal.fire({ icon:'success', title:'Member added!', text: data.message, confirmButtonColor:'#111827', timer:2000, timerProgressBar:true }).then(() => location.reload());
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
  btn.disabled = false; btn.textContent = 'Add Member';
}

// ── Image preview ──
function previewImage(input) {
  const preview     = document.getElementById('imagePreview');
  const placeholder = document.getElementById('uploadPlaceholder');
  const zone        = document.getElementById('uploadZone');
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => {
      preview.src = e.target.result; preview.style.display = 'block';
      placeholder.style.display = 'none'; zone.style.borderColor = '#6366f1'; zone.style.background = '#f5f3ff';
    };
    reader.readAsDataURL(input.files[0]);
  }
}

function closePostModal() {
  document.getElementById('postModal').classList.remove('show');
  document.getElementById('postForm').reset();
  document.getElementById('imagePreview').style.display = 'none';
  document.getElementById('uploadPlaceholder').style.display = 'block';
  document.getElementById('uploadZone').style.borderColor = '#e5e7eb';
  document.getElementById('uploadZone').style.background  = '#fafafa';
}

// ── Post Announcement ──
async function postAnnouncement(e) {
  e.preventDefault();
  const form = e.target;
  const btn  = document.getElementById('postBtn');
  const content = form.querySelector('[name=content]').value.trim();
  const image   = form.querySelector('[name=image]').files.length > 0;
  if (!content && !image) {
    Swal.fire({ icon: 'warning', title: 'Nothing to post', text: 'Please write something or upload an image.', confirmButtonColor: '#111827' });
    return;
  }
  btn.disabled = true;
  btn.innerHTML = '<span style="opacity:.7">Posting…</span>';
  const fd = new FormData(form);
  fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/post_announcement.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      closePostModal();
      Swal.fire({ icon:'success', title:'Posted!', confirmButtonColor:'#111827', timer:2000, timerProgressBar:true }).then(() => location.reload());
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
  btn.disabled = false;
  btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg> Post';
}

// ── Remove Member ──
async function removeMember(userId, name) {
  const result = await Swal.fire({
    title: 'Remove member?', text: `${name} will be removed from this workspace.`,
    icon: 'warning', showCancelButton: true,
    confirmButtonColor: '#ef4444', cancelButtonColor: '#f3f4f6',
    confirmButtonText: 'Yes, remove', cancelButtonText: 'Cancel'
  });
  if (!result.isConfirmed) return;
  const fd = new FormData();
  fd.append('user_id', userId); fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/remove_member.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      Swal.fire({ icon:'success', title:'Removed', confirmButtonColor:'#111827', timer:1500, timerProgressBar:true }).then(() => location.reload());
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
}

// ── Gallery ──
function previewGalImage(input) {
  const zone = document.getElementById('galUploadZone');
  const preview = document.getElementById('galImagePreview');
  const placeholder = document.getElementById('galUploadPlaceholder');
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => {
      preview.src = e.target.result; preview.style.display = 'block';
      placeholder.style.display = 'none'; zone.style.borderColor = '#6366f1'; zone.style.background = '#f5f3ff';
    };
    reader.readAsDataURL(input.files[0]);
  }
}

async function uploadGalleryPhoto(e) {
  e.preventDefault();
  const form = e.target;
  const btn  = document.getElementById('galUploadBtn');
  if (!form.querySelector('[name=image]').files.length) {
    Swal.fire({ icon:'warning', title:'No photo selected', text:'Please choose an image first.', confirmButtonColor:'#111827' }); return;
  }
  btn.disabled = true; btn.innerHTML = '<span style="opacity:.7">Uploading…</span>';
  const fd = new FormData(form);
  fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/upload_gallery.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      Swal.fire({ icon:'success', title:'Uploaded!', confirmButtonColor:'#111827', timer:1800, timerProgressBar:true }).then(() => location.reload());
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
  btn.disabled = false;
  btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg> Upload Photo';
}

async function deleteGalleryPhoto(photoId, el) {
  const result = await Swal.fire({ title:'Delete photo?', text:'This cannot be undone.', icon:'warning', showCancelButton:true, confirmButtonColor:'#ef4444', confirmButtonText:'Delete' });
  if (!result.isConfirmed) return;
  const fd = new FormData();
  fd.append('photo_id', photoId); fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/delete_gallery_photo.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      el.remove();
      Swal.fire({ icon:'success', title:'Deleted', confirmButtonColor:'#111827', timer:1200, timerProgressBar:true });
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
}

// ── Delete Announcement ──
async function deleteAnnouncement(id) {
  const result = await Swal.fire({ title:'Delete announcement?', text:'This cannot be undone.', icon:'warning', showCancelButton:true, confirmButtonColor:'#ef4444', confirmButtonText:'Delete' });
  if (!result.isConfirmed) return;
  const fd = new FormData();
  fd.append('announcement_id', id); fd.append('workspace_id', <?= $workspace_id ?>);
  try {
    const res  = await fetch('../API/organizer/delete_announcement.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      document.getElementById('ann-' + id)?.remove();
      Swal.fire({ icon:'success', title:'Deleted', confirmButtonColor:'#111827', timer:1200, timerProgressBar:true });
    } else {
      Swal.fire({ icon:'error', title:'Failed', text: data.message, confirmButtonColor:'#111827' });
    }
  } catch(err) {
    Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.', confirmButtonColor:'#111827' });
  }
}

// ── View image ──
function viewImage(url, title) {
  Swal.fire({ imageUrl:url, imageAlt:title, title:title||'', showCloseButton:true, showConfirmButton:false, width:'80%', padding:'1rem' });
}

// ── Read-only Comments Panel ──
async function viewComments(annId, title) {
  document.getElementById('cpContextTitle').textContent = title;
  document.getElementById('cpBody').innerHTML = '<div style="text-align:center;padding:2rem;color:#9ca3af;font-size:0.82rem">Loading…</div>';
  document.getElementById('commentsOverlay').classList.add('open');
  document.getElementById('commentsPanel').classList.add('open');
  document.body.style.overflow = 'hidden';

  try {
    const res  = await fetch(`../API/member/get_comments.php?target_type=announcement&target_id=${annId}`);
    const data = await res.json();
    renderComments(data.comments || []);
  } catch(e) {
    document.getElementById('cpBody').innerHTML = '<div style="text-align:center;padding:2rem;color:#f87171;font-size:0.82rem">Could not load comments</div>';
  }
}

function renderComments(comments) {
  const body = document.getElementById('cpBody');
  if (!comments.length) {
    body.innerHTML = `<div class="cp-empty">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <p>No comments yet</p>
    </div>`;
    return;
  }
  body.innerHTML = comments.map(c => {
    const time = new Date(c.created_at).toLocaleString('en-US',{month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});
    return `<div class="cm-bubble">
      <div class="cm-avatar">${(c.avatar_letter||'?').toUpperCase()}</div>
      <div class="cm-body-wrap">
        <div class="cm-meta">
          <span class="cm-name">${escHtml(c.user_name)}</span>
          <span class="cm-time">${time}</span>
        </div>
        <div class="cm-text">${escHtml(c.content).replace(/\n/g,'<br>')}</div>
      </div>
    </div>`;
  }).join('');
  body.scrollTop = body.scrollHeight;
}

function closeComments() {
  document.getElementById('commentsOverlay').classList.remove('open');
  document.getElementById('commentsPanel').classList.remove('open');
  document.body.style.overflow = '';
}

function escHtml(str) {
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
</script>
</body>
</html>