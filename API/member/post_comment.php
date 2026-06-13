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

$userId     = (int) $_SESSION['user_id'];
$targetType = $_POST['target_type'] ?? '';
$targetId   = (int) ($_POST['target_id'] ?? 0);
$content    = trim($_POST['content'] ?? '');

if (!in_array($targetType, ['announcement','gallery_photo']) || !$targetId || strlen($content) < 1) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']); exit;
}
if (strlen($content) > 1000) {
    echo json_encode(['success' => false, 'message' => 'Comment too long (max 1000 chars)']); exit;
}

$stmt = $pdo->prepare("INSERT INTO comments (user_id, target_type, target_id, content) VALUES (?,?,?,?)");
$stmt->execute([$userId, $targetType, $targetId, $content]);
$commentId = $pdo->lastInsertId();

// Fetch the new comment with user info
$stmt = $pdo->prepare("
    SELECT c.comment_id, c.content, c.created_at,
           u.name AS user_name, u.user_id,
           LEFT(u.name, 1) AS avatar_letter
    FROM comments c
    JOIN users u ON u.user_id = c.user_id
    WHERE c.comment_id = ?
");
$stmt->execute([$commentId]);
$comment = $stmt->fetch(PDO::FETCH_ASSOC);

// Total count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE target_type=? AND target_id=?");
$stmt->execute([$targetType, $targetId]);
$totalCount = (int) $stmt->fetchColumn();

echo json_encode(['success' => true, 'comment' => $comment, 'total_count' => $totalCount]);
?>