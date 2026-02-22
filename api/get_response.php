<?php
// api/get_response.php
require_once __DIR__ . '/../includes/db.php';
$admin = requireAdmin();
$rid   = (int)($_GET['id'] ?? 0);
$fid   = (int)($_GET['form_id'] ?? 0);

// Verify ownership
$form = dbRow('SELECT id FROM forms WHERE id=? AND admin_id=?', [$fid, $admin['id']]);
if (!$form) jsonError('دسترسی ممنوع.', 403);

$resp = dbRow('SELECT * FROM responses WHERE id=? AND form_id=?', [$rid, $fid]);
if (!$resp) jsonError('پاسخ یافت نشد.', 404);

$answers = dbAll(
    'SELECT a.*, q.title question_title, q.type FROM answers a JOIN questions q ON a.question_id=q.id WHERE a.response_id=? ORDER BY q.page, q.sort_order',
    [$rid]
);

jsonOk(['response' => $resp, 'answers' => $answers]);
