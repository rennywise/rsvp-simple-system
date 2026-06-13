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

$workspace_id = (int) ($_POST['workspace_id'] ?? 0);
$caption      = trim($_POST['caption'] ?? '');

if (!$workspace_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid workspace']);
    exit;
}

// Verify organizer owns workspace
$stmt = $pdo->prepare("SELECT 1 FROM workspace_members WHERE workspace_id = ? AND user_id = ? AND role = 'organizer'");
$stmt->execute([$workspace_id, $_SESSION['user_id']]);
if (!$stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

if (empty($_FILES['image']['name']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No image uploaded.']);
    exit;
}

$file    = $_FILES['image'];
$allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$finfo   = finfo_open(FILEINFO_MIME_TYPE);
$mime    = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime, $allowed)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type.']);
    exit;
}
if ($file['size'] > 5 * 1024 * 1024) {
    echo json_encode(['success' => false, 'message' => 'Max file size is 5MB.']);
    exit;
}

$upload_dir = __DIR__ . '/../../assets/uploads/gallery/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

$ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$filename = uniqid('gal_', true) . '.' . $ext;
$dest     = $upload_dir . $filename;

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    echo json_encode(['success' => false, 'message' => 'Failed to save image.']);
    exit;
}

$image_url = '/RSVP/assets/uploads/gallery/' . $filename;

try {
    $stmt = $pdo->prepare("
        INSERT INTO gallery_photos (workspace_id, uploaded_by, image_url, caption)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$workspace_id, $_SESSION['user_id'], $image_url, $caption ?: null]);
    echo json_encode(['success' => true, 'message' => 'Photo uploaded.']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>