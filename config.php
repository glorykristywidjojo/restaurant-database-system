<?php
session_start();

$db = new mysqli('localhost', 'root', '', 'restaurant_db');

if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}

// Redirect to login if not logged in
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Admin only — redirects staff to cashier page
function requireAdmin() {
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== 'admin') {
        header('Location: cashier.php');
        exit;
    }
}

// Staff or Admin — redirects guests to login
function requireStaff() {
    requireLogin();
    if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
        header('Location: login.php');
        exit;
    }
}

// Check if current user is admin (returns true/false)
function isAdmin() {
    return ($_SESSION['user_role'] ?? '') === 'admin';
}

// Check if current user is staff or admin (returns true/false)
function isStaff() {
    return in_array($_SESSION['user_role'] ?? '', ['admin', 'staff']);
}

// Get current logged-in user data
function currentUser() {
    return [
        'id'   => $_SESSION['user_id']   ?? null,
        'name' => $_SESSION['user_name'] ?? 'Guest',
        'role' => $_SESSION['user_role'] ?? 'staff',
    ];
}