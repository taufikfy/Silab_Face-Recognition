<?php
require_once __DIR__ . '/../includes/functions.php';
ensureSessionStarted();
session_unset();
session_destroy();
header("Location: ../pages/login.php");
exit;
