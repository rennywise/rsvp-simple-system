<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
}

$targetType = $_GET['target_type'] ?? '';
$targetId   = (int) ($_GET['target_id'] ?? 0);

if (!in_array($targetType, ['announcement','gallery_photo']) || !$targetId) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']); exit;
}

$stmt = $pdo->prepare("
    SELECT c.comment_id, c.content, c.created_at,
           u.name AS user_name, u.user_id,
           LEFT(u.name, 1) AS avatar_letter
    FROM comments c
    JOIN users u ON u.user_id = c.user_id
    WHERE c.target_type = ? AND c.target_id = ?
    ORDER BY c.created_at ASC
");
$stmt->execute([$targetType, $targetId]);
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(['success' => true, 'comments' => $comments, 'count' => count($comments)]);
?>