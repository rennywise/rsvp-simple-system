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
$title        = trim($_POST['title'] ?? '');
$content      = trim($_POST['content'] ?? '');
$image_url    = null;

if (!$workspace_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid workspace']);
    exit;
}

// Require at least content or an image
$has_content = !empty($content);
$has_image   = !empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK;

if (!$has_content && !$has_image) {
    echo json_encode(['success' => false, 'message' => 'Please provide content or upload an image.']);
    exit;
}

// Verify organizer owns workspace
$stmt = $pdo->prepare("SELECT 1 FROM workspace_members WHERE workspace_id = ? AND user_id = ? AND role = 'organizer'");
$stmt->execute([$workspace_id, $_SESSION['user_id']]);
if (!$stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

// Handle file upload
if ($has_image) {
    $file      = $_FILES['image'];
    $allowed   = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_size  = 5 * 1024 * 1024; // 5MB

    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
    $mime     = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF, WEBP allowed.']);
        exit;
    }
    if ($file['size'] > $max_size) {
        echo json_encode(['success' => false, 'message' => 'File too large. Max 5MB.']);
        exit;
    }

    $upload_dir = __DIR__ . '/../../assets/uploads/announcements/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $ext       = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename  = uniqid('ann_', true) . '.' . strtolower($ext);
    $dest      = $upload_dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        echo json_encode(['success' => false, 'message' => 'Failed to save image.']);
        exit;
    }

    $image_url = '/RSVP/assets/uploads/announcements/' . $filename;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO announcements (workspace_id, posted_by, title, content, image_url)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $workspace_id,
        $_SESSION['user_id'],
        $title ?: null,
        $content ?: null,
        $image_url
    ]);

    echo json_encode(['success' => true, 'message' => 'Announcement posted successfully.']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>