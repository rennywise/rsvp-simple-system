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

$user_id      = (int) ($_POST['user_id'] ?? 0);
$workspace_id = (int) ($_POST['workspace_id'] ?? 0);

if (!$user_id || !$workspace_id) {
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

// Prevent removing another organizer
$stmt = $pdo->prepare("SELECT role FROM workspace_members WHERE workspace_id = ? AND user_id = ?");
$stmt->execute([$workspace_id, $user_id]);
$target = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$target) {
    echo json_encode(['success' => false, 'message' => 'Member not found in workspace']);
    exit;
}
if ($target['role'] === 'organizer') {
    echo json_encode(['success' => false, 'message' => 'Cannot remove an organizer']);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM workspace_members WHERE workspace_id = ? AND user_id = ?");
    $stmt->execute([$workspace_id, $user_id]);
    echo json_encode(['success' => true, 'message' => 'Member removed from workspace.']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
