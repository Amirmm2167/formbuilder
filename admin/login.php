<?php
require_once __DIR__ . '/../includes/db.php';

if (currentAdmin()) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $admin = dbRow('SELECT * FROM admin_users WHERE username=? OR email=?', [$username, $username]);
    if ($admin && password_verify($password, $admin['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $admin;
        dbUpdate('admin_users', ['last_login' => date('Y-m-d H:i:s')], 'id=?', [$admin['id']]);
        header('Location: index.php'); exit;
    } else {
        sleep(1);
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
    }
}
$csrf = csrfToken();
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>ورود — فرم‌ساز</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Vazirmatn',sans-serif;direction:rtl;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#1e1b4b 0%,#312e81 40%,#4338ca 100%);}
body::before{content:'';position:fixed;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");}
.login-wrap{position:relative;z-index:1;width:100%;max-width:440px;padding:20px;}
.login-card{background:rgba(255,255,255,0.97);border-radius:24px;padding:48px 40px;box-shadow:0 32px 80px rgba(0,0,0,0.35);}
.login-logo{text-align:center;margin-bottom:36px;}
.logo-icon{width:64px;height:64px;background:linear-gradient(135deg,#4f46e5,#6366f1);border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:1.8rem;margin:0 auto 14px;box-shadow:0 8px 24px rgba(79,70,229,0.35);}
.logo-title{font-size:1.5rem;font-weight:800;color:#1e1b4b;margin-bottom:4px;}
.logo-sub{font-size:0.82rem;color:#9ca3af;}
.field{margin-bottom:18px;}
.field label{display:block;font-size:0.82rem;font-weight:600;color:#374151;margin-bottom:7px;}
.field input{width:100%;padding:12px 14px;border:1.5px solid #e5e7eb;border-radius:10px;font-family:'Vazirmatn',sans-serif;font-size:0.9rem;color:#1f2937;outline:none;transition:all 0.2s;background:#f9fafb;direction:rtl;}
.field input:focus{border-color:#4f46e5;background:#fff;box-shadow:0 0 0 3px rgba(79,70,229,0.10);}
.error-box{background:#fef2f2;border:1px solid #fecaca;color:#dc2626;border-radius:10px;padding:11px 14px;font-size:0.83rem;margin-bottom:18px;display:flex;align-items:center;gap:8px;}
.btn-login{width:100%;background:linear-gradient(135deg,#4f46e5,#6366f1);color:white;border:none;border-radius:10px;padding:13px;font-family:'Vazirmatn',sans-serif;font-size:0.95rem;font-weight:700;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 14px rgba(79,70,229,0.35);}
.btn-login:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(79,70,229,0.45);}
.login-footer{text-align:center;margin-top:24px;font-size:0.75rem;color:#9ca3af;}
</style>
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-logo">
      <div class="logo-icon">📋</div>
      <div class="logo-title">فرم‌ساز پیشرفته</div>
      <div class="logo-sub">پنل مدیریت — ورود به حساب کاربری</div>
    </div>
    <?php if ($error): ?>
    <div class="error-box">⚠️ <?= clean($error) ?></div>
    <?php endif; ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <div class="field">
        <label>نام کاربری یا ایمیل</label>
        <input type="text" name="username" autocomplete="username" required value="<?= clean($_POST['username'] ?? '') ?>">
      </div>
      <div class="field">
        <label>رمز عبور</label>
        <input type="password" name="password" autocomplete="current-password" required>
      </div>
      <button type="submit" class="btn-login">ورود به پنل →</button>
    </form>
    <div class="login-footer">نسخه ۱.۰ — فرم‌ساز پیشرفته</div>
  </div>
</div>
</body>
</html>
