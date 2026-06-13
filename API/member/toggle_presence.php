<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Get current status
$stmt = $pdo->prepare("SELECT is_active FROM users WHERE user_id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'User not found']);
    exit;
}

$newStatus = $user['is_active'] ? 0 : 1;

$stmt = $pdo->prepare("UPDATE users SET is_active = ? WHERE user_id = ?");
$stmt->execute([$newStatus, $userId]);

echo json_encode([
    'success'   => true,
    'is_active' => $newStatus,
    'message'   => $newStatus ? 'You are now marked as Present.' : 'You are now marked as Not Present.'
]);
?>