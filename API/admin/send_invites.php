<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../../public/login.php'); exit;
}

$eventId  = (int) ($_POST['event_id'] ?? 0);
$userIds  = $_POST['user_ids'] ?? [];

if (!$eventId || empty($userIds)) {
    header('Location: ../../public/admin.php?tab=users&error=missing'); exit;
}

$stmt = $pdo->prepare("
    INSERT IGNORE INTO rsvp (user_id, event_id, response)
    VALUES (?, ?, 'Pending')
");

foreach ($userIds as $uid) {
    $uid = (int) $uid;
    if ($uid > 0) {
        $stmt->execute([$uid, $eventId]);
    }
}

header('Location: ../../public/admin.php?tab=users&success=invited'); exit;