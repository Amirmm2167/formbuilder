<?php
$pageTitle  = 'نتایج فرم';
$pageActive = 'forms';
require '_layout.php';
$admin  = currentAdmin();
$formId = (int)($_GET['id'] ?? 0);
$form   = $formId ? dbRow('SELECT * FROM forms WHERE id=? AND admin_id=?', [$formId, $admin['id']]) : null;
if (!$form) { header('Location: forms.php'); exit; }

// Export CSV
if (isset($_GET['export'])) {
    $responses  = dbAll('SELECT * FROM responses WHERE form_id=? AND status != ? ORDER BY completed_at DESC', [$formId, 'partial']);
    $questions  = getFormQuestions($formId);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="responses_' . $form['slug'] . '_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    $headers = ['ردیف', 'UUID', 'وضعیت', 'IP', 'تاریخ'];
    foreach ($questions as $q) if (!in_array($q['type'],['section_break','statement','page_break'])) $headers[] = $q['title'];
    fputcsv($out, $headers);
    foreach ($responses as $i => $r) {
        $row = [$i+1, $r['uuid'], $r['status'], $r['ip_address'], $r['completed_at']];
        $answers = dbAll('SELECT a.*, q.type FROM answers a JOIN questions q ON a.question_id=q.id WHERE a.response_id=?', [$r['id']]);
        $ansMap = [];
        foreach ($answers as $a) $ansMap[$a['question_id']] = $a['value'];
        foreach ($questions as $q) {
            if (!in_array($q['type'],['section_break','statement','page_break'])) {
                $row[] = $ansMap[$q['id']] ?? '';
            }
        }
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// Approval actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAjax()) {
    csrfCheck();
    $action = $_POST['action'] ?? '';
    if ($action === 'approve') {
        $rid = (int)$_POST['rid'];
        dbUpdate('responses', ['status'=>'approved','reviewed_by'=>$admin['id'],'reviewed_at'=>date('Y-m-d H:i:s')], 'id=? AND form_id=?', [$rid,$formId]);
        jsonOk();
    }
    if ($action === 'reject') {
        $rid = (int)$_POST['rid'];
        dbUpdate('responses', ['status'=>'rejected','reviewed_by'=>$admin['id'],'reviewed_at'=>date('Y-m-d H:i:s'),'review_note'=>clean($_POST['note']??'')], 'id=? AND form_id=?', [$rid,$formId]);
        jsonOk();
    }
    if ($action === 'bulk_delete') {
        $ids = array_map('intval', $_POST['ids'] ?? []);
        if ($ids) dbq('DELETE FROM responses WHERE form_id=? AND id IN (' . implode(',', $ids) . ')', [$formId]);
        jsonOk();
    }
    exit;
}

$questions   = getFormQuestions($formId);
$filterStatus= $_GET['status'] ?? '';
$page        = max(1, (int)($_GET['page'] ?? 1));
$perPage     = 20;

$whereExtra = $filterStatus ? " AND r.status='$filterStatus'" : '';
$totalResp  = dbRow("SELECT COUNT(*) c FROM responses r WHERE r.form_id=? AND r.status != 'partial'$whereExtra", [$formId])['c'] ?? 0;
$completeCount = dbRow("SELECT COUNT(*) c FROM responses WHERE form_id=? AND status='complete'", [$formId])['c'] ?? 0;
$partialCount  = dbRow("SELECT COUNT(*) c FROM responses WHERE form_id=? AND status='partial'", [$formId])['c'] ?? 0;
$pendingCount  = dbRow("SELECT COUNT(*) c FROM responses WHERE form_id=? AND status='pending_approval'", [$formId])['c'] ?? 0;
$completionRate = ($totalResp + $partialCount) > 0 ? round($completeCount / ($totalResp + $partialCount) * 100) : 0;

$offset = ($page - 1) * $perPage;
$responses = dbAll("SELECT * FROM responses r WHERE r.form_id=? AND r.status != 'partial'$whereExtra ORDER BY r.completed_at DESC LIMIT $perPage OFFSET $offset", [$formId]);
$totalPages = (int)ceil($totalResp / $perPage);

// Build chart data per question
$chartData = [];
foreach ($questions as $q) {
    if (in_array($q['type'],['radio','checkbox','dropdown','likert','rating','linear_scale'])) {
        $answers = dbAll('SELECT a.value, COUNT(*) cnt FROM answers a JOIN responses r ON a.response_id=r.id WHERE a.question_id=? AND r.status != ? GROUP BY a.value', [$q['id'],'partial']);
        $chartData[$q['id']] = $answers;
    }
}
?>

<div class="page-header">
  <div>
    <div class="page-title">📊 <?= clean($form['title']) ?></div>
    <div class="page-sub">نتایج و تحلیل پاسخ‌ها</div>
  </div>
  <div style="display:flex;gap:8px">
    <a href="?id=<?= $formId ?>&export=1" class="btn btn-ghost btn-sm">⬇ خروجی CSV</a>
    <a href="builder.php?id=<?= $formId ?>" class="btn btn-primary btn-sm">✏️ ویرایش فرم</a>
  </div>
</div>

<!-- Stats -->
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr)">
  <div class="stat-card"><div class="stat-icon purple">📥</div><div><div class="stat-num"><?= $totalResp ?></div><div class="stat-label">کل پاسخ‌ها</div></div></div>
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-num"><?= $completionRate ?>%</div><div class="stat-label">نرخ تکمیل</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏳</div><div><div class="stat-num"><?= $pendingCount ?></div><div class="stat-label">در انتظار تأیید</div></div></div>
  <div class="stat-card"><div class="stat-icon red">✏️</div><div><div class="stat-num"><?= $partialCount ?></div><div class="stat-label">ناقص</div></div></div>
