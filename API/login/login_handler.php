<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/itelectEXAM/config/session.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/itelectEXAM/config/db_connect.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    exit;
}

// Support both hashed and plain-text passwords
$passwordOk = password_verify($password, $user['password']) || $password === $user['password'];

if (!$passwordOk) {
    echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    exit;
}

// Set basic session data
$_SESSION['user_id'] = $user['user_id'];
$_SESSION['name']    = $user['name'] ?? 'User';
$_SESSION['email']   = $user['email'];
$_SESSION['role']    = $user['role'];

// === ORGANIZER SPECIFIC LOGIC ===
if ($user['role'] === 'organizer') {
    // Find the workspace this organizer belongs to
    $stmt = $pdo->prepare("
        SELECT wm.workspace_id, w.name as workspace_name 
        FROM workspace_members wm
        JOIN workspaces w ON w.workspace_id = wm.workspace_id
        WHERE wm.user_id = ? AND wm.role = 'organizer'
        LIMIT 1
    ");
    $stmt->execute([$user['user_id']]);
    $workspace = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($workspace) {
        $_SESSION['workspace_id']   = $workspace['workspace_id'];
        $_SESSION['workspace_name'] = $workspace['workspace_name'];
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Welcome back, ' . htmlspecialchars($_SESSION['name']) . '!',
    'role'    => $user['role']
]);
?>