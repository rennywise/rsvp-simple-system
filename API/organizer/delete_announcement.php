<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$announcement_id = (int) ($_POST['announcement_id'] ?? 0);
$workspace_id    = (int) ($_POST['workspace_id'] ?? 0);

if (!$announcement_id || !$workspace_id) {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

// Verify organizer owns workspace
$stmt = $pdo->prepare("SELECT 1 FROM workspace_members WHERE workspace_id = ? AND user_id = ? AND role = 'organizer'");
$stmt->execute([$workspace_id, $_SESSION['user_id']]);
if (!$stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

// Verify announcement belongs to this workspace
$stmt = $pdo->prepare("SELECT 1 FROM announcements WHERE announcement_id = ? AND workspace_id = ?");
$stmt->execute([$announcement_id, $workspace_id]);
if (!$stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Announcement not found']);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM announcements WHERE announcement_id = ?");
    $stmt->execute([$announcement_id]);
    echo json_encode(['success' => true, 'message' => 'Announcement deleted.']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
