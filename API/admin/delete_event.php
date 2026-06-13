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

$eventId = (int) ($_POST['event_id'] ?? 0);

if (!$eventId) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Invalid event.'];
    header('Location: ../../public/admin.php?tab=events');
    exit;
}

// Delete RSVPs first (foreign key safety), then attendance, then the event
$pdo->prepare("DELETE FROM rsvp       WHERE event_id = ?")->execute([$eventId]);
$pdo->prepare("DELETE FROM attendance WHERE event_id = ?")->execute([$eventId]);
$pdo->prepare("DELETE FROM events     WHERE event_id = ?")->execute([$eventId]);

$_SESSION['flash'] = ['type' => 'success', 'message' => 'Event deleted successfully.'];
header('Location: ../../public/admin.php?tab=events');
exit;
