<?php
require_once __DIR__ . '/../includes/db.php';
$admin = currentAdmin();
if ($admin) {
    $theme = in_array($_GET['theme'] ?? '', ['light','dark']) ? $_GET['theme'] : 'light';
    dbUpdate('admin_users', ['theme' => $theme], 'id=?', [$admin['id']]);
    $_SESSION['admin']['theme'] = $theme;
}
http_response_code(204);
