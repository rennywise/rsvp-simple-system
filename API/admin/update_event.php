<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../../public/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../public/admin.php?tab=events');
    exit;
}

$eventId     = (int) ($_POST['event_id']      ?? 0);
$title       = trim($_POST['title']           ?? '');
$description = trim($_POST['description']     ?? '');
$date        = trim($_POST['date']            ?? '');
$time        = trim($_POST['time']            ?? '');
$location    = trim($_POST['location']        ?? '');
$status      = trim($_POST['status']          ?? 'upcoming');

$allowedStatus = ['active', 'upcoming', 'completed'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'upcoming';
}

if (!$eventId || !$title || !$date || !$time || !$location) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'All fields are required.'];
    header('Location: ../../public/admin.php?tab=events');
    exit;
}

$workspaceId = !empty($_POST['workspace_id']) ? (int)$_POST['workspace_id'] : null;

$stmt = $pdo->prepare("
    UPDATE events
    SET title = ?, description = ?, date = ?, time = ?,
        location = ?, status = ?, workspace_id = ?
    WHERE event_id = ?
");
$stmt->execute([
    $title, $description, $date, $time,
    $location, $status, $workspaceId, $eventId
]);

$_SESSION['flash'] = ['type' => 'success', 'message' => 'Event updated successfully.'];
$redirect = $workspaceId
    ? '../../public/admin.php?tab=events&workspace_id=' . $workspaceId
    : '../../public/admin.php?tab=events';
header('Location: ' . $redirect);
exit;
