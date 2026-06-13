<?php
include_once '../../config/session.php';
include_once '../../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../../public/login.php'); exit;
}

$userId = (int) ($_POST['user_id'] ?? 0);

if ($userId) {
    $pdo->prepare("DELETE FROM rsvp  WHERE user_id = ?")->execute([$userId]);
    $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$userId]);
}

header('Location: ../../public/admin.php?tab=users&success=deleted'); exit;