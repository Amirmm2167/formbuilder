<?php
$pageTitle  = 'داشبورد';
$pageActive = 'dashboard';
require '_layout.php';
require_once __DIR__ . '/../includes/db.php';
$admin = currentAdmin();

// Stats
$totalForms     = dbRow('SELECT COUNT(*) c FROM forms WHERE admin_id=?', [$admin['id']])['c'] ?? 0;
$activeForms    = dbRow('SELECT COUNT(*) c FROM forms WHERE admin_id=? AND status="active"', [$admin['id']])['c'] ?? 0;
$totalResponses = dbRow('SELECT COUNT(*) c FROM responses r JOIN forms f ON r.form_id=f.id WHERE f.admin_id=? AND r.status="complete"', [$admin['id']])['c'] ?? 0;
$pendingAppr    = dbRow('SELECT COUNT(*) c FROM responses r JOIN forms f ON r.form_id=f.id WHERE f.admin_id=? AND r.status="pending_approval"', [$admin['id']])['c'] ?? 0;

// Recent forms
$recentForms = dbAll('SELECT f.*, (SELECT COUNT(*) FROM responses r WHERE r.form_id=f.id AND r.status IN ("complete","approved","pending_approval")) AS resp_count FROM forms f WHERE f.admin_id=? ORDER BY f.updated_at DESC LIMIT 6', [$admin['id']]);

// Recent responses
$recentResponses = dbAll('SELECT r.*, f.title form_title, f.slug form_slug FROM responses r JOIN forms f ON r.form_id=f.id WHERE f.admin_id=? AND r.status != "partial" ORDER BY r.completed_at DESC LIMIT 8', [$admin['id']]);

// Responses over last 7 days
$chart7 = dbAll('SELECT DATE(completed_at) d, COUNT(*) c FROM responses r JOIN forms f ON r.form_id=f.id WHERE f.admin_id=? AND completed_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) GROUP BY DATE(completed_at) ORDER BY d', [$admin['id']]);
?>

<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon purple">📋</div>
    <div><div class="stat-num"><?= $totalForms ?></div><div class="stat-label">کل فرم‌ها</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green">✅</div>
    <div><div class="stat-num"><?= $activeForms ?></div><div class="stat-label">فرم‌های فعال</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon amber">📥</div>
    <div><div class="stat-num"><?= $totalResponses ?></div><div class="stat-label">کل پاسخ‌ها</div></div>
  </div>
  <div class="stat-card">
    <div class="stat-icon red">⏳</div>
    <div><div class="stat-num"><?= $pendingAppr ?></div><div class="stat-label">در انتظار تأیید</div></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;margin-bottom:24px">

  <!-- Chart -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">پاسخ‌های ۷ روز اخیر</div>
    </div>
    <div class="card-body" style="padding:20px">
      <div style="height:200px;position:relative">
        <canvas id="weekChart"></canvas>
      </div>
    </div>
  </div>

  <!-- Quick actions -->
  <div class="card">
    <div class="card-header"><div class="card-title">دسترسی سریع</div></div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:10px">
      <a href="forms.php?action=new" class="btn btn-primary w-full">+ ایجاد فرم جدید</a>
      <a href="forms.php?action=new&type=survey" class="btn btn-ghost w-full">📊 نظرسنجی جدید</a>
      <a href="forms.php?action=new&type=quiz" class="btn btn-ghost w-full">🧠 آزمون جدید</a>
      <a href="templates.php" class="btn btn-ghost w-full">🗂️ از قالب شروع کنید</a>
      <?php if ($pendingAppr > 0): ?>
      <a href="responses.php?filter=pending" class="btn btn-warning w-full">⏳ <?= $pendingAppr ?> پاسخ در انتظار تأیید</a>
      <?php endif; ?>
    </div>
  </div>

</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">

  <!-- Recent Forms -->
  <div class="card">
    <div class="card-header flex-between">
      <div class="card-title">فرم‌های اخیر</div>
      <a href="forms.php" class="btn btn-ghost btn-sm">مشاهده همه</a>
    </div>
    <div style="overflow:hidden">
    <?php if (empty($recentForms)): ?>
      <div class="table-empty">هنوز فرمی ایجاد نشده.</div>
    <?php else: foreach ($recentForms as $f): ?>
      <div style="padding:12px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px">
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:0.875rem" class="truncate"><?= clean($f['title']) ?></div>
          <div style="font-size:0.72rem;color:var(--text-muted);margin-top:2px"><?= clean($f['slug']) ?> · <?= $f['resp_count'] ?> پاسخ</div>
        </div>
        <?php
        $statusMap = ['draft'=>['gray','پیش‌نویس'],'active'=>['success','فعال'],'closed'=>['danger','بسته'],'archived'=>['warning','آرشیو']];
        [$sc,$sl] = $statusMap[$f['status']] ?? ['gray',$f['status']];
        ?>
        <span class="badge badge-<?= $sc ?>"><?= $sl ?></span>
        <a href="builder.php?id=<?= $f['id'] ?>" class="btn btn-ghost btn-sm">ویرایش</a>
      </div>
    <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- Recent Responses -->
  <div class="card">
    <div class="card-header flex-between">
      <div class="card-title">پاسخ‌های اخیر</div>
      <a href="responses.php" class="btn btn-ghost btn-sm">مشاهده همه</a>
    </div>
    <div style="overflow:hidden">
    <?php if (empty($recentResponses)): ?>
      <div class="table-empty">هنوز پاسخی ثبت نشده.</div>
    <?php else: foreach ($recentResponses as $r): ?>
      <div style="padding:11px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px">
        <div style="width:32px;height:32px;background:var(--primary-ghost);border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--primary);font-size:0.8rem;font-weight:700;flex-shrink:0">#<?= $r['id'] ?></div>
        <div style="flex:1;min-width:0">
          <div style="font-size:0.82rem;font-weight:600" class="truncate"><?= clean($r['form_title']) ?></div>
          <div style="font-size:0.7rem;color:var(--text-muted)"><?= $r['completed_at'] ?></div>
        </div>
        <?php
        $rsMap = ['complete'=>['success','تکمیل'],'pending_approval'=>['warning','در انتظار'],'approved'=>['success','تأیید'],'rejected'=>['danger','رد']];
        [$rc,$rl] = $rsMap[$r['status']] ?? ['gray',$r['status']];
        ?>
        <span class="badge badge-<?= $rc ?>"><?= $rl ?></span>
      </div>
    <?php endforeach; endif; ?>
    </div>
  </div>

</div>

<script>
(function(){
  const data7 = <?= json_encode($chart7, JSON_UNESCAPED_UNICODE) ?>;
  const labels = [], counts = [];
  for (let i = 6; i >= 0; i--) {
    const d = new Date(); d.setDate(d.getDate() - i);
    const key = d.toISOString().slice(0, 10);
    labels.push(key.slice(5));
    const row = data7.find(r => r.d === key);
    counts.push(row ? parseInt(row.c) : 0);
  }
  new Chart(document.getElementById('weekChart'), {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'پاسخ',
        data: counts,
        backgroundColor: 'rgba(79,70,229,0.7)',
        borderRadius: 6,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: 'rgba(0,0,0,0.05)' } },
        x: { grid: { display: false } }
      }
    }
  });
})();
</script>

<?php require '_layout_end.php'; ?>
