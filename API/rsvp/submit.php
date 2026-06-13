<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

$userId   = (int) $_SESSION['user_id'];
$eventId  = (int) ($_POST['event_id'] ?? 0);
$response = trim($_POST['response'] ?? '');

$allowed = ['Attending', 'Not Attending', 'Maybe'];
if (!$eventId || !in_array($response, $allowed, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid input.']);
    exit;
}

// Check the event exists and is not completed
$evStmt = $pdo->prepare("SELECT status FROM events WHERE event_id = ?");
$evStmt->execute([$eventId]);
$event = $evStmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    echo json_encode(['success' => false, 'message' => 'Event not found.']);
    exit;
}
if ($event['status'] === 'completed') {
    echo json_encode(['success' => false, 'message' => 'This event has already ended.']);
    exit;
}

// Upsert: insert or update existing RSVP
$check = $pdo->prepare("SELECT rsvp_id FROM rsvp WHERE user_id = ? AND event_id = ?");
$check->execute([$userId, $eventId]);
$existing = $check->fetch(PDO::FETCH_ASSOC);

if ($existing) {
    $stmt = $pdo->prepare("UPDATE rsvp SET response = ?, created_at = NOW() WHERE rsvp_id = ?");
    $stmt->execute([$response, $existing['rsvp_id']]);
} else {
    $stmt = $pdo->prepare("INSERT INTO rsvp (user_id, event_id, response, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$userId, $eventId, $response]);
}

// Return updated attending count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM rsvp WHERE event_id = ? AND response = 'Attending'");
$countStmt->execute([$eventId]);
$attendingCount = (int) $countStmt->fetchColumn();

echo json_encode([
    'success'         => true,
    'message'         => 'RSVP saved successfully.',
    'response'        => $response,
    'attending_count' => $attendingCount,
]);
