<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

// Only admins may call this
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../../public/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../public/admin.php?tab=events');
    exit;
}

$title         = trim($_POST['title']         ?? '');
$description   = trim($_POST['description']   ?? '');
$date          = trim($_POST['date']          ?? '');
$time          = trim($_POST['time']          ?? '');
$location      = trim($_POST['location']      ?? '');
$maxAttendees  = (int) ($_POST['max_attendees'] ?? 100);
$status        = 'upcoming';

if (!$title || !$date || !$time || !$location) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'All fields are required.'];
    header('Location: ../../public/admin.php?tab=events');
    exit;
}

$workspaceId = !empty($_POST['workspace_id']) ? (int)$_POST['workspace_id'] : null;

$stmt = $pdo->prepare("
    INSERT INTO events 
        (title, description, date, time, location, max_attendees, status, workspace_id, created_by)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->execute([
    $title, $description, $date, $time, $location,
    $maxAttendees, $status, $workspaceId, $_SESSION['user_id']
]);

$redirect = $workspaceId
    ? '../../public/admin.php?tab=events&workspace_id=' . $workspaceId
    : '../../public/admin.php?tab=events';
header('Location: ' . $redirect);
exit;

$_SESSION['flash'] = ['type' => 'success', 'message' => 'Event created successfully.'];
header('Location: ../../public/admin.php?tab=events');
exit;
