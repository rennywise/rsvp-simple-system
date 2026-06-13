<?php
include_once '../config/session.php';
include_once '../config/db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// ── User's workspace ──────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT wm.workspace_id, w.name AS workspace_name
    FROM workspace_members wm
    JOIN workspaces w ON w.workspace_id = wm.workspace_id
    WHERE wm.user_id = ? AND wm.role = 'member'
    LIMIT 1
");
$stmt->execute([$userId]);
$workspaceRow   = $stmt->fetch(PDO::FETCH_ASSOC);
$workspace_id   = $workspaceRow ? (int) $workspaceRow['workspace_id'] : null;
$workspace_name = $workspaceRow ? $workspaceRow['workspace_name'] : 'Event';

// ── Announcements ─────────────────────────────────────────────
$announcements = [];
if ($workspace_id) {
    $stmt = $pdo->prepare("
        SELECT a.*, u.name AS posted_by_name
        FROM announcements a
        JOIN users u ON u.user_id = a.posted_by
        WHERE a.workspace_id = ?
        ORDER BY a.created_at DESC
    ");
    $stmt->execute([$workspace_id]);
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ── Gallery photos ────────────────────────────────────────────
$galleryPhotos = [];
$galleryByDate = [];
if ($workspace_id) {
    $stmt = $pdo->prepare("
        SELECT gp.*, u.name AS uploaded_by_name
        FROM gallery_photos gp
        JOIN users u ON u.user_id = gp.uploaded_by
        WHERE gp.workspace_id = ?
        ORDER BY gp.uploaded_at DESC
    ");
    $stmt->execute([$workspace_id]);
    $galleryPhotos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($galleryPhotos as $photo) {
        $dateKey = date('Y-m-d', strtotime($photo['uploaded_at']));
        $galleryByDate[$dateKey][] = $photo;
    }
}

// ── Events & RSVPs ────────────────────────────────────────────
$events = $pdo->query("SELECT * FROM events ORDER BY date ASC")->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT event_id, response FROM rsvp WHERE user_id = ?");
$stmt->execute([$userId]);
$userRsvps = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$counts = $pdo->query("
    SELECT event_id, COUNT(*) AS cnt FROM rsvp
    WHERE response = 'Attending' GROUP BY event_id
")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Reactions for current user ────────────────────────────────
$userReactions = [];
$reactionCounts = [];

// announcements reactions
if (!empty($announcements)) {
    $annIds = array_column($announcements, 'announcement_id');
    if ($annIds) {
        $placeholders = implode(',', array_fill(0, count($annIds), '?'));
        // counts
        $stmt = $pdo->prepare("SELECT target_id, emoji, COUNT(*) as cnt FROM reactions WHERE target_type='announcement' AND target_id IN ($placeholders) GROUP BY target_id, emoji");
        $stmt->execute($annIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reactionCounts['announcement'][$row['target_id']][$row['emoji']] = (int)$row['cnt'];
        }
        // user's own
        $stmt = $pdo->prepare("SELECT target_id, emoji FROM reactions WHERE user_id=? AND target_type='announcement' AND target_id IN ($placeholders)");
        $stmt->execute(array_merge([$userId], $annIds));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $userReactions['announcement'][$row['target_id']] = $row['emoji'];
        }
    }
}

// gallery reactions
if (!empty($galleryPhotos)) {
    $photoIds = array_column($galleryPhotos, 'photo_id');
    if ($photoIds) {
        $placeholders = implode(',', array_fill(0, count($photoIds), '?'));
        $stmt = $pdo->prepare("SELECT target_id, emoji, COUNT(*) as cnt FROM reactions WHERE target_type='gallery_photo' AND target_id IN ($placeholders) GROUP BY target_id, emoji");
        $stmt->execute($photoIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reactionCounts['gallery_photo'][$row['target_id']][$row['emoji']] = (int)$row['cnt'];
        }
        $stmt = $pdo->prepare("SELECT target_id, emoji FROM reactions WHERE user_id=? AND target_type='gallery_photo' AND target_id IN ($placeholders)");
        $stmt->execute(array_merge([$userId], $photoIds));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $userReactions['gallery_photo'][$row['target_id']] = $row['emoji'];
        }
    }
}

// ── Comment counts ────────────────────────────────────────────
$commentCounts = [];
if (!empty($announcements)) {
    $annIds = array_column($announcements, 'announcement_id');
    if ($annIds) {
        $placeholders = implode(',', array_fill(0, count($annIds), '?'));
        $stmt = $pdo->prepare("SELECT target_id, COUNT(*) as cnt FROM comments WHERE target_type='announcement' AND target_id IN ($placeholders) GROUP BY target_id");
        $stmt->execute($annIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $commentCounts['announcement'][$row['target_id']] = (int)$row['cnt'];
        }
    }
}
if (!empty($galleryPhotos)) {
    $photoIds = array_column($galleryPhotos, 'photo_id');
    if ($photoIds) {
        $placeholders = implode(',', array_fill(0, count($photoIds), '?'));
        $stmt = $pdo->prepare("SELECT target_id, COUNT(*) as cnt FROM comments WHERE target_type='gallery_photo' AND target_id IN ($placeholders) GROUP BY target_id");
        $stmt->execute($photoIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $commentCounts['gallery_photo'][$row['target_id']] = (int)$row['cnt'];
        }
    }
}

$myConfirmed = count(array_filter($userRsvps, fn($r) => $r === 'Attending'));
$totalEvents = count($events);
$totalAnn    = count($announcements);
$totalPhotos = count($galleryPhotos);

$stmt = $pdo->prepare("SELECT is_active FROM users WHERE user_id = ?");
$stmt->execute([$userId]);
$isPresent = (bool) $stmt->fetchColumn();

$tab = isset($_GET['tab']) && in_array($_GET['tab'], ['home','announcements','gallery'])
     ? $_GET['tab'] : 'home';

// Build flat gallery array for JS lightbox navigation
$galleryFlat = array_values($galleryPhotos);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title><?= htmlspecialchars($workspace_name) ?> — Member Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
 <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { background: #f0f2f5; font-family: 'Inter', sans-serif; margin: 0; }

   /* ── Sidebar ── */
    .sidebar {
      width: 240px; background: #0c1220; position: fixed;
      inset: 0 auto 0 0; display: flex; flex-direction: column; z-index: 100;
      border-right: 1px solid rgba(255,255,255,0.04);
      transition: width 0.25s ease;
      user-select: none; -webkit-user-select: none;
    }
    .sidebar-brand { padding: 1.5rem 1.25rem 1.25rem; border-bottom: 1px solid rgba(255,255,255,0.05); }
    .brand-ws {
      display: inline-flex; align-items: center; gap: 0.5rem;
      background: rgba(99,102,241,0.12); border: 1px solid rgba(99,102,241,0.18);
      border-radius: 8px; padding: 0.25rem 0.6rem; margin-bottom: 0.85rem;
    }
    .brand-ws-dot { width: 6px; height: 6px; border-radius: 50%; background: #818cf8; animation: pulse 2s infinite; }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.35} }
    .brand-ws span { color: #818cf8; font-size: 0.67rem; font-weight: 700; letter-spacing: 0.8px; text-transform: uppercase; }
    .brand-name { color: #fff; font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 800; font-size: 0.9rem; line-height: 1.3; user-select: none; -webkit-user-select: none; }
    .brand-role { color: rgba(255,255,255,0.25); font-size: 0.68rem; margin-top: 0.1rem; user-select: none; -webkit-user-select: none; }

    .sidebar-nav { flex: 1; padding: 0.75rem; overflow-y: auto; }
    .nav-label { color: rgba(255,255,255,0.18); font-size: 0.6rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1.4px; padding: 0.75rem 0.75rem 0.35rem; }
    .nav-item {
      display: flex; align-items: center; gap: 0.75rem;
      padding: 0.65rem 0.85rem; border-radius: 10px; margin-bottom: 2px;
      color: rgba(255,255,255,0.4); font-size: 0.84rem; font-weight: 500;
      text-decoration: none; transition: all 0.15s; cursor: pointer; position: relative;
    }
    .nav-item:hover { color: #fff; background: rgba(255,255,255,0.05); }
    .nav-item.active { color: #fff; background: rgba(99,102,241,0.16); }
    .nav-item.active .nav-icon { color: #818cf8; }
    .nav-icon { width: 17px; height: 17px; flex-shrink: 0; }
    .nav-badge {
      margin-left: auto; background: rgba(99,102,241,0.22); color: #818cf8;
      font-size: 0.62rem; font-weight: 700; padding: 0.12rem 0.42rem; border-radius: 20px;
    }
    .sidebar-footer { padding: 0.75rem; border-top: 1px solid rgba(255,255,255,0.05); }
    .user-card { background: rgba(255,255,255,0.04); border-radius: 10px; padding: 0.75rem; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.65rem; }
    .user-avatar {
      width: 36px; height: 36px; border-radius: 10px;
      background: linear-gradient(135deg, #6366f1, #8b5cf6);
      display: flex; align-items: center; justify-content: center;
      color: #fff; font-weight: 700; font-size: 0.875rem; flex-shrink: 0;
      font-family: 'Syne', sans-serif;
    }
    .user-name { color: #fff; font-size: 0.8rem; font-weight: 600; }
    .user-role { color: rgba(255,255,255,0.28); font-size: 0.67rem; }
    .btn-logout {
      display: flex; align-items: center; gap: 0.6rem; width: 100%;
      padding: 0.55rem 0.85rem; border-radius: 10px; border: none; background: none;
      color: rgba(255,255,255,0.3); font-size: 0.82rem; cursor: pointer;
      font-family: 'DM Sans', sans-serif; transition: all 0.15s; text-align: left;
    }
    .btn-logout:hover { color: #f87171; background: rgba(248,113,113,0.07); }

    /* ── Main ── */
    .main { margin-left: 240px; min-height: 100vh; transition: margin-left 0.25s ease; }
    .topbar {
      position: sticky; top: 0; z-index: 50;
      background: rgba(240,242,245,0.92); backdrop-filter: blur(14px);
      border-bottom: 1px solid rgba(0,0,0,0.06);
      padding: 1rem 2rem; display: flex; align-items: center; justify-content: space-between;
    }
    .topbar h5 { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.95rem; font-weight: 700; color: #0f172a; }
    .topbar p  { margin: 0; font-size: 0.72rem; color: #94a3b8; }
    .topbar-right { display: flex; align-items: center; gap: 0.75rem; }
    .live-badge {
      display: inline-flex; align-items: center; gap: 0.4rem;
      background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.18);
      color: #059669; font-size: 0.69rem; font-weight: 700;
      padding: 0.22rem 0.65rem; border-radius: 20px;
    }
    .live-dot { width: 5px; height: 5px; border-radius: 50%; background: #10b981; animation: pulse 2s infinite; }

    .content { padding: 2rem; }
    .tab-pane { animation: fadeUp 0.22s ease; }
    @keyframes fadeUp { from { opacity:0; transform:translateY(7px); } to { opacity:1; transform:none; } }

    /* ── Stat Cards ── */
    .stat-card {
      background: #fff; border-radius: 16px; padding: 1.25rem;
      border: 1px solid rgba(0,0,0,0.04);
      box-shadow: 0 1px 6px rgba(0,0,0,0.04);
      transition: box-shadow 0.2s, transform 0.2s;
    }
    .stat-card:hover { box-shadow: 0 6px 22px rgba(0,0,0,0.08); transform: translateY(-2px); }
    .stat-icon { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-bottom: 0.9rem; }
    .stat-val { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 1.75rem; font-weight: 800; color: #0f172a; line-height: 1; }
    .stat-lbl { font-size: 0.68rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.6px; margin-top: 0.25rem; font-weight: 600; }

    /* ── Content Card ── */
    .c-card {
      background: #fff; border-radius: 16px;
      border: 1px solid rgba(0,0,0,0.04);
      box-shadow: 0 1px 6px rgba(0,0,0,0.04);
      overflow: hidden; margin-bottom: 1.5rem;
    }
    .c-card-header {
      padding: 1rem 1.25rem; border-bottom: 1px solid rgba(0,0,0,0.04);
      display: flex; align-items: center; justify-content: space-between;
    }
    .c-card-header h6 { margin: 0; font-family:'Plus Jakarta Sans',sans-serif; font-size: 0.85rem; font-weight: 700; color: #0f172a; }
    .c-card-header p  { margin: 0; font-size: 0.71rem; color: #94a3b8; }
    .view-all { font-size: 0.78rem; color: #6366f1; text-decoration: none; font-weight: 600; }
    .view-all:hover { color: #4f46e5; }
    /* ── Announcement Cards ── */
    .ann-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
    .ann-card {
      background: #fff; border-radius: 18px;
      border: 1px solid rgba(0,0,0,0.05);
      box-shadow: 0 1px 6px rgba(0,0,0,0.04);
      overflow: hidden; transition: box-shadow 0.22s, transform 0.22s;
      display: flex; flex-direction: column;
    }
    .ann-card:hover { box-shadow: 0 8px 28px rgba(0,0,0,0.09); transform: translateY(-2px); }
    .ann-card-img-wrap { overflow: hidden; position: relative; }
    .ann-card-img { width: 100%; max-height: 210px; object-fit: cover; cursor: pointer; transition: transform 0.35s; display: block; }
    .ann-card:hover .ann-card-img { transform: scale(1.03); }
    .ann-card-top { padding: 1.2rem 1.2rem 0.9rem; flex: 1; }
    .ann-card-title { font-family:'Plus Jakarta Sans',sans-serif; font-size: 0.88rem; font-weight: 700; color: #0f172a; margin: 0 0 0.35rem; display: flex; align-items: center; gap: 0.4rem; }
    .ann-card-meta  { font-size: 0.7rem; color: #94a3b8; display: flex; align-items: center; gap: 0.4rem; margin-bottom: 0.6rem; }
    .ann-card-body  { font-size: 0.83rem; color: #475569; line-height: 1.65; }
    .ann-new-dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; background: #6366f1; flex-shrink: 0; }

    /* ── Reaction Bar ── */
    .reaction-bar {
      padding: 0.75rem 1.2rem; border-top: 1px solid rgba(0,0,0,0.05);
      display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;
    }
    .emoji-btn {
      display: inline-flex; align-items: center; gap: 0.3rem;
      background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 20px;
      padding: 0.28rem 0.65rem; font-size: 0.82rem; cursor: pointer;
      font-family: 'DM Sans', sans-serif; font-weight: 600; color: #475569;
      transition: all 0.17s; user-select: none;
    }
    .emoji-btn:hover { border-color: #c7d2fe; background: #eef2ff; color: #4f46e5; transform: scale(1.08); }
    .emoji-btn.reacted { border-color: #6366f1; background: #eef2ff; color: #4f46e5; }
    .emoji-btn .e-count { font-size: 0.75rem; font-weight: 700; min-width: 10px; }
    .emoji-pop {
      animation: emojiPop 0.35s cubic-bezier(0.34,1.56,0.64,1);
    }
    @keyframes emojiPop { 0%{transform:scale(1)} 50%{transform:scale(1.3)} 100%{transform:scale(1)} }

    .comment-trigger-btn {
      display: inline-flex; align-items: center; gap: 0.4rem;
      margin-left: auto; background: none; border: none;
      color: #94a3b8; font-size: 0.78rem; font-weight: 600;
      cursor: pointer; font-family: 'DM Sans', sans-serif;
      padding: 0.3rem 0.5rem; border-radius: 8px; transition: all 0.15s;
    }
    .comment-trigger-btn:hover { color: #6366f1; background: #eef2ff; }
    .comment-trigger-btn .c-count { background: #e0e7ff; color: #6366f1; font-size: 0.65rem; padding: 0.1rem 0.38rem; border-radius: 12px; font-weight: 700; }

    /* ── Gallery ── */
    .gallery-date-group { margin-bottom: 2rem; }
    .date-header { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.9rem; }
    .date-label { font-family:'Plus Jakarta Sans',sans-serif; font-size: 0.68rem; font-weight: 700; color: #334155; text-transform: uppercase; letter-spacing: 0.8px; white-space: nowrap; }
    .date-line { flex: 1; height: 1px; background: rgba(0,0,0,0.07); }
    .date-count { font-size: 0.68rem; color: #94a3b8; white-space: nowrap; }
    .gallery-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 0.75rem; }
    .gallery-item {
      border-radius: 14px; overflow: hidden; position: relative;
      aspect-ratio: 4/3; cursor: pointer; background: #e2e8f0;
      box-shadow: 0 2px 10px rgba(0,0,0,0.07); transition: transform 0.22s, box-shadow 0.22s;
    }
    .gallery-item:hover { transform: translateY(-3px); box-shadow: 0 8px 26px rgba(0,0,0,0.12); }
    .gallery-item img { width:100%; height:100%; object-fit:cover; transition: transform 0.35s; display: block; }
    .gallery-item:hover img { transform: scale(1.06); }
    .gallery-overlay {
      position: absolute; inset: 0;
      background: linear-gradient(to top, rgba(0,0,0,0.7) 0%, transparent 55%);
      opacity: 0; transition: opacity 0.25s;
      display: flex; flex-direction: column; justify-content: flex-end; padding: 0.8rem;
      user-select: none; -webkit-user-select: none;
    }
    .gallery-item:hover .gallery-overlay { opacity: 1; }
    .gallery-cap { color: #fff; font-size: 0.75rem; font-weight: 600; user-select: none; -webkit-user-select: none; }
    .gallery-by  { color: rgba(255,255,255,0.6); font-size: 0.66rem; margin-top: 0.1rem; user-select: none; -webkit-user-select: none; }

    /* gallery reaction strip */
    .gallery-reactions {
      position: absolute; top: 0.5rem; right: 0.5rem;
      display: flex; flex-direction: column; gap: 0.3rem;
      opacity: 0; transition: opacity 0.2s; z-index: 2;
    }
    .gallery-item:hover .gallery-reactions { opacity: 1; }
    .g-react-btn {
      width: 30px; height: 30px; border-radius: 50%; border: none;
      background: rgba(0,0,0,0.55); backdrop-filter: blur(6px);
      color: #fff; font-size: 0.85rem; cursor: pointer;
      display: flex; align-items: center; justify-content: center;
      transition: transform 0.15s, background 0.15s;
    }
    .g-react-btn:hover { transform: scale(1.18); background: rgba(99,102,241,0.7); }
    .g-react-btn.reacted { background: rgba(99,102,241,0.8); }

    /* gallery comment trigger */
    .gallery-comment-btn {
      position: absolute; bottom: 0.5rem; right: 0.5rem; z-index: 2;
      background: rgba(0,0,0,0.55); backdrop-filter: blur(6px);
      border: none; border-radius: 20px; color: rgba(255,255,255,0.85);
      font-size: 0.7rem; font-weight: 600; padding: 0.25rem 0.55rem;
      display: flex; align-items: center; gap: 0.3rem; cursor: pointer;
      opacity: 0; transition: opacity 0.2s, transform 0.15s;
      font-family: 'DM Sans', sans-serif;
    }
    .gallery-item:hover .gallery-comment-btn { opacity: 1; }
    .gallery-comment-btn:hover { transform: scale(1.05); background: rgba(99,102,241,0.7); }

    /* ── Comments Panel (slide-in drawer) ── */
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
      border-radius: 0;
    }
    .comments-panel.open { right: 0; }
    .cp-header {
      padding: 1.25rem 1.5rem; border-bottom: 1px solid rgba(0,0,0,0.06);
      display: flex; align-items: center; justify-content: space-between;
      flex-shrink: 0;
    }
    .cp-title { font-family:'Plus Jakarta Sans',sans-serif; font-size: 0.92rem; font-weight: 700; color: #0f172a; }
    .cp-subtitle { font-size: 0.72rem; color: #94a3b8; margin-top: 0.1rem; }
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
    .cp-context-title { font-size: 0.82rem; font-weight: 600; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cp-body { flex: 1; overflow-y: auto; padding: 1rem 1.5rem; display: flex; flex-direction: column; gap: 0.85rem; }
    .cp-empty { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.5rem; color: #94a3b8; }
    .cp-empty svg { opacity: 0.35; }
    .cp-empty p { font-size: 0.82rem; margin: 0; }

    /* comment bubble */
    .cm-bubble { display: flex; gap: 0.65rem; animation: cmIn 0.25s ease; }
    @keyframes cmIn { from{opacity:0;transform:translateY(5px)} to{opacity:1;transform:none} }
    .cm-avatar {
      width: 30px; height: 30px; border-radius: 8px; flex-shrink: 0;
      background: linear-gradient(135deg, #6366f1, #8b5cf6);
      display: flex; align-items: center; justify-content: center;
      color: #fff; font-weight: 700; font-size: 0.75rem;
      font-family: 'Plus Jakarta Sans', sans-serif;
    }
    .cm-body-wrap { flex: 1; min-width: 0; }
    .cm-meta { display: flex; align-items: baseline; gap: 0.5rem; margin-bottom: 0.2rem; }
    .cm-name { font-size: 0.78rem; font-weight: 700; color: #0f172a; }
    .cm-time { font-size: 0.67rem; color: #94a3b8; }
    .cm-text { font-size: 0.83rem; color: #334155; line-height: 1.55; background: #f8fafc; border-radius: 0 10px 10px 10px; padding: 0.55rem 0.75rem; }
    .cm-mine .cm-text { background: #eef2ff; }
    .cm-delete-btn {
      display: none; background: none; border: none; cursor: pointer;
      color: #cbd5e1; padding: 0.15rem 0.25rem; border-radius: 5px;
      font-size: 0.72rem; line-height: 1; margin-left: auto; flex-shrink: 0;
      transition: color 0.15s, background 0.15s; align-self: flex-start; margin-top: 0.1rem;
    }
    .cm-delete-btn:hover { color: #ef4444; background: #fee2e2; }
    .cm-bubble:hover .cm-delete-btn { display: flex; align-items: center; gap: 0.2rem; }

    .cp-footer { padding: 1rem 1.5rem; border-top: 1px solid rgba(0,0,0,0.06); flex-shrink: 0; }
    .cp-input-row { display: flex; gap: 0.6rem; align-items: flex-end; }
    .cp-input {
      flex: 1; border: 1.5px solid #e2e8f0; border-radius: 12px;
      padding: 0.6rem 0.9rem; font-size: 0.83rem; font-family: 'DM Sans', sans-serif;
      resize: none; outline: none; color: #0f172a; min-height: 44px; max-height: 120px;
      transition: border-color 0.15s;
    }
    .cp-input:focus { border-color: #6366f1; }
    .cp-send {
      width: 40px; height: 40px; border-radius: 10px; border: none;
      background: #6366f1; color: #fff; cursor: pointer; flex-shrink: 0;
      display: flex; align-items: center; justify-content: center; transition: all 0.15s;
    }
    .cp-send:hover { background: #4f46e5; transform: scale(1.05); }
    .cp-send:disabled { background: #c7d2fe; cursor: not-allowed; transform: none; }

    /* ── Lightbox (enhanced with nav) ── */
    .lightbox {
      display: none; position: fixed; inset: 0; z-index: 999;
      background: rgba(0,0,0,0.93); align-items: center; justify-content: center;
      padding: 2rem; cursor: zoom-out;
    }
    .lightbox.show { display: flex; animation: lbIn 0.22s ease; }
    @keyframes lbIn { from { opacity:0; } to { opacity:1; } }
    .lb-img-wrap { position: relative; display: flex; align-items: center; justify-content: center; max-width: 80vw; max-height: 85vh; }
    .lightbox img {
      max-width: 100%; max-height: 85vh; border-radius: 12px; object-fit: contain;
      cursor: default; transition: opacity 0.18s;
    }
    .lb-arrow {
      position: fixed; top: 50%; transform: translateY(-50%);
      width: 44px; height: 44px; border-radius: 12px; border: none;
      background: rgba(255,255,255,0.1); backdrop-filter: blur(8px);
      color: #fff; cursor: pointer; display: flex; align-items: center; justify-content: center;
      transition: background 0.15s, transform 0.15s; z-index: 1001;
    }
    .lb-arrow:hover { background: rgba(99,102,241,0.5); transform: translateY(-50%) scale(1.06); }
    .lb-arrow.lb-prev { left: 1.25rem; }
    .lb-arrow.lb-next { right: 1.25rem; }
    .lb-arrow:disabled { opacity: 0.2; cursor: not-allowed; }
    .lb-arrow:disabled:hover { background: rgba(255,255,255,0.1); transform: translateY(-50%); }
    .lightbox-close {
      position: fixed; top: 1.25rem; right: 1.25rem;
      background: rgba(255,255,255,0.1); border: none; border-radius: 10px;
      width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;
      color: #fff; cursor: pointer; transition: background 0.15s; z-index: 1001;
    }
    .lightbox-close:hover { background: rgba(255,255,255,0.2); }
    .lb-counter {
      position: fixed; top: 1.4rem; left: 50%; transform: translateX(-50%);
      background: rgba(0,0,0,0.55); color: rgba(255,255,255,0.7);
      font-size: 0.75rem; font-weight: 600; padding: 0.3rem 0.85rem;
      border-radius: 20px; z-index: 1001;
    }
    .lightbox-caption {
      position: fixed; bottom: 1.5rem; left: 50%; transform: translateX(-50%);
      background: rgba(0,0,0,0.6); color: #fff; font-size: 0.84rem; font-weight: 500;
      padding: 0.5rem 1rem; border-radius: 8px; white-space: nowrap; max-width: 60%;
      overflow: hidden; text-overflow: ellipsis; z-index: 1001;
    }

    /* ── Presence ── */
    #presenceCard { transition: all 0.3s; }

    /* ── Feed ── */
    .feed-item { display: flex; gap: 1rem; padding: 1rem 1.25rem; border-bottom: 1px solid rgba(0,0,0,0.04); transition: background 0.15s; }
    .feed-item:last-child { border-bottom: none; }
    .feed-item:hover { background: #fafafa; }
    .feed-icon { width: 38px; height: 38px; border-radius: 11px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 1rem; }
    .feed-text { font-size: 0.85rem; color: #334155; font-weight: 500; line-height: 1.4; }
    .feed-sub  { font-size: 0.71rem; color: #94a3b8; margin-top: 0.15rem; }

    /* ── Toast ── */
    .toast-wrap { position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 9999; display: flex; flex-direction: column; gap: 0.5rem; pointer-events: none; }
    .toast {
      background: #0c1220; color: #fff; padding: 0.75rem 1.1rem;
      border-radius: 12px; font-size: 0.83rem; font-weight: 500;
      display: flex; align-items: center; gap: 0.6rem;
      box-shadow: 0 8px 30px rgba(0,0,0,0.2);
      animation: toastIn 0.3s cubic-bezier(0.16,1,0.3,1); pointer-events: all;
    }
    @keyframes toastIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:none; } }

   ::-webkit-scrollbar { width: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: rgba(0,0,0,0.11); border-radius: 10px; }

    /* ── Long-press Reaction Picker ── */
    .react-picker {
      position: fixed; z-index: 9000;
      background: #fff; border-radius: 50px;
      padding: 0.5rem 0.75rem;
      display: flex; align-items: center; gap: 0.35rem;
      box-shadow: 0 8px 32px rgba(0,0,0,0.18), 0 0 0 1px rgba(0,0,0,0.06);
      opacity: 0; pointer-events: none;
      transform: translateY(8px) scale(0.9);
      transition: opacity 0.2s ease, transform 0.2s cubic-bezier(0.34,1.56,0.64,1);
    }
    .react-picker.visible {
      opacity: 1; pointer-events: all;
      transform: translateY(0) scale(1);
    }
    .react-picker-emoji {
      width: 42px; height: 42px; border-radius: 50%;
      border: none; background: none; cursor: pointer;
      font-size: 1.45rem; display: flex; align-items: center; justify-content: center;
      transition: transform 0.15s cubic-bezier(0.34,1.56,0.64,1), background 0.15s;
      -webkit-tap-highlight-color: transparent;
    }
    .react-picker-emoji:hover,
    .react-picker-emoji:active { transform: scale(1.4); background: #f1f5f9; }

    /* Mobile reaction trigger button (replaces cluttered individual buttons) */
    .mobile-react-trigger {
      display: none;
      align-items: center; gap: 0.4rem;
      background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 20px;
      padding: 0.28rem 0.7rem; font-size: 0.82rem; cursor: pointer;
      font-family: 'DM Sans', sans-serif; font-weight: 600; color: #475569;
      transition: all 0.17s; user-select: none; -webkit-tap-highlight-color: transparent;
      -webkit-user-select: none;
    }
    .mobile-react-trigger.reacted { border-color: #6366f1; background: #eef2ff; color: #4f46e5; }
    .mobile-react-trigger .mrt-emoji { font-size: 0.95rem; }
    .mobile-react-trigger .mrt-count { font-size: 0.75rem; font-weight: 700; }

    @media (max-width: 768px) {
      /* Show mobile trigger, hide desktop emoji buttons in announcement reaction bar */
      .reaction-bar .emoji-btn { display: none; }
      .mobile-react-trigger { display: inline-flex; }
      /* Gallery: hide the old hover-only reaction column entirely on mobile */
      .gallery-reactions { display: none !important; }
      .gallery-comment-btn { opacity: 1 !important; }
    }
    @media (min-width: 769px) {
      .mobile-react-trigger { display: none !important; }
    }

    /* Active reaction badge on gallery image — mobile only */
    .gallery-reaction-badge {
      position: absolute; top: 0.4rem; left: 0.4rem; z-index: 3;
      background: rgba(0,0,0,0.52); backdrop-filter: blur(6px);
      border-radius: 20px; padding: 0.18rem 0.48rem;
      font-size: 0.82rem; pointer-events: none;
      display: none;
    }
    .gallery-reaction-badge span { font-size: 0.65rem; color: rgba(255,255,255,0.85); font-weight: 700; font-family: 'DM Sans', sans-serif; }
    @media (max-width: 768px) {
      .gallery-reaction-badge.has-reaction { display: flex; align-items: center; gap: 0.2rem; }
    }

    /* Long-press visual feedback on gallery image */
    .gallery-item.pressing img { transform: scale(0.97); filter: brightness(0.85); }
    .gallery-item.pressing { box-shadow: 0 0 0 3px #6366f1; }

    /* ═══════════════════════════════════════════
       RESPONSIVE — rsvp.php
    ═══════════════════════════════════════════ */

    /* ── Tablet: sidebar collapses to 64px icon rail ── */
    @media (min-width: 769px) and (max-width: 1100px) {
      .sidebar { width: 64px; overflow: hidden; }
      .main    { margin-left: 64px; }
      .sidebar-brand {
        padding: 1.1rem 0; display: flex;
        justify-content: center; align-items: center;
        border-bottom: 1px solid rgba(255,255,255,0.05);
      }
      .brand-ws, .brand-name, .brand-role { display: none; }
      .sidebar-brand::after {
        content: ''; display: block;
        width: 32px; height: 32px;
        background: linear-gradient(135deg,#6366f1,#8b5cf6);
        border-radius: 10px;
      }
      .nav-label { display: none; }
      .nav-item  { justify-content: center; padding: 0.8rem; gap: 0; }
      .nav-item > span:not(.nav-icon):not(.nav-badge),
      .nav-item > text { display: none; }
      .nav-badge { display: none; }
      .nav-icon  { width: 20px; height: 20px; }
      .sidebar-footer { padding: 0.5rem; }
      .user-card { justify-content: center; padding: 0.75rem 0; background: none; }
      .user-card > div:last-child { display: none; }
      .user-avatar { margin: 0 auto; }
      .btn-logout { justify-content: center; padding: 0.7rem; }
      .btn-logout svg { margin: 0; }
      .btn-logout span { display: none; }
      /* Tooltip on hover */
      .nav-item { position: relative; }
      .nav-item::after {
        content: attr(data-label);
        position: absolute; left: calc(100% + 8px); top: 50%;
        transform: translateY(-50%);
        background: #1e293b; color: #fff;
        font-size: 0.74rem; font-weight: 600;
        padding: 0.3rem 0.65rem; border-radius: 8px;
        white-space: nowrap; opacity: 0; pointer-events: none;
        transition: opacity 0.15s;
        box-shadow: 0 4px 14px rgba(0,0,0,0.25);
        border: 1px solid rgba(255,255,255,0.06);
        z-index: 200;
      }
      .nav-item:hover::after { opacity: 1; }
      .topbar  { padding: 0.9rem 1.5rem; }
      .content { padding: 1.25rem; }
      .ann-grid { grid-template-columns: 1fr; }
      .mobile-tabbar { display: none !important; }
    }

    /* ── Mobile: no sidebar, bottom tab bar ── */
    @media (max-width: 768px) {
      .sidebar { display: none; }
      .main    { margin-left: 0; padding-bottom: calc(64px + env(safe-area-inset-bottom, 0px)); }

      .topbar  { padding: 0.75rem 1rem; }
      .topbar h5 { font-size: 0.95rem; }
      .topbar p  { font-size: 0.67rem; }
      .content { padding: 1rem; }

      /* ── Bottom Tab Bar ── */
      .mobile-tabbar {
        display: flex !important;
        position: fixed; bottom: 0; left: 0; right: 0; z-index: 200;
        background: rgba(12,18,32,0.97);
        border-top: 1px solid rgba(255,255,255,0.07);
        padding-bottom: env(safe-area-inset-bottom, 0px);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
      }
      .mobile-tab {
        flex: 1; display: flex; flex-direction: column; align-items: center;
        justify-content: center; padding: 0.55rem 0.25rem 0.5rem;
        color: rgba(255,255,255,0.32); font-size: 0.58rem; font-weight: 700;
        text-decoration: none; text-transform: uppercase; letter-spacing: 0.4px;
        transition: color 0.15s; gap: 0.22rem; position: relative;
        -webkit-tap-highlight-color: transparent;
        user-select: none; -webkit-user-select: none;
      }
      .mobile-tab.active { color: #818cf8; }
      .mobile-tab svg { width: 20px; height: 20px; flex-shrink: 0; }
      .mobile-tab-badge {
        position: absolute; top: 5px; right: calc(50% - 18px);
        background: #6366f1; color: #fff; font-size: 0.52rem; font-weight: 800;
        min-width: 15px; height: 15px; border-radius: 20px; padding: 0 3px;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid #0c1220;
      }
      .mobile-tab.active::before {
        content: ''; position: absolute; top: 0; left: 50%;
        transform: translateX(-50%);
        width: 28px; height: 2px;
        background: #818cf8; border-radius: 0 0 3px 3px;
      }

      /* ── Presence Card: scaled-down inline ── */
      #presenceCard {
        padding: 1rem 1.1rem !important;
        border-radius: 16px !important;
        gap: 0.65rem !important;
        flex-wrap: nowrap !important;
      }
      #presenceCard > div:first-child { gap: 0.65rem !important; flex-shrink: 1; min-width: 0; }
      #presenceIconWrap {
        width: 40px !important; height: 40px !important;
        border-radius: 12px !important; flex-shrink: 0 !important;
      }
      #presenceIconWrap svg { width: 18px !important; height: 18px !important; }
      #presenceTitle { font-size: 0.82rem !important; margin-bottom: 0.08rem !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      #presenceSub   { font-size: 0.68rem !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      #presenceBtn   {
        padding: 0.48rem 0.85rem !important;
        font-size: 0.74rem !important;
        border-radius: 10px !important;
        white-space: nowrap; flex-shrink: 0 !important;
        min-width: fit-content;
      }

      /* ── Stats: keep 2-col, tighter ── */
      .stat-card { padding: 1rem; }
      .stat-val  { font-size: 1.55rem; }
      .stat-icon { width: 36px; height: 36px; border-radius: 10px; margin-bottom: 0.65rem; }

      /* ── Home grid: single column ── */
      div[style*="grid-template-columns:1fr 1fr"],
      div[style*="grid-template-columns: 1fr 1fr"] {
        grid-template-columns: 1fr !important;
      }

      /* ── Announcements: single column ── */
      .ann-grid { grid-template-columns: 1fr !important; }
      .ann-card-img { max-height: 180px; }
      .reaction-bar { padding: 0.6rem 1rem; gap: 0.4rem; flex-wrap: wrap; }
      .emoji-btn { padding: 0.22rem 0.5rem; font-size: 0.78rem; }
      .comment-trigger-btn { font-size: 0.72rem; }

      /* ── Gallery: 3-col thumbnails, controls always visible ── */
      .gallery-grid { gap: 0.4rem; }
      .gallery-reactions { opacity: 1 !important; flex-direction: row; top: 0.35rem; right: 0.35rem; gap: 0.2rem; }
      .g-react-btn { width: 22px; height: 22px; font-size: 0.65rem; }
      .gallery-comment-btn { opacity: 1 !important; font-size: 0.6rem; padding: 0.15rem 0.38rem; bottom: 0.35rem; right: 0.35rem; }
      .gallery-overlay { opacity: 1 !important; }
      .gallery-item:hover img { transform: none; }

      /* ── Feed ── */
      .feed-item { padding: 0.85rem 1rem; gap: 0.7rem; }
      .feed-icon { width: 32px; height: 32px; border-radius: 9px; font-size: 0.85rem; }
      .feed-text { font-size: 0.82rem; }

      /* ── Comments bottom sheet ── */
      .comments-panel {
        top: auto !important; right: 0 !important; left: 0 !important;
        bottom: -100% !important; width: 100% !important;
        max-height: 88dvh; border-radius: 20px 20px 0 0;
        transition: bottom 0.38s cubic-bezier(0.16,1,0.3,1) !important;
        box-shadow: 0 -8px 40px rgba(0,0,0,0.18) !important;
      }
      .comments-panel.open { bottom: 0 !important; }
      .cp-header { position: relative; padding-top: 1.5rem; }
      .cp-header::before {
        content: ''; position: absolute; top: 10px; left: 50%;
        transform: translateX(-50%);
        width: 36px; height: 4px; border-radius: 2px;
        background: rgba(0,0,0,0.12);
      }
      .cp-footer { padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px)); }

      /* ── Lightbox: edge-to-edge ── */
      .lightbox { padding: 0; }
      .lb-img-wrap { max-width: 100vw; max-height: 100dvh; }
      .lightbox img { max-height: 100dvh; border-radius: 0; }
      .lb-arrow { width: 36px; height: 36px; border-radius: 8px; }
      .lb-arrow.lb-prev { left: 0.5rem; }
      .lb-arrow.lb-next { right: 0.5rem; }
      .lightbox-caption { max-width: 85%; font-size: 0.75rem; bottom: calc(1rem + env(safe-area-inset-bottom,0px)); }

      /* ── Toast above tab bar ── */
      .toast-wrap { bottom: calc(72px + 0.75rem + env(safe-area-inset-bottom,0px)); right: 1rem; }

      /* Very small screens */
      @media (max-width: 360px) {
        .content { padding: 0.75rem; }
        .stat-val { font-size: 1.35rem; }
        .gallery-grid { gap: 0.25rem; }
        .topbar p { display: none; }
      }
    }

    /* ── Desktop: hide mobile tab bar ── */
    @media (min-width: 769px) {
      .mobile-tabbar { display: none !important; }
    }
  </style>
</head>
<body>

<!-- ── SIDEBAR ──────────────────────────────────────────── -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-ws">
      <div class="brand-ws-dot"></div>
      <span>Member</span>
    </div>
    <div class="brand-name"><?= htmlspecialchars($workspace_name) ?></div>
    <div class="brand-role">Event Workspace</div>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Menu</div>
    <a href="?tab=home" class="nav-item <?= $tab==='home'?'active':'' ?>" data-label="Home">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
      Home
    </a>
    <a href="?tab=announcements" class="nav-item <?= $tab==='announcements'?'active':'' ?>" data-label="Announcements">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3z"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Announcements
      <span class="nav-badge"><?= $totalAnn ?></span>
    </a>
    <a href="?tab=gallery" class="nav-item <?= $tab==='gallery'?'active':'' ?>" data-label="Gallery">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
      Gallery
      <span class="nav-badge"><?= $totalPhotos ?></span>
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="user-card">
      <div class="user-avatar"><?= strtoupper(substr($_SESSION['name'] ?? 'M', 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= htmlspecialchars($_SESSION['name'] ?? 'Member') ?></div>
        <div class="user-role">Member</div>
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

<!-- ── MAIN ───────────────────────────────────────────── -->
<main class="main">
  <div class="topbar">
    <div>
      <?php $pageLabels = ['home'=>'Home','announcements'=>'Announcements','gallery'=>'Gallery']; ?>
      <h5><?= $pageLabels[$tab] ?></h5>
      <p><?= htmlspecialchars($workspace_name) ?> &mdash; <?= date('F j, Y') ?></p>
    </div>
    <div class="topbar-right">
      <div class="live-badge"><div class="live-dot"></div> Active</div>
    </div>
  </div>

  <div class="content">

  <!-- ═══════════════════ HOME TAB ═══════════════════ -->
  <?php if ($tab === 'home'): ?>
    <div class="tab-pane">
      <!-- Presence Card -->
      <div id="presenceCard" style="
        background: <?= $isPresent ? 'linear-gradient(135deg,#dcfce7,#f0fdf4)' : 'linear-gradient(135deg,#f1f5f9,#f8fafc)' ?>;
        border: 2px solid <?= $isPresent ? '#86efac' : '#e2e8f0' ?>;
        border-radius: 20px; padding: 1.5rem 2rem;
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem;
        box-shadow: <?= $isPresent ? '0 4px 20px rgba(34,197,94,0.15)' : '0 1px 8px rgba(0,0,0,0.04)' ?>;
      ">
        <div style="display:flex;align-items:center;gap:1rem">
          <div id="presenceIconWrap" style="width:52px;height:52px;border-radius:16px;background:<?= $isPresent?'#22c55e':'#e2e8f0' ?>;display:flex;align-items:center;justify-content:center;transition:background 0.3s;flex-shrink:0;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <?= $isPresent ? '<polyline points="20 6 9 17 4 12"/>' : '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>' ?>
            </svg>
          </div>
          <div>
            <div id="presenceTitle" style="font-family:'Syne',sans-serif;font-size:1rem;font-weight:800;color:#0f172a;margin-bottom:0.2rem">
              <?= $isPresent ? 'You are Present' : 'Mark Yourself Present' ?>
            </div>
            <div id="presenceSub" style="font-size:0.8rem;color:#64748b">
              <?= $isPresent ? "Your organizer can see you're here" : "Let your organizer know you've arrived" ?>
            </div>
          </div>
        </div>
        <button id="presenceBtn" onclick="togglePresence()" style="
          background:<?= $isPresent?'#22c55e':'#0f172a' ?>;color:#fff;border:none;border-radius:12px;
          padding:0.65rem 1.4rem;font-size:0.875rem;font-weight:700;font-family:'DM Sans',sans-serif;
          cursor:pointer;display:inline-flex;align-items:center;gap:0.5rem;transition:all 0.25s;
          box-shadow:<?= $isPresent?'0 4px 14px rgba(34,197,94,0.35)':'0 4px 14px rgba(0,0,0,0.15)' ?>;
        ">
          <span id="presenceBtnText"><?= $isPresent ? 'Present ✓' : 'Check In' ?></span>
        </button>
      </div>

      <!-- Event Card -->
      <?php $myEvent = $events[0] ?? null; ?>
      <?php if ($myEvent): ?>
      <div class="c-card" style="margin-bottom:1.5rem">
        <div class="c-card-header">
          <div><h6>Your Event</h6><p>You have been invited to this event</p></div>
          <a href="?tab=events" class="view-all">View details</a>
        </div>
        <div style="padding:1.25rem 1.5rem;display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap">
          <div style="flex:1;min-width:0">
            <div style="font-family:'Syne',sans-serif;font-size:1rem;font-weight:800;color:#0f172a;margin-bottom:0.4rem"><?= htmlspecialchars($myEvent['title']) ?></div>
            <?php if (!empty($myEvent['description'])): ?>
            <div style="font-size:0.82rem;color:#64748b;margin-bottom:0.75rem;line-height:1.5"><?= htmlspecialchars($myEvent['description']) ?></div>
            <?php endif; ?>
            <div style="display:flex;flex-wrap:wrap;gap:1rem">
              <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.78rem;color:#64748b">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <?= date('l, F j, Y', strtotime($myEvent['date'])) ?>
              </div>
              <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.78rem;color:#64748b">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= date('g:i A', strtotime($myEvent['time'])) ?>
              </div>
              <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.78rem;color:#64748b">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?= htmlspecialchars($myEvent['location']) ?>
              </div>
            </div>
          </div>
          <?php
            $evStatus = $myEvent['status'] ?? 'upcoming';
            $evStatusCls = match($evStatus) { 'active'=>'b-active','completed'=>'b-done',default=>'b-upcoming' };
          ?>
          <span class="badge-sm <?= $evStatusCls ?>" style="font-size:0.78rem;padding:0.35rem 0.85rem"><?= ucfirst($evStatus) ?></span>
        </div>
      </div>
      <?php endif; ?>

      <!-- Stats -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.5rem">
        <div class="stat-card">
          <div class="stat-icon" style="background:rgba(245,158,11,0.1)">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3z"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
          </div>
          <div class="stat-val"><?= $totalAnn ?></div>
          <div class="stat-lbl">Announcements</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon" style="background:rgba(16,185,129,0.1)">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
          </div>
          <div class="stat-val"><?= $totalPhotos ?></div>
          <div class="stat-lbl">Gallery Photos</div>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem">
        <!-- Recent Announcements -->
        <div class="c-card">
          <div class="c-card-header">
            <div><h6>Latest Announcements</h6><p>From your organizer</p></div>
            <a href="?tab=announcements" class="view-all">View all</a>
          </div>
          <?php if (empty($announcements)): ?>
          <div style="padding:2rem;text-align:center;color:#94a3b8;font-size:0.82rem">No announcements yet</div>
          <?php else: foreach (array_slice($announcements, 0, 4) as $a): ?>
          <div class="feed-item">
            <div class="feed-icon" style="background:rgba(245,158,11,0.1)">📢</div>
            <div style="flex:1;min-width:0">
              <div class="feed-text" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($a['title'] ?? 'Announcement') ?></div>
              <div class="feed-sub"><?= date('M j \a\t g:i A', strtotime($a['created_at'])) ?></div>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- Recent Photos -->
        <div class="c-card">
          <div class="c-card-header">
            <div><h6>Recent Photos</h6><p>Event memories</p></div>
            <a href="?tab=gallery" class="view-all">View all</a>
          </div>
          <?php if (empty($galleryPhotos)): ?>
          <div style="padding:2rem;text-align:center;color:#94a3b8;font-size:0.82rem">No photos yet</div>
          <?php else: ?>
          <div style="padding:1rem;display:grid;grid-template-columns:repeat(3,1fr);gap:0.5rem">
            <?php foreach (array_slice($galleryPhotos, 0, 6) as $ph): ?>
            <div class="gallery-item" style="border-radius:10px" onclick="openLightboxById(<?= (int)$ph['photo_id'] ?>)">
              <img src="<?= htmlspecialchars($ph['image_url']) ?>" alt="" loading="lazy">
              <div class="gallery-overlay"></div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  <!-- ═══════════════════ ANNOUNCEMENTS TAB ═══════════════════ -->
  <?php elseif ($tab === 'announcements'): ?>
    <div class="tab-pane">
      <?php if (empty($announcements)): ?>
      <div class="c-card">
        <div style="padding:3.5rem 1rem;text-align:center">
          <div style="font-size:2rem;margin-bottom:0.75rem">📢</div>
          <div style="font-family:'Syne',sans-serif;font-weight:700;color:#0f172a">No announcements yet</div>
        </div>
      </div>
      <?php else: ?>
      <div class="ann-grid">
        <?php
        $today = date('Y-m-d');
        foreach ($announcements as $a):
          $aid     = (int) $a['announcement_id'];
          $isNew   = date('Y-m-d', strtotime($a['created_at'])) === $today;
          $myEmoji = $userReactions['announcement'][$aid] ?? null;
          $rCounts = $reactionCounts['announcement'][$aid] ?? [];
          $cCount  = $commentCounts['announcement'][$aid] ?? 0;
          $emojis  = ['❤️','👍','😮','😂'];
        ?>
        <div class="ann-card">
          <?php if (!empty($a['image_url'])): ?>
          <div class="ann-card-img-wrap">
            <img src="<?= htmlspecialchars($a['image_url']) ?>" alt="" class="ann-card-img"
                 onclick="openLightbox('<?= htmlspecialchars($a['image_url']) ?>','<?= htmlspecialchars($a['title']??'',ENT_QUOTES) ?>')">
          </div>
          <?php endif; ?>
          <div class="ann-card-top">
            <div class="ann-card-title">
              <?php if ($isNew): ?><span class="ann-new-dot" title="Posted today"></span><?php endif; ?>
              <?= htmlspecialchars($a['title'] ?? 'Announcement') ?>
            </div>
            <div class="ann-card-meta">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <?= htmlspecialchars($a['posted_by_name']) ?>
              &middot;
              <?= date('M j, Y \a\t g:i A', strtotime($a['created_at'])) ?>
            </div>
            <?php if (!empty($a['content'])): ?>
            <div class="ann-card-body"><?= nl2br(htmlspecialchars($a['content'])) ?></div>
            <?php endif; ?>
          </div>
          <!-- Reaction bar -->
          <div class="reaction-bar" id="rbar-ann-<?= $aid ?>">
            <!-- Mobile long-press trigger -->
            <button
              class="mobile-react-trigger <?= $myEmoji ? 'reacted' : '' ?>"
              data-target-type="announcement"
              data-target-id="<?= $aid ?>"
              data-user-emoji="<?= htmlspecialchars($myEmoji ?? '') ?>"
              data-total="<?= array_sum($rCounts) ?>"
            >
              <span class="mrt-emoji"><?= $myEmoji ?: '👍' ?></span>
              <span class="mrt-count"><?= array_sum($rCounts) > 0 ? array_sum($rCounts) : '' ?></span>
            </button>
            <?php foreach ($emojis as $emoji): ?>
            <?php
              $cnt = $rCounts[$emoji] ?? 0;
              $isMe = $myEmoji === $emoji;
            ?>
            <button
              class="emoji-btn <?= $isMe ? 'reacted' : '' ?>"
              id="ebtn-ann-<?= $aid ?>-<?= base64_encode($emoji) ?>"
              onclick="react('announcement', <?= $aid ?>, '<?= addslashes($emoji) ?>', this)"
              title="<?= $emoji ?>"
            >
              <?= $emoji ?>
              <span class="e-count" id="ecnt-ann-<?= $aid ?>-<?= base64_encode($emoji) ?>"><?= $cnt > 0 ? $cnt : '' ?></span>
            </button>
            <?php endforeach; ?>
            <button class="comment-trigger-btn" onclick="openComments('announcement', <?= $aid ?>, '<?= htmlspecialchars(addslashes($a['title']??'Announcement')) ?>')">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              Comments
              <?php if ($cCount > 0): ?>
              <span class="c-count" id="ccnt-ann-<?= $aid ?>"><?= $cCount ?></span>
              <?php else: ?>
              <span class="c-count" id="ccnt-ann-<?= $aid ?>" style="display:none">0</span>
              <?php endif; ?>
            </button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

  <!-- ═══════════════════ GALLERY TAB ═══════════════════ -->
  <?php elseif ($tab === 'gallery'): ?>
    <div class="tab-pane">
      <?php if (empty($galleryByDate)): ?>
      <div class="c-card">
        <div style="padding:3.5rem 1rem;text-align:center">
          <div style="font-size:2rem;margin-bottom:0.75rem">🖼️</div>
          <div style="font-family:'Syne',sans-serif;font-weight:700;color:#0f172a">No photos yet</div>
          <div style="font-size:0.8rem;color:#94a3b8;margin-top:0.35rem">Event memories will appear here once the organizer uploads photos</div>
        </div>
      </div>
      <?php else:
        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        foreach ($galleryByDate as $dk => $photos):
          if ($dk === $today)         $dlbl = 'Today';
          elseif ($dk === $yesterday) $dlbl = 'Yesterday';
          else                        $dlbl = date('F j, Y', strtotime($dk));
      ?>
      <div class="gallery-date-group">
        <div class="date-header">
          <span class="date-label"><?= $dlbl ?></span>
          <div class="date-line"></div>
          <span class="date-count"><?= count($photos) ?> photo<?= count($photos)!==1?'s':'' ?></span>
        </div>
        <div class="gallery-grid">
          <?php foreach ($photos as $ph):
            $pid     = (int) $ph['photo_id'];
            $myGEmoji = $userReactions['gallery_photo'][$pid] ?? null;
            $gCCount  = $commentCounts['gallery_photo'][$pid] ?? 0;
          ?>
          <div class="gallery-item"
               onclick="openLightboxById(<?= $pid ?>)"
               data-photo-id="<?= $pid ?>"
               data-user-emoji="<?= htmlspecialchars($myGEmoji ?? '') ?>">
            <img src="<?= htmlspecialchars($ph['image_url']) ?>" alt="" loading="lazy">
            <div class="gallery-overlay">
              <div>
                <?php if (!empty($ph['caption'])): ?>
                <div class="gallery-cap"><?= htmlspecialchars($ph['caption']) ?></div>
                <?php endif; ?>
                <div class="gallery-by"><?= htmlspecialchars($ph['uploaded_by_name']) ?></div>
              </div>
            </div>
            <!-- Reaction badge (shows current reaction on the image) -->
            <div class="gallery-reaction-badge <?= $myGEmoji ? 'has-reaction' : '' ?>" id="gbadge-<?= $pid ?>">
              <span id="gbadge-emoji-<?= $pid ?>"><?= htmlspecialchars($myGEmoji ?? '') ?></span>
            </div>
            <!-- Quick react buttons -->
            <div class="gallery-reactions" onclick="event.stopPropagation()">
              <?php foreach (['❤️','👍','😮','😂'] as $ge): ?>
              <button class="g-react-btn <?= $myGEmoji===$ge?'reacted':'' ?>"
                      title="<?= $ge ?>"
                      onclick="reactGallery(<?= $pid ?>,'<?= addslashes($ge) ?>',this)">
                <?= $ge ?>
              </button>
              <?php endforeach; ?>
            </div>
            <!-- Comment button -->
            <?php if ($gCCount > 0): ?>
            <button class="gallery-comment-btn" onclick="event.stopPropagation();openComments('gallery_photo',<?= $pid ?>,'<?= htmlspecialchars(addslashes($ph['caption']??'Photo'),ENT_QUOTES) ?>')">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              <span id="gcnt-<?= $pid ?>"><?= $gCCount ?></span>
            </button>
            <?php else: ?>
            <button class="gallery-comment-btn" id="gcnt-wrap-<?= $pid ?>" style="display:none" onclick="event.stopPropagation();openComments('gallery_photo',<?= $pid ?>,'<?= htmlspecialchars(addslashes($ph['caption']??'Photo'),ENT_QUOTES) ?>')">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              <span id="gcnt-<?= $pid ?>">0</span>
            </button>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  <?php endif; ?>

  </div><!-- /content -->
</main>

<!-- ── MOBILE BOTTOM TAB BAR ─────────────────────────── -->
<nav class="mobile-tabbar" style="display:none">
  <a href="?tab=home" class="mobile-tab <?= $tab==='home'?'active':'' ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    Home
  </a>
  <a href="?tab=announcements" class="mobile-tab <?= $tab==='announcements'?'active':'' ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3z"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    <?php if ($totalAnn > 0): ?><span class="mobile-tab-badge"><?= $totalAnn > 9 ? '9+' : $totalAnn ?></span><?php endif; ?>
    Alerts
  </a>
  <a href="?tab=gallery" class="mobile-tab <?= $tab==='gallery'?'active':'' ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
    <?php if ($totalPhotos > 0): ?><span class="mobile-tab-badge"><?= $totalPhotos > 9 ? '9+' : $totalPhotos ?></span><?php endif; ?>
    Gallery
  </a>
</nav>

<!-- ── LIGHTBOX ────────────────────────────────────────── -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
  <button class="lightbox-close" onclick="closeLightbox()">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
  </button>
  <button class="lb-arrow lb-prev" id="lbPrev" onclick="event.stopPropagation();lbNavigate(-1)">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
  </button>
  <div class="lb-img-wrap" onclick="event.stopPropagation()">
    <img id="lightboxImg" src="" alt="">
  </div>
  <button class="lb-arrow lb-next" id="lbNext" onclick="event.stopPropagation();lbNavigate(1)">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
  </button>
  <div class="lb-counter" id="lbCounter"></div>
  <div class="lightbox-caption" id="lightboxCaption" style="display:none"></div>
</div>

<!-- ── COMMENTS PANEL ─────────────────────────────────── -->
<div class="comments-overlay" id="commentsOverlay" onclick="closeComments()"></div>
<div class="comments-panel" id="commentsPanel">
  <div class="cp-header">
    <div>
      <div class="cp-title">Comments</div>
      <div class="cp-subtitle" id="cpSubtitle">All members can see</div>
    </div>
    <button class="cp-close" onclick="closeComments()">✕</button>
  </div>
  <div class="cp-context" id="cpContext" style="display:none">
    <div class="cp-context-title" id="cpContextTitle"></div>
  </div>
  <div class="cp-body" id="cpBody">
    <div class="cp-empty">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <p>No comments yet. Be the first!</p>
    </div>
  </div>
  <div class="cp-footer">
    <div class="cp-input-row">
      <textarea class="cp-input" id="cpInput" placeholder="Write a comment…" rows="1" onkeydown="cpKeydown(event)" oninput="autoResize(this)"></textarea>
      <button class="cp-send" id="cpSendBtn" onclick="postComment()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
      </button>
    </div>
  </div>
</div>

<!-- ── TOAST ──────────────────────────────────────────── -->
<div class="toast-wrap" id="toastWrap"></div>

<script>
// ── Gallery data for lightbox navigation ──
const galleryData = <?= json_encode(array_map(fn($p) => [
    'id'      => (int)$p['photo_id'],
    'url'     => $p['image_url'],
    'caption' => $p['caption'] ?? '',
    'by'      => $p['uploaded_by_name'],
], $galleryFlat), JSON_HEX_TAG) ?>;

const currentUserId = <?= $userId ?>;
const currentUserName = <?= json_encode($_SESSION['name'] ?? 'Member') ?>;

// ── Lightbox ──
let lbIndex = -1;
let lbMode  = 'plain'; // 'plain' or 'gallery'

function openLightbox(url, caption) {
  lbMode = 'plain';
  lbIndex = -1;
  _lbShow(url, caption);
  document.getElementById('lbPrev').style.display = 'none';
  document.getElementById('lbNext').style.display = 'none';
  document.getElementById('lbCounter').style.display = 'none';
}

function openLightboxById(photoId) {
  const idx = galleryData.findIndex(p => p.id === photoId);
  if (idx === -1) return;
  lbMode  = 'gallery';
  lbIndex = idx;
  _lbRender();
}

function _lbShow(url, caption) {
  const lb  = document.getElementById('lightbox');
  const img = document.getElementById('lightboxImg');
  const cap = document.getElementById('lightboxCaption');
  img.style.opacity = '0';
  img.src = url;
  img.onload = () => { img.style.opacity = '1'; };
  if (caption) { cap.textContent = caption; cap.style.display = ''; }
  else { cap.style.display = 'none'; }
  lb.classList.add('show');
  document.body.style.overflow = 'hidden';
}

function _lbRender() {
  if (lbIndex < 0 || lbIndex >= galleryData.length) return;
  const p    = galleryData[lbIndex];
  const prev = document.getElementById('lbPrev');
  const next = document.getElementById('lbNext');
  const ctr  = document.getElementById('lbCounter');
  prev.style.display = '';
  next.style.display = '';
  ctr.style.display  = '';
  prev.disabled = lbIndex === 0;
  next.disabled = lbIndex === galleryData.length - 1;
  ctr.textContent = `${lbIndex + 1} / ${galleryData.length}`;
  _lbShow(p.url, p.caption || p.by || '');
}

function lbNavigate(dir) {
  lbIndex = Math.max(0, Math.min(galleryData.length - 1, lbIndex + dir));
  _lbRender();
}

function closeLightbox() {
  document.getElementById('lightbox').classList.remove('show');
  document.getElementById('lightboxImg').src = '';
  document.body.style.overflow = '';
}

document.addEventListener('keydown', e => {
  if (!document.getElementById('lightbox').classList.contains('show')) return;
  if (e.key === 'Escape')      closeLightbox();
  if (e.key === 'ArrowLeft'  && lbMode === 'gallery') lbNavigate(-1);
  if (e.key === 'ArrowRight' && lbMode === 'gallery') lbNavigate(1);
});

// swipe support
let _tsX = 0;
document.getElementById('lightbox').addEventListener('touchstart', e => { _tsX = e.touches[0].clientX; }, {passive:true});
document.getElementById('lightbox').addEventListener('touchend', e => {
  if (lbMode !== 'gallery') return;
  const dx = e.changedTouches[0].clientX - _tsX;
  if (Math.abs(dx) > 50) lbNavigate(dx < 0 ? 1 : -1);
});

// ── Presence Toggle ──
let _presenceActive = <?= $isPresent ? 'true' : 'false' ?>;

async function togglePresence() {
  const btn     = document.getElementById('presenceBtn');
  const btnText = document.getElementById('presenceBtnText');
  const card    = document.getElementById('presenceCard');
  const iconWrap= document.getElementById('presenceIconWrap');
  const title   = document.getElementById('presenceTitle');
  const sub     = document.getElementById('presenceSub');
  btn.disabled  = true;
  btnText.textContent = 'Updating…';
  try {
    const res  = await fetch('../API/member/toggle_presence.php', { method:'POST', body:new FormData() });
    const data = await res.json();
    if (!data.success) throw new Error(data.message);
    _presenceActive = data.is_active === 1;
    if (_presenceActive) {
      card.style.background  = 'linear-gradient(135deg,#dcfce7,#f0fdf4)';
      card.style.borderColor = '#86efac';
      card.style.boxShadow   = '0 4px 20px rgba(34,197,94,0.15)';
      iconWrap.style.background = '#22c55e';
      iconWrap.innerHTML = `<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>`;
      title.textContent = 'You are Present';
      sub.textContent   = "Your organizer can see you're here";
      btn.style.background = '#22c55e';
      btn.style.boxShadow  = '0 4px 14px rgba(34,197,94,0.35)';
      btnText.textContent  = 'Present ✓';
      showToast('✅ You\'re marked as present!');
    } else {
      card.style.background  = 'linear-gradient(135deg,#f1f5f9,#f8fafc)';
      card.style.borderColor = '#e2e8f0';
      card.style.boxShadow   = '0 1px 8px rgba(0,0,0,0.04)';
      iconWrap.style.background = '#e2e8f0';
      iconWrap.innerHTML = `<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>`;
      title.textContent = 'Mark Yourself Present';
      sub.textContent   = "Let your organizer know you've arrived";
      btn.style.background = '#0f172a';
      btn.style.boxShadow  = '0 4px 14px rgba(0,0,0,0.15)';
      btnText.textContent  = 'Check In';
      showToast('👋 Marked as not present');
    }
    btn.disabled = false;
  } catch(err) {
    btn.disabled = false;
    btnText.textContent = _presenceActive ? 'Present ✓' : 'Check In';
    Swal.fire({icon:'error',title:'Error',text:err.message,confirmButtonColor:'#0f172a'});
  }
}

// ── Reactions ──
async function react(targetType, targetId, emoji, btn) {
  const emojiKey = btoa(unescape(encodeURIComponent(emoji)));
  const fd = new FormData();
  fd.append('target_type', targetType);
  fd.append('target_id',   targetId);
  fd.append('emoji',       emoji);
  try {
    const res  = await fetch('../API/member/toggle_reaction.php', { method:'POST', body:fd });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Error');

    // Update all emoji buttons for this target
    const emojis = ['❤️','👍','😮','😂'];
    const prefix = targetType === 'announcement' ? 'ann' : 'photo';
    emojis.forEach(e => {
      const key  = btoa(unescape(encodeURIComponent(e)));
      const eBtn = document.getElementById(`ebtn-${prefix}-${targetId}-${key}`);
      const eCnt = document.getElementById(`ecnt-${prefix}-${targetId}-${key}`);
      if (!eBtn || !eCnt) return;
      const cnt = data.counts[e] || 0;
      eCnt.textContent = cnt > 0 ? cnt : '';
      eBtn.classList.toggle('reacted', data.user_emoji === e);
      if (data.user_emoji === e) {
        eBtn.classList.add('emoji-pop');
        setTimeout(() => eBtn.classList.remove('emoji-pop'), 400);
      }
    });
  } catch(err) {
    showToast('⚠️ ' + err.message);
  }
}

async function reactGallery(photoId, emoji, btn) {
  const fd = new FormData();
  fd.append('target_type', 'gallery_photo');
  fd.append('target_id',   photoId);
  fd.append('emoji',       emoji);
  try {
    const res  = await fetch('../API/member/toggle_reaction.php', { method:'POST', body:fd });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Error');
    // update sibling buttons
    const siblings = btn.closest('.gallery-reactions').querySelectorAll('.g-react-btn');
    siblings.forEach(b => {
      b.classList.toggle('reacted', b.title === data.user_emoji);
    });
    if (data.user_emoji === emoji) {
      btn.classList.add('emoji-pop');
      setTimeout(() => btn.classList.remove('emoji-pop'), 400);
    }
    showToast(data.user_emoji ? emoji + ' Reaction added' : 'Reaction removed');
  } catch(err) { showToast('⚠️ ' + err.message); }
}

// ── Comments Panel ──
let _cpTargetType = null;
let _cpTargetId   = null;

async function openComments(targetType, targetId, contextTitle) {
  _cpTargetType = targetType;
  _cpTargetId   = targetId;

  // Set context
  const ctxEl = document.getElementById('cpContext');
  const ctxTitle = document.getElementById('cpContextTitle');
  if (contextTitle) { ctxEl.style.display = ''; ctxTitle.textContent = contextTitle; }
  else { ctxEl.style.display = 'none'; }

  document.getElementById('cpBody').innerHTML = '<div style="text-align:center;padding:2rem;color:#94a3b8;font-size:0.82rem">Loading…</div>';
  document.getElementById('commentsOverlay').classList.add('open');
  document.getElementById('commentsPanel').classList.add('open');
  document.body.style.overflow = 'hidden';
  document.getElementById('cpInput').value = '';
  document.getElementById('cpInput').focus();

  try {
    const res  = await fetch(`../API/member/get_comments.php?target_type=${targetType}&target_id=${targetId}`);
    const data = await res.json();
    renderComments(data.comments || []);
  } catch(e) {
    document.getElementById('cpBody').innerHTML = '<div style="text-align:center;padding:2rem;color:#f87171;font-size:0.82rem">Could not load comments</div>';
  }
}

function buildCommentHTML(c) {
  const isMe = parseInt(c.user_id) === currentUserId;
  const time = new Date(c.created_at).toLocaleString('en-US',{month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});
  const deleteBtn = isMe ? `
    <button class="cm-delete-btn" onclick="deleteComment(${c.comment_id}, this)" title="Delete comment">
      <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
    </button>` : '';
  return `<div class="cm-bubble ${isMe ? 'cm-mine' : ''}" data-comment-id="${c.comment_id}">
    <div class="cm-avatar">${(c.avatar_letter||'?').toUpperCase()}</div>
    <div class="cm-body-wrap">
      <div class="cm-meta">
        <span class="cm-name">${escHtml(c.user_name)}${isMe ? ' <span style="font-size:0.65rem;color:#818cf8;font-weight:600">(you)</span>' : ''}</span>
        <span class="cm-time">${time}</span>
        ${deleteBtn}
      </div>
      <div class="cm-text">${escHtml(c.content).replace(/\n/g,'<br>')}</div>
    </div>
  </div>`;
}

function renderComments(comments) {
  const body = document.getElementById('cpBody');
  if (!comments.length) {
    body.innerHTML = `<div class="cp-empty">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      <p>No comments yet. Be the first!</p>
    </div>`;
    return;
  }
  body.innerHTML = comments.map(buildCommentHTML).join('');
  body.scrollTop = body.scrollHeight;
}

function appendComment(c) {
  const body = document.getElementById('cpBody');
  const empty = body.querySelector('.cp-empty');
  if (empty) empty.remove();
  const div = document.createElement('div');
  div.outerHTML; // force parse
  body.insertAdjacentHTML('beforeend', buildCommentHTML(c));
  body.scrollTop = body.scrollHeight;
}

async function deleteComment(commentId, btn) {
  const bubble = btn.closest('.cm-bubble');
  const confirmed = await Swal.fire({
    title: 'Delete comment?',
    text: 'This cannot be undone.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Delete',
    cancelButtonText: 'Cancel',
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#6b7280',
    reverseButtons: true,
  });
  if (!confirmed.isConfirmed) return;

  btn.disabled = true;
  const fd = new FormData();
  fd.append('comment_id', commentId);
  try {
    const res  = await fetch('../API/member/delete_comment.php', {method:'POST', body:fd});
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Error');

    // Animate removal
    bubble.style.transition = 'all 0.25s ease';
    bubble.style.opacity    = '0';
    bubble.style.transform  = 'translateX(20px)';
    setTimeout(() => {
      bubble.remove();
      const body = document.getElementById('cpBody');
      if (!body.querySelector('.cm-bubble')) {
        body.innerHTML = `<div class="cp-empty">
          <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <p>No comments yet. Be the first!</p>
        </div>`;
      }
    }, 250);

    updateCommentCount(data.target_type, data.target_id, data.total_count);
    showToast('🗑️ Comment deleted');
  } catch(err) {
    btn.disabled = false;
    showToast('⚠️ ' + err.message);
  }
}

async function postComment() {
  const input = document.getElementById('cpInput');
  const send  = document.getElementById('cpSendBtn');
  const text  = input.value.trim();
  if (!text || !_cpTargetType || !_cpTargetId) return;
  send.disabled = true;
  const fd = new FormData();
  fd.append('target_type', _cpTargetType);
  fd.append('target_id',   _cpTargetId);
  fd.append('content',     text);
  try {
    const res  = await fetch('../API/member/post_comment.php', {method:'POST', body:fd});
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Error');
    input.value = '';
    input.style.height = '';
    appendComment(data.comment);
    // update comment count badge
    updateCommentCount(_cpTargetType, _cpTargetId, data.total_count);
  } catch(err) { showToast('⚠️ ' + err.message); }
  finally { send.disabled = false; input.focus(); }
}

function updateCommentCount(targetType, targetId, count) {
  if (targetType === 'announcement') {
    const el = document.getElementById(`ccnt-ann-${targetId}`);
    if (el) { el.textContent = count; el.style.display = count > 0 ? '' : 'none'; }
  } else if (targetType === 'gallery_photo') {
    const el  = document.getElementById(`gcnt-${targetId}`);
    const wrap = document.getElementById(`gcnt-wrap-${targetId}`);
    if (el)   el.textContent = count;
    if (wrap) wrap.style.display = count > 0 ? '' : 'none';
  }
}

function closeComments() {
  document.getElementById('commentsOverlay').classList.remove('open');
  document.getElementById('commentsPanel').classList.remove('open');
  document.body.style.overflow = '';
  _cpTargetType = null;
  _cpTargetId   = null;
}

function cpKeydown(e) {
  if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); postComment(); }
}

function autoResize(el) {
  el.style.height = 'auto';
  el.style.height = Math.min(el.scrollHeight, 120) + 'px';
}

// ── Helpers ──
function escHtml(str) {
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function showToast(msg) {
  const el = document.createElement('div');
  el.className = 'toast';
  el.textContent = msg;
  document.getElementById('toastWrap').appendChild(el);
  setTimeout(() => {
    el.style.transition = 'all 0.3s';
    el.style.opacity    = '0';
    el.style.transform  = 'translateY(6px)';
    setTimeout(() => el.remove(), 300);
  }, 2800);
}
</script>
<!-- ── REACTION PICKER ─────────────────────────────── -->
<div class="react-picker" id="reactPicker">
  <button class="react-picker-emoji" data-emoji="❤️">❤️</button>
  <button class="react-picker-emoji" data-emoji="👍">👍</button>
  <button class="react-picker-emoji" data-emoji="😮">😮</button>
  <button class="react-picker-emoji" data-emoji="😂">😂</button>
</div>

<script>
/* ══════════════════════════════════════════════
   LONG-PRESS REACTION PICKER
══════════════════════════════════════════════ */
const picker      = document.getElementById('reactPicker');
let _pickerTarget = null; // { type, id, triggerEl, currentEmoji }
let _pressTimer   = null;
let _pickerOpen   = false;
let _didLongPress = false;
const LONG_PRESS  = 480;

/* ── Highlight the user's current reaction in the picker ── */
function syncPickerHighlight(currentEmoji) {
  picker.querySelectorAll('.react-picker-emoji').forEach(btn => {
    btn.style.background  = btn.dataset.emoji === currentEmoji ? '#eef2ff' : '';
    btn.style.transform   = btn.dataset.emoji === currentEmoji ? 'scale(1.25)' : '';
    btn.style.borderRadius = '50%';
    btn.style.outline     = btn.dataset.emoji === currentEmoji ? '2px solid #6366f1' : '';
  });
}

/* ── Position picker above the trigger element ── */
function positionPicker(el) {
  picker.style.visibility = 'hidden';
  picker.classList.add('visible');
  const pr  = picker.getBoundingClientRect();
  const r   = el.getBoundingClientRect();
  let left  = r.left + r.width / 2 - pr.width / 2;
  left      = Math.max(8, Math.min(left, window.innerWidth - pr.width - 8));
  const top = r.top - pr.height - 10;
  picker.style.left = left + 'px';
  picker.style.top  = Math.max(8, top) + 'px';
  picker.style.visibility = '';
}

function openPicker(targetType, targetId, triggerEl, currentEmoji) {
  _pickerTarget = { type: targetType, id: targetId, triggerEl, currentEmoji };
  positionPicker(triggerEl);
  syncPickerHighlight(currentEmoji);
  _pickerOpen = true;
  if (navigator.vibrate) navigator.vibrate(18);
}

function closePicker() {
  picker.classList.remove('visible');
  _pickerOpen   = false;
  _pickerTarget = null;
  // remove press visual from all gallery items
  document.querySelectorAll('.gallery-item.pressing').forEach(el => el.classList.remove('pressing'));
}

/* ══════════════════════════════════════════════
   ANNOUNCEMENT TRIGGER — long press or short tap
══════════════════════════════════════════════ */
function attachAnnouncementTrigger(el) {
  const start = () => {
    _didLongPress = false;
    _pressTimer = setTimeout(() => {
      _didLongPress = true;
      const type    = el.dataset.targetType;
      const id      = el.dataset.targetId;
      const current = el.dataset.userEmoji || '';
      openPicker(type, id, el, current);
    }, LONG_PRESS);
  };
  const cancel = () => { clearTimeout(_pressTimer); _pressTimer = null; };

  el.addEventListener('touchstart',  start,  { passive: true });
  el.addEventListener('touchend',    cancel, { passive: true });
  el.addEventListener('touchmove',   cancel, { passive: true });
  el.addEventListener('mousedown',   start);
  el.addEventListener('mouseup',     cancel);
  el.addEventListener('mouseleave',  cancel);

  // Short tap: toggle current reaction
  el.addEventListener('click', () => {
    if (_didLongPress) { _didLongPress = false; return; }
    if (_pickerOpen)   return;
    const type    = el.dataset.targetType;
    const id      = el.dataset.targetId;
    const current = el.dataset.userEmoji || '👍';
    fireReaction(type, id, current, el, null);
  });
}

/* ══════════════════════════════════════════════
   GALLERY ITEM — long press on the image itself
══════════════════════════════════════════════ */
function attachGalleryLongPress(item) {
  let touchMoved = false;
  let startX, startY;

  const start = (e) => {
    touchMoved    = false;
    _didLongPress = false;
    if (e.touches) { startX = e.touches[0].clientX; startY = e.touches[0].clientY; }
    item.classList.add('pressing');
    _pressTimer = setTimeout(() => {
      if (touchMoved) return;
      _didLongPress = true;
      item.classList.remove('pressing');
      const pid     = item.dataset.photoId;
      const current = item.dataset.userEmoji || '';
      openPicker('gallery_photo', pid, item, current);
    }, LONG_PRESS);
  };

  const move = (e) => {
    if (!e.touches) return;
    const dx = Math.abs(e.touches[0].clientX - startX);
    const dy = Math.abs(e.touches[0].clientY - startY);
    if (dx > 8 || dy > 8) {
      touchMoved = true;
      clearTimeout(_pressTimer);
      item.classList.remove('pressing');
    }
  };

  const cancel = () => {
    clearTimeout(_pressTimer);
    item.classList.remove('pressing');
  };

  item.addEventListener('touchstart',  start,  { passive: true });
  item.addEventListener('touchmove',   move,   { passive: true });
  item.addEventListener('touchend',    cancel, { passive: true });
  item.addEventListener('touchcancel', cancel, { passive: true });

  // Intercept the click: if long-press happened, block the lightbox from opening
  item.addEventListener('click', (e) => {
    if (_didLongPress) {
      e.stopImmediatePropagation();
      _didLongPress = false;
    }
  }, true); // capture phase so it fires before onclick
}

/* ══════════════════════════════════════════════
   PICKER EMOJI TAP
══════════════════════════════════════════════ */
picker.querySelectorAll('.react-picker-emoji').forEach(btn => {
  btn.addEventListener('click', (e) => {
    e.stopPropagation();
    if (!_pickerTarget) return;
    const emoji   = btn.dataset.emoji;
    const target  = _pickerTarget;
    // If tapping the already-reacted emoji → remove (send same emoji to toggle off)
    fireReaction(target.type, target.id, emoji, target.triggerEl, target.currentEmoji);
    closePicker();
  });
});

/* Close picker on outside tap */
document.addEventListener('touchstart', (e) => {
  if (_pickerOpen && !picker.contains(e.target)) closePicker();
}, { passive: true });
document.addEventListener('mousedown', (e) => {
  if (_pickerOpen && !picker.contains(e.target)) closePicker();
});

/* ══════════════════════════════════════════════
   FIRE REACTION — shared by both flows
══════════════════════════════════════════════ */
async function fireReaction(targetType, targetId, emoji, triggerEl, previousEmoji) {
  const fd = new FormData();
  fd.append('target_type', targetType);
  fd.append('target_id',   targetId);
  fd.append('emoji',       emoji);
  try {
    const res  = await fetch('../API/member/toggle_reaction.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Error');

    const newEmoji   = data.user_emoji || '';
    const totalCount = Object.values(data.counts || {}).reduce((a, b) => a + b, 0);

    /* ── Update announcement trigger button ── */
    if (targetType === 'announcement' && triggerEl) {
      const emojiSpan = triggerEl.querySelector('.mrt-emoji');
      const countSpan = triggerEl.querySelector('.mrt-count');
      if (emojiSpan) emojiSpan.textContent = newEmoji || '👍';
      if (countSpan) countSpan.textContent  = totalCount > 0 ? totalCount : '';
      triggerEl.dataset.userEmoji = newEmoji;
      triggerEl.classList.toggle('reacted', !!newEmoji);
      if (newEmoji) {
        triggerEl.classList.add('emoji-pop');
        setTimeout(() => triggerEl.classList.remove('emoji-pop'), 400);
      }
      // sync hidden desktop buttons
      const emojis = ['❤️','👍','😮','😂'];
      emojis.forEach(e => {
        const key  = btoa(unescape(encodeURIComponent(e)));
        const eBtn = document.getElementById(`ebtn-ann-${targetId}-${key}`);
        const eCnt = document.getElementById(`ecnt-ann-${targetId}-${key}`);
        if (!eBtn || !eCnt) return;
        eCnt.textContent = (data.counts[e] || 0) > 0 ? data.counts[e] : '';
        eBtn.classList.toggle('reacted', newEmoji === e);
      });
    }

    /* ── Update gallery item badge ── */
    if (targetType === 'gallery_photo') {
      // find the gallery item by photo id
      const item = document.querySelector(`.gallery-item[data-photo-id="${targetId}"]`);
      if (item) {
        item.dataset.userEmoji = newEmoji;
        const badge      = document.getElementById(`gbadge-${targetId}`);
        const badgeEmoji = document.getElementById(`gbadge-emoji-${targetId}`);
        if (badge && badgeEmoji) {
          if (newEmoji) {
            badgeEmoji.textContent = newEmoji;
            badge.classList.add('has-reaction');
          } else {
            badgeEmoji.textContent = '';
            badge.classList.remove('has-reaction');
          }
        }
        // sync desktop g-react-btns
        item.querySelectorAll('.g-react-btn').forEach(b => {
          b.classList.toggle('reacted', b.title === newEmoji);
        });
      }
    }

    const wasRemoved = !newEmoji;
    showToast(wasRemoved ? '👋 Reaction removed' : `${newEmoji} Reaction added`);
  } catch(err) {
    showToast('⚠️ ' + (err.message || 'Error'));
  }
}

/* ══════════════════════════════════════════════
   INIT — attach to all elements on page load
══════════════════════════════════════════════ */
document.querySelectorAll('.mobile-react-trigger').forEach(attachAnnouncementTrigger);
document.querySelectorAll('.gallery-item').forEach(attachGalleryLongPress);
</script>
</body>
</html>