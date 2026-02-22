<?php
require_once __DIR__ . '/../includes/config.php';
session_start();
session_destroy();
header('Location: ' . APP_URL . '/admin/login.php');
exit;
