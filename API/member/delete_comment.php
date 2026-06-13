<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']); exit;
}

$userId    = (int) $_SESSION['user_id'];
$commentId = (int) ($_POST['comment_id'] ?? 0);

if (!$commentId) {
    echo json_encode(['success' => false, 'message' => 'Invalid comment ID']); exit;
}

// Verify ownership before deleting
$stmt = $pdo->prepare("SELECT user_id, target_type, target_id FROM comments WHERE comment_id = ?");
$stmt->execute([$commentId]);
$comment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$comment) {
    echo json_encode(['success' => false, 'message' => 'Comment not found']); exit;
}
if ((int)$comment['user_id'] !== $userId) {
    echo json_encode(['success' => false, 'message' => 'You can only delete your own comments']); exit;
}

$pdo->prepare("DELETE FROM comments WHERE comment_id = ?")->execute([$commentId]);

// Return updated count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE target_type = ? AND target_id = ?");
$stmt->execute([$comment['target_type'], $comment['target_id']]);
$totalCount = (int) $stmt->fetchColumn();

echo json_encode([
    'success'     => true,
    'total_count' => $totalCount,
    'target_type' => $comment['target_type'],
    'target_id'   => $comment['target_id'],
]);
?>