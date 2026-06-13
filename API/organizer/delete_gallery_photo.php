<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$photo_id    = (int) ($_POST['photo_id'] ?? 0);
$workspace_id = (int) ($_POST['workspace_id'] ?? 0);

if (!$photo_id || !$workspace_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// Confirm the photo belongs to this workspace and organizer has access
$stmt = $pdo->prepare("
    SELECT gp.image_url FROM gallery_photos gp
    JOIN workspace_members wm ON wm.workspace_id = gp.workspace_id
    WHERE gp.photo_id = ? AND gp.workspace_id = ? AND wm.user_id = ? AND wm.role = 'organizer'
");
$stmt->execute([$photo_id, $workspace_id, $_SESSION['user_id']]);
$photo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$photo) {
    echo json_encode(['success' => false, 'message' => 'Not found or access denied']);
    exit;
}

// Delete the file from disk
$file_path = $_SERVER['DOCUMENT_ROOT'] . $photo['image_url'];
if (file_exists($file_path)) @unlink($file_path);

$stmt = $pdo->prepare("DELETE FROM gallery_photos WHERE photo_id = ?");
$stmt->execute([$photo_id]);

echo json_encode(['success' => true]);
?>