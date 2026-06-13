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
$emoji      = $_POST['emoji'] ?? '❤️';

$allowed = ['❤️','👍','😮','😂'];
if (!in_array($targetType, ['announcement','gallery_photo']) || !$targetId || !in_array($emoji, $allowed)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']); exit;
}

// Check if user already reacted
$stmt = $pdo->prepare("SELECT reaction_id, emoji FROM reactions WHERE user_id=? AND target_type=? AND target_id=?");
$stmt->execute([$userId, $targetType, $targetId]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existing) {
    if ($existing['emoji'] === $emoji) {
        // Same emoji → remove (toggle off)
        $pdo->prepare("DELETE FROM reactions WHERE reaction_id=?")->execute([$existing['reaction_id']]);
        $action = 'removed';
    } else {
        // Different emoji → update
        $pdo->prepare("UPDATE reactions SET emoji=?, created_at=NOW() WHERE reaction_id=?")->execute([$emoji, $existing['reaction_id']]);
        $action = 'updated';
    }
} else {
    $pdo->prepare("INSERT INTO reactions (user_id, target_type, target_id, emoji) VALUES (?,?,?,?)")->execute([$userId, $targetType, $targetId, $emoji]);
    $action = 'added';
}

// Get updated counts per emoji
$stmt = $pdo->prepare("SELECT emoji, COUNT(*) AS cnt FROM reactions WHERE target_type=? AND target_id=? GROUP BY emoji");
$stmt->execute([$targetType, $targetId]);
$counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Get user's current reaction
$stmt = $pdo->prepare("SELECT emoji FROM reactions WHERE user_id=? AND target_type=? AND target_id=?");
$stmt->execute([$userId, $targetType, $targetId]);
$userEmoji = $stmt->fetchColumn() ?: null;

echo json_encode([
    'success'    => true,
    'action'     => $action,
    'counts'     => $counts,
    'user_emoji' => $userEmoji,
]);
?>