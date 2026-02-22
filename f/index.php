<?php
// f/index.php — Routes /f/{slug} to public form renderer
require_once __DIR__ . '/../includes/db.php';
$uri  = $_SERVER['REQUEST_URI'];
$slug = trim(parse_url($uri, PHP_URL_PATH), '/');
$slug = preg_replace('#^f/#', '', $slug);
$slug = preg_replace('#[^a-zA-Z0-9\-_\x{0600}-\x{06FF}]#u', '', $slug);
if (!$slug) { http_response_code(404); die('آدرس نامعتبر است.'); }
$_GET['slug'] = $slug;
require __DIR__ . '/../public/form.php';