</div>

<!-- Tabs -->
<div class="tabs">
  <div class="tab-item active" onclick="switchTab('charts')">📊 نمودارها</div>
  <div class="tab-item" onclick="switchTab('responses')">📋 پاسخ‌ها</div>
  <?php if ($form['approval_required']): ?>
  <div class="tab-item" onclick="switchTab('approval')">⏳ تأیید <span class="badge badge-warning"><?= $pendingCount ?></span></div>
  <?php endif; ?>
</div>

<!-- CHARTS TAB -->
<div id="tab_charts" class="tab-pane active">
  <?php if (empty($chartData)): ?>
  <div class="empty-state"><div class="empty-icon">📊</div><h3>هنوز داده‌ای برای نمایش وجود ندارد</h3></div>
  <?php else: ?>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
    <?php foreach ($questions as $q):
      if (!isset($chartData[$q['id']])) continue;
      $cd = $chartData[$q['id']];
      $labels = array_column($cd, 'value');
      $values = array_map('intval', array_column($cd, 'cnt'));
      $cJson  = json_encode(['labels'=>$labels,'values'=>$values], JSON_UNESCAPED_UNICODE);
    ?>
    <div class="chart-card">
      <div class="chart-card-header">
        <div class="chart-card-title"><?= clean($q['title']) ?></div>
        <div style="display:flex;gap:4px;align-items:center">
          <div class="chart-type-switcher">
            <button class="chart-switch-btn active" onclick="switchChart(<?= $q['id'] ?>,'bar',this)">Bar</button>
            <button class="chart-switch-btn" onclick="switchChart(<?= $q['id'] ?>,'pie',this)">Pie</button>
            <button class="chart-switch-btn" onclick="switchChart(<?= $q['id'] ?>,'doughnut',this)">Donut</button>
          </div>
          <button onclick="exportChart(<?= $q['id'] ?>)" class="btn btn-ghost btn-sm" title="خروجی تصویر">⬇</button>
        </div>
      </div>
      <div class="chart-container"><canvas id="chart_<?= $q['id'] ?>" data-info='<?= $cJson ?>'></canvas></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- RESPONSES TAB -->
