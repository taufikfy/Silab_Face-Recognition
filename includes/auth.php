<?php
require_once __DIR__ . '/functions.php';
ensureSessionStarted();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: ../pages/login.php");
    exit;
}
