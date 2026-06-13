<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../../public/login.php'); exit;
}

$eventId     = (int) ($_POST['event_id'] ?? 0);
$presentIds  = $_POST['present_ids'] ?? [];

if (!$eventId) {
    header('Location: ../../public/admin.php?tab=attendance&error=missing'); exit;
}

// Get all users invited or attending this event
$stmt = $pdo->prepare("SELECT user_id FROM rsvp WHERE event_id = ? AND response IN ('Attending','Pending','Maybe')");
$stmt->execute([$eventId]);
$allUserIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Mark each user as Present or Absent
$upsert = $pdo->prepare("
    INSERT INTO attendance (user_id, event_id, status, marked_at)
    VALUES (?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE status = VALUES(status), marked_at = NOW()
");

foreach ($allUserIds as $uid) {
    $uid    = (int) $uid;
    $status = in_array((string)$uid, array_map('strval', $presentIds)) ? 'Present' : 'Absent';
    $upsert->execute([$uid, $eventId, $status]);
}

header('Location: ../../public/admin.php?tab=attendance&success=marked'); exit;