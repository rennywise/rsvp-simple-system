<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$workspace_name = trim($_POST['name']        ?? '');
$description    = trim($_POST['description'] ?? '');
$first_name     = trim($_POST['first_name']  ?? '');
$middle_name    = trim($_POST['middle_name'] ?? '');
$last_name      = trim($_POST['last_name']   ?? '');
$email          = trim($_POST['email']       ?? '');
$event_date     = trim($_POST['event_date']  ?? '');
$event_time     = trim($_POST['event_time']  ?? '');
$location       = trim($_POST['location']    ?? '');

if (empty($workspace_name) || empty($first_name) || empty($last_name) || empty($email)) {
    echo json_encode(['success' => false, 'message' => 'All required fields must be filled']);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Create organizer user
    $full_name       = trim($first_name . ' ' . $middle_name . ' ' . $last_name);
    $random_password = substr(str_shuffle(
        'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'
    ), 0, 12);
    $hashed_password = password_hash($random_password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        INSERT INTO users (name, email, password, role)
        VALUES (?, ?, ?, 'organizer')
    ");
    $stmt->execute([$full_name, $email, $hashed_password]);
    $organizer_id = $pdo->lastInsertId();

    // 2. Create workspace (event_id filled after event insert)
    $stmt = $pdo->prepare("
        INSERT INTO workspaces (name, description, created_by)
        VALUES (?, ?, ?)
    ");
    $stmt->execute([$workspace_name, $description, $_SESSION['user_id']]);
    $workspace_id = $pdo->lastInsertId();

    // 3. Create linked event using workspace name as title
    $event_id = null;
    if ($event_date && $event_time && $location) {
        $stmt = $pdo->prepare("
            INSERT INTO events
                (title, description, date, time, location,
                 max_attendees, status, workspace_id, created_by)
            VALUES (?, ?, ?, ?, ?, 100, 'upcoming', ?, ?)
        ");
        $stmt->execute([
            $workspace_name,
            $description,
            $event_date,
            $event_time,
            $location,
            $workspace_id,
            $_SESSION['user_id']
        ]);
        $event_id = $pdo->lastInsertId();

        // 4. Link event back to workspace
        $stmt = $pdo->prepare("
            UPDATE workspaces SET event_id = ? WHERE workspace_id = ?
        ");
        $stmt->execute([$event_id, $workspace_id]);
    }

    // 5. Link organizer to workspace
    $stmt = $pdo->prepare("
        INSERT INTO workspace_members (workspace_id, user_id, role)
        VALUES (?, ?, 'organizer')
    ");
    $stmt->execute([$workspace_id, $organizer_id]);

    $pdo->commit();

    echo json_encode([
        'success'      => true,
        'message'      => 'Workspace created successfully!',
        'workspace_id' => $workspace_id,
        'organizer'    => [
            'name'     => $full_name,
            'email'    => $email,
            'password' => $random_password
        ]
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>