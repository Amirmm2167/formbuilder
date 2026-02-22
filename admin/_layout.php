<?php
// admin/_layout.php — Shared admin layout
// Include at top of each admin page: require '_layout.php';
// Set $pageTitle, $pageActive before including

require_once __DIR__ . '/../includes/db.php';
$admin = requireAdmin();
$theme = $admin['theme'] ?? 'light';
?><!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($pageTitle ?? 'پنل مدیریت') ?> — فرم‌ساز</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/main.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" defer></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js" defer></script>
<script src="<?= APP_URL ?>/assets/js/admin.js" defer></script>
</head>
<body>
<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
      <div class="logo-icon">📋</div>
      <div>
        <div class="logo-text">فرم‌ساز پیشرفته</div>
        <div class="logo-sub">پنل مدیریت</div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section">منوی اصلی</div>
      <a class="nav-item <?= ($pageActive??'')==='dashboard' ?'active':'' ?>" href="<?= APP_URL ?>/admin/index.php">
        <span class="nav-icon">🏠</span> داشبورد
      </a>
      <a class="nav-item <?= ($pageActive??'')==='forms' ?'active':'' ?>" href="<?= APP_URL ?>/admin/forms.php">
        <span class="nav-icon">📋</span> فرم‌ها و نظرسنجی‌ها
        <?php
        $fc = dbRow('SELECT COUNT(*) c FROM forms WHERE admin_id=? AND status="active"', [$admin['id']]);
        if (($fc['c']??0) > 0): ?>
        <span class="nav-badge"><?= $fc['c'] ?></span>
        <?php endif; ?>
      </a>
      <a class="nav-item <?= ($pageActive??'')==='templates' ?'active':'' ?>" href="<?= APP_URL ?>/admin/templates.php">
        <span class="nav-icon">🗂️</span> قالب‌ها
      </a>

      <div class="nav-section">مدیریت</div>
      <a class="nav-item <?= ($pageActive??'')==='responses' ?'active':'' ?>" href="<?= APP_URL ?>/admin/responses.php">
        <span class="nav-icon">📥</span> پاسخ‌ها
        <?php
        $pending = dbRow('SELECT COUNT(*) c FROM responses r JOIN forms f ON r.form_id=f.id WHERE f.admin_id=? AND r.status="pending_approval"', [$admin['id']]);
        if (($pending['c']??0) > 0): ?>
        <span class="nav-badge"><?= $pending['c'] ?></span>
        <?php endif; ?>
      </a>
      <a class="nav-item <?= ($pageActive??'')==='spam' ?'active':'' ?>" href="<?= APP_URL ?>/admin/spam.php">
        <span class="nav-icon">🚫</span> مدیریت اسپم
      </a>

      <?php if ($admin['role'] === 'superadmin'): ?>
      <div class="nav-section">سیستم</div>
      <a class="nav-item <?= ($pageActive??'')==='users' ?'active':'' ?>" href="<?= APP_URL ?>/admin/users.php">
        <span class="nav-icon">👥</span> کاربران ادمین
      </a>
      <?php endif; ?>

      <div class="nav-section">حساب</div>
      <a class="nav-item <?= ($pageActive??'')==='settings' ?'active':'' ?>" href="<?= APP_URL ?>/admin/settings.php">
        <span class="nav-icon">⚙️</span> تنظیمات
      </a>
    </nav>

    <div class="sidebar-footer">
      <div class="admin-avatar-row">
        <div class="admin-avatar"><?= mb_substr($admin['name'], 0, 1) ?></div>
        <div class="admin-info">
          <div class="admin-name"><?= clean($admin['name']) ?></div>
          <div class="admin-role"><?= $admin['role'] === 'superadmin' ? 'مدیر ارشد' : 'ادمین' ?></div>
        </div>
        <a href="<?= APP_URL ?>/admin/logout.php" data-tip="خروج" style="margin-right:auto;color:rgba(255,255,255,0.5);font-size:1.1rem;">⏏</a>
      </div>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">
    <!-- TOPBAR -->
    <header class="topbar">
      <div class="flex gap-12" style="align-items:center">
        <button class="btn-icon btn-ghost" id="sidebarToggle" style="display:none">☰</button>
        <div>
          <div class="topbar-title"><?= htmlspecialchars($pageTitle ?? '') ?></div>
        </div>
      </div>
      <div class="topbar-actions">
        <!-- Theme toggle -->
        <button class="btn btn-ghost btn-icon" id="themeToggle" data-tip="تغییر تم"
                onclick="toggleTheme()" title="تغییر تم">
          <?= $theme === 'dark' ? '☀️' : '🌙' ?>
        </button>
        <a href="<?= APP_URL ?>/admin/forms.php?action=new" class="btn btn-primary btn-sm">
          + فرم جدید
        </a>
      </div>
    </header>

    <!-- PAGE CONTENT injected here -->
    <main class="page-content">