<div id="tab_responses" class="tab-pane">
  <!-- Filter bar -->
  <div style="display:flex;gap:10px;align-items:center;margin-bottom:16px;flex-wrap:wrap">
    <select class="form-control" style="width:160px" onchange="window.location='?id=<?= $formId ?>&status='+this.value">
      <option value="" <?= !$filterStatus?'selected':'' ?>>همه وضعیت‌ها</option>
      <option value="complete" <?= $filterStatus==='complete'?'selected':'' ?>>تکمیل‌شده</option>
      <option value="approved" <?= $filterStatus==='approved'?'selected':'' ?>>تأییدشده</option>
      <option value="rejected" <?= $filterStatus==='rejected'?'selected':'' ?>>ردشده</option>
      <option value="pending_approval" <?= $filterStatus==='pending_approval'?'selected':'' ?>>در انتظار</option>
    </select>
    <span style="font-size:0.82rem;color:var(--text-muted)"><?= $totalResp ?> پاسخ</span>
    <button onclick="bulkDelete()" class="btn btn-danger btn-sm" style="margin-right:auto" id="bulkDelBtn" disabled>🗑 حذف انتخاب‌شده‌ها</button>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><input type="checkbox" id="checkAll" onchange="toggleAll(this)"></th>
          <th>#</th>
          <th>UUID</th>
          <th>وضعیت</th>
          <th>IP</th>
          <th>تاریخ</th>
          <th>عملیات</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($responses)): ?>
        <tr><td colspan="7" class="table-empty">هنوز پاسخی ثبت نشده.</td></tr>
        <?php else: foreach ($responses as $i => $r):
          $sm = ['complete'=>['success','تکمیل'],'pending_approval'=>['warning','در انتظار'],'approved'=>['success','تأیید'],'rejected'=>['danger','رد'],'partial'=>['gray','ناقص']];
          [$sc,$sl] = $sm[$r['status']] ?? ['gray',$r['status']];
        ?>
        <tr>
          <td><input type="checkbox" class="resp-check" value="<?= $r['id'] ?>" onchange="updateBulkBtn()"></td>
          <td><?= $offset + $i + 1 ?></td>
          <td style="font-size:0.72rem;font-family:monospace"><?= substr($r['uuid'],0,12) ?>...</td>
          <td><span class="badge badge-<?= $sc ?>"><?= $sl ?></span></td>
          <td style="font-size:0.78rem"><?= $r['ip_address'] ?></td>
          <td style="font-size:0.75rem;white-space:nowrap"><?= $r['completed_at'] ?></td>
          <td>
            <button onclick="viewResponse(<?= $r['id'] ?>)" class="btn btn-ghost btn-sm">👁 مشاهده</button>
            <?php if ($r['status'] === 'pending_approval'): ?>
            <button onclick="approveResp(<?= $r['id'] ?>, this)" class="btn btn-success btn-sm">✓ تأیید</button>
            <button onclick="rejectResp(<?= $r['id'] ?>, this)" class="btn btn-danger btn-sm">✕ رد</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
    <a href="?id=<?= $formId ?>&page=<?= $p ?>&status=<?= urlencode($filterStatus) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- APPROVAL TAB -->
<?php if ($form['approval_required']): ?>
<div id="tab_approval" class="tab-pane">
  <?php $pendingResps = dbAll("SELECT * FROM responses WHERE form_id=? AND status='pending_approval' ORDER BY started_at DESC", [$formId]); ?>
  <?php if (empty($pendingResps)): ?>
  <div class="empty-state"><div class="empty-icon">✅</div><h3>هیچ پاسخ در انتظاری وجود ندارد</h3></div>
  <?php else: foreach ($pendingResps as $r): ?>
  <div class="card" style="margin-bottom:12px">
    <div class="card-header flex-between">
      <span style="font-size:0.82rem;font-family:monospace"><?= $r['uuid'] ?></span>
      <span style="font-size:0.75rem;color:var(--text-muted)"><?= $r['started_at'] ?></span>
    </div>
    <div class="card-footer" style="display:flex;gap:8px;justify-content:flex-end">
      <button onclick="viewResponse(<?= $r['id'] ?>)" class="btn btn-ghost btn-sm">👁 مشاهده</button>
      <button onclick="approveResp(<?= $r['id'] ?>, this)" class="btn btn-success btn-sm">✓ تأیید</button>
      <button onclick="rejectResp(<?= $r['id'] ?>, this)" class="btn btn-danger btn-sm">✕ رد</button>
    </div>
  </div>
  <?php endforeach; endif; ?>
</div>
<?php endif; ?>

<!-- Response Detail Modal -->
<div class="modal-overlay" id="responseModal">
  <div class="modal" style="max-width:640px">
    <div class="modal-header">
      <div class="modal-title">جزئیات پاسخ</div>
      <button class="modal-close" onclick="closeModal('responseModal')">✕</button>
    </div>
    <div class="modal-body" id="responseModalBody" style="min-height:200px"></div>
  </div>
</div>

<script>
const QUESTIONS = <?= json_encode(array_map(fn($q)=>['id'=>$q['id'],'title'=>$q['title'],'type'=>$q['type']], $questions), JSON_UNESCAPED_UNICODE) ?>;
const FORM_ID = <?= $formId ?>;
const CSRF = '<?= csrfToken() ?>';

