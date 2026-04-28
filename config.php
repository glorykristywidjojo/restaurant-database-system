<?php
session_start();

$db = new mysqli('localhost', 'root', '', 'restaurant_db');

if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function currentUser() {
    return [
        'id'   => $_SESSION['user_id']   ?? null,
        'name' => $_SESSION['user_name'] ?? 'Guest',
        'role' => $_SESSION['user_role'] ?? 'staff',
    ];
}