// ─── TABS ─────────────────────────────────────────────────
function switchTab(name) {
  document.querySelectorAll('.tab-pane').forEach(p=>p.classList.remove('active'));
  document.querySelectorAll('.tab-item').forEach(t=>t.classList.remove('active'));
  document.getElementById('tab_'+name).classList.add('active');
  event.target.classList.add('active');
}

// ─── CHARTS ───────────────────────────────────────────────
const chartInstances = {};
const COLORS = ['#4f46e5','#10b981','#f59e0b','#ef4444','#3b82f6','#8b5cf6','#ec4899','#14b8a6'];

document.querySelectorAll('[id^="chart_"]').forEach(canvas => {
  const id = canvas.id.split('_')[1];
  const info = JSON.parse(canvas.dataset.info);
  chartInstances[id] = new Chart(canvas, {
    type: 'bar',
    data: {
      labels: info.labels,
      datasets: [{ data: info.values, backgroundColor: COLORS.slice(0, info.labels.length), borderRadius: 6, borderSkipped: false }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
  });
});

function switchChart(qId, type, btn) {
  btn.closest('.chart-type-switcher').querySelectorAll('.chart-switch-btn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  const c = chartInstances[qId];
  if (!c) return;
  c.config.type = type;
  if (['pie','doughnut'].includes(type)) {
    c.options.scales = {};
  } else {
    c.options.scales = { y: { beginAtZero: true, ticks: { stepSize: 1 } } };
  }
  c.update();
}

function exportChart(qId) {
  const canvas = document.getElementById('chart_' + qId);
  const link = document.createElement('a');
  link.download = 'chart_' + qId + '.png';
  link.href = canvas.toDataURL('image/png');
  link.click();
}

// ─── RESPONSES ────────────────────────────────────────────
function toggleAll(cb) {
  document.querySelectorAll('.resp-check').forEach(c => c.checked = cb.checked);
  updateBulkBtn();
}
function updateBulkBtn() {
  const n = document.querySelectorAll('.resp-check:checked').length;
  document.getElementById('bulkDelBtn').disabled = n === 0;
  document.getElementById('bulkDelBtn').textContent = '🗑 حذف ' + (n||'') + ' مورد';
}
function bulkDelete() {
  const ids = [...document.querySelectorAll('.resp-check:checked')].map(c=>c.value);
  if (!ids.length || !confirm('حذف ' + ids.length + ' پاسخ؟')) return;
  respPost({action:'bulk_delete', ids}).then(()=>location.reload());
}

async function viewResponse(rid) {
  document.getElementById('responseModal').classList.add('open');
  document.getElementById('responseModalBody').innerHTML = '<div style="text-align:center;padding:40px"><div class="spinner spinner-dark"></div></div>';
  const resp = await fetch('<?= APP_URL ?>/api/get_response.php?id=' + rid + '&form_id=' + FORM_ID);
  const data = await resp.json();
  let html = '';
  data.answers.forEach(a => {
    html += `<div style="padding:12px 0;border-bottom:1px solid var(--border)">
      <div style="font-size:0.75rem;color:var(--text-muted);margin-bottom:4px">${escHtml(a.question_title)}</div>
      <div style="font-weight:600">${escHtml(a.value || '—')}</div>
    </div>`;
  });
  document.getElementById('responseModalBody').innerHTML = html || '<p style="color:var(--text-muted);text-align:center;padding:24px">بدون پاسخ</p>';
}

async function approveResp(rid, btn) {
  btn.disabled = true;
  await respPost({action:'approve', rid});
  btn.closest('tr,div.card').style.opacity = '0.5';
  showToast('تأیید شد ✓');
}
async function rejectResp(rid, btn) {
  const note = prompt('دلیل رد (اختیاری):') ?? '';
  btn.disabled = true;
  await respPost({action:'reject', rid, note});
  btn.closest('tr,div.card').style.opacity = '0.5';
  showToast('رد شد');
}

function respPost(data) {
  return fetch(location.href, {
    method:'POST',
    headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF,'X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify(data)
  }).then(r=>r.json());
}

function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function escHtml(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function showToast(msg) { const t=document.createElement('div'); t.textContent=msg; t.style.cssText='position:fixed;bottom:24px;right:50%;transform:translateX(50%);background:#1e1b4b;color:white;padding:10px 20px;border-radius:50px;font-size:0.85rem;z-index:9999'; document.body.appendChild(t); setTimeout(()=>t.remove(),2500); }
</script>

<?php require '_layout_end.php'; ?>
