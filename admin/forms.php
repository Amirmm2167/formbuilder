<?php
$pageTitle  = 'فرم‌ها و نظرسنجی‌ها';
$pageActive = 'forms';
require '_layout.php';
$admin = currentAdmin();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        dbq('DELETE FROM forms WHERE id=? AND admin_id=?', [$id, $admin['id']]);
        jsonOk([], 'فرم حذف شد.');
    }
    if ($action === 'duplicate') {
        $id = (int)$_POST['id'];
        $orig = dbRow('SELECT * FROM forms WHERE id=? AND admin_id=?', [$id, $admin['id']]);
        if ($orig) {
            unset($orig['id'], $orig['created_at'], $orig['updated_at']);
            $orig['title']   = $orig['title'] . ' (کپی)';
            $orig['slug']    = slug($orig['title']) . '-' . substr(uniqid(), -5);
            $orig['uuid']    = uuid();
            $orig['status']  = 'draft';
            $orig['response_count'] = 0;
            $newId = dbInsert('forms', $orig);
            // Duplicate questions
            $questions = getFormQuestions($id);
            foreach ($questions as $q) {
                $opts = $q['options'];
                unset($q['id'], $q['options'], $q['conditions']);
                $q['form_id'] = $newId;
                $q['conditions'] = null;
                $qId = dbInsert('questions', $q);
                foreach ($opts as $o) {
                    unset($o['id']);
                    $o['question_id'] = $qId;
                    dbInsert('question_options', $o);
                }
            }
            jsonOk(['redirect' => "builder.php?id=$newId"], 'فرم کپی شد.');
        }
        jsonError('فرم یافت نشد.');
    }
    if ($action === 'toggle_status') {
        $id = (int)$_POST['id'];
        $form = dbRow('SELECT * FROM forms WHERE id=? AND admin_id=?', [$id, $admin['id']]);
        if ($form) {
            $newStatus = $form['status'] === 'active' ? 'closed' : 'active';
            dbUpdate('forms', ['status' => $newStatus], 'id=?', [$id]);
            jsonOk(['status' => $newStatus]);
        }
        jsonError('فرم یافت نشد.');
    }
    if ($action === 'create') {
        $title = clean($_POST['title'] ?? 'فرم جدید');
        $type  = in_array($_POST['type'] ?? '', ['form','survey','quiz']) ? $_POST['type'] : 'form';
        $newSlug = slug($title) . '-' . substr(uniqid(), -5);
        $id = dbInsert('forms', [
            'uuid'       => uuid(),
            'admin_id'   => $admin['id'],
            'title'      => $title,
            'type'       => $type,
            'slug'       => $newSlug,
            'status'     => 'draft',
            'thankyou_message' => 'با تشکر از شرکت شما!',
        ]);
        jsonOk(['redirect' => "builder.php?id=$id"]);
    }
    exit;
}

// Filters
$type   = $_GET['type'] ?? '';
$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage= 15;

$where = ['f.admin_id=?']; $params = [$admin['id']];
if ($type)   { $where[] = 'f.type=?';   $params[] = $type; }
if ($status) { $where[] = 'f.status=?'; $params[] = $status; }
if ($search) { $where[] = 'f.title LIKE ?'; $params[] = "%$search%"; }
$whereSQL = 'WHERE ' . implode(' AND ', $where);

$total  = dbRow("SELECT COUNT(*) c FROM forms f $whereSQL", $params)['c'] ?? 0;
$offset = ($page - 1) * $perPage;
$forms  = dbAll("SELECT f.*, (SELECT COUNT(*) FROM responses r WHERE r.form_id=f.id AND r.status != 'partial') resp_count FROM forms f $whereSQL ORDER BY f.updated_at DESC LIMIT $perPage OFFSET $offset", $params);
$totalPages = (int)ceil($total / $perPage);

$typeMap   = ['form'=>'📋 فرم','survey'=>'📊 نظرسنجی','quiz'=>'🧠 آزمون'];
$statusMap = ['draft'=>['gray','پیش‌نویس'],'active'=>['success','فعال'],'closed'=>['danger','بسته'],'archived'=>['warning','آرشیو']];
?>

<div class="page-header">
  <div>
    <div class="page-title">فرم‌ها و نظرسنجی‌ها</div>
    <div class="page-sub"><?= $total ?> مورد یافت شد</div>
  </div>
  <button class="btn btn-primary" onclick="openModal('createModal')">+ ایجاد جدید</button>
</div>

<!-- Filters -->
<div class="card mb-24" style="margin-bottom:20px">
  <div class="card-body" style="padding:16px 20px">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <input type="text" name="q" class="form-control" style="width:240px" placeholder="جستجو در عنوان..." value="<?= clean($search) ?>">
      <select name="type" class="form-control" style="width:140px">
        <option value="">همه نوع‌ها</option>
        <option value="form"   <?= $type==='form'   ?'selected':'' ?>>📋 فرم</option>
        <option value="survey" <?= $type==='survey' ?'selected':'' ?>>📊 نظرسنجی</option>
        <option value="quiz"   <?= $type==='quiz'   ?'selected':'' ?>>🧠 آزمون</option>
      </select>
      <select name="status" class="form-control" style="width:140px">
        <option value="">همه وضعیت‌ها</option>
        <option value="active"   <?= $status==='active'  ?'selected':'' ?>>فعال</option>
        <option value="draft"    <?= $status==='draft'   ?'selected':'' ?>>پیش‌نویس</option>
        <option value="closed"   <?= $status==='closed'  ?'selected':'' ?>>بسته</option>
        <option value="archived" <?= $status==='archived'?'selected':'' ?>>آرشیو</option>
      </select>
      <button type="submit" class="btn btn-primary btn-sm">جستجو</button>
      <?php if ($type||$status||$search): ?>
        <a href="forms.php" class="btn btn-ghost btn-sm">× پاک کردن</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Forms Grid -->
<?php if (empty($forms)): ?>
<div class="empty-state">
  <div class="empty-icon">📋</div>
  <h3>هنوز فرمی ایجاد نشده</h3>
  <p>اولین فرم یا نظرسنجی خود را بسازید.</p>
  <button class="btn btn-primary" onclick="openModal('createModal')">+ ایجاد فرم جدید</button>
</div>
<?php else: ?>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px">
<?php foreach ($forms as $f):
  [$sc,$sl] = $statusMap[$f['status']] ?? ['gray',$f['status']];
  $typeLabel = $typeMap[$f['type']] ?? $f['type'];
  $pubUrl = APP_URL . '/f/' . $f['slug'];
?>
<div class="card" style="display:flex;flex-direction:column">
  <div class="card-header">
    <div style="flex:1;min-width:0">
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
        <span class="badge badge-gray text-xs"><?= $typeLabel ?></span>
        <span class="badge badge-<?= $sc ?>"><?= $sl ?></span>
      </div>
      <div style="font-weight:700;font-size:0.95rem" class="truncate"><?= clean($f['title']) ?></div>
      <div style="font-size:0.72rem;color:var(--text-muted);margin-top:3px">/f/<?= clean($f['slug']) ?></div>
    </div>
  </div>
  <div class="card-body" style="flex:1;padding:14px 20px">
    <div style="display:flex;gap:20px">
      <div style="text-align:center">
        <div style="font-size:1.4rem;font-weight:800;color:var(--primary)"><?= $f['resp_count'] ?></div>
        <div style="font-size:0.7rem;color:var(--text-muted)">پاسخ</div>
      </div>
      <?php if ($f['max_responses']): ?>
      <div style="text-align:center">
        <div style="font-size:1.1rem;font-weight:700"><?= round(($f['resp_count']/$f['max_responses'])*100) ?>%</div>
        <div style="font-size:0.7rem;color:var(--text-muted)">از <?= $f['max_responses'] ?></div>
      </div>
      <?php endif; ?>
      <div style="text-align:center">
        <div style="font-size:0.82rem;font-weight:600"><?= $f['version'] ?></div>
        <div style="font-size:0.7rem;color:var(--text-muted)">نسخه</div>
      </div>
    </div>
    <?php if ($f['deadline']): ?>
    <div style="margin-top:10px;font-size:0.75rem;color:var(--text-muted)">⏰ مهلت: <?= $f['deadline'] ?></div>
    <?php endif; ?>
  </div>
  <div class="card-footer" style="display:flex;gap:6px;flex-wrap:wrap">
    <a href="builder.php?id=<?= $f['id'] ?>" class="btn btn-primary btn-sm">✏️ ویرایش</a>
    <a href="results.php?id=<?= $f['id'] ?>" class="btn btn-ghost btn-sm">📊 نتایج</a>
    <a href="<?= $pubUrl ?>" target="_blank" class="btn btn-ghost btn-sm">🔗 مشاهده</a>
    <button onclick="copyLink('<?= $pubUrl ?>')" class="btn btn-ghost btn-sm">📋 کپی لینک</button>
    <div style="margin-right:auto;display:flex;gap:4px">
      <button onclick="toggleStatus(<?= $f['id'] ?>,this)" class="btn btn-ghost btn-sm" data-status="<?= $f['status'] ?>">
        <?= $f['status'] === 'active' ? '⏸ بستن' : '▶ فعال' ?>
      </button>
      <button onclick="duplicateForm(<?= $f['id'] ?>)" class="btn btn-ghost btn-sm">⧉</button>
      <button onclick="deleteForm(<?= $f['id'] ?>, '<?= clean($f['title']) ?>')" class="btn btn-danger btn-sm">🗑</button>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
  <?php for ($p = 1; $p <= $totalPages; $p++): ?>
    <a href="?page=<?= $p ?>&type=<?= urlencode($type) ?>&status=<?= urlencode($status) ?>&q=<?= urlencode($search) ?>"
       class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- CREATE MODAL -->
<div class="modal-overlay" id="createModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <div class="modal-title">ایجاد فرم/نظرسنجی جدید</div>
      <button class="modal-close" onclick="closeModal('createModal')">✕</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">عنوان <span class="req">*</span></label>
        <input type="text" id="newFormTitle" class="form-control" placeholder="مثال: نظرسنجی رضایت مشتری">
      </div>
      <div class="form-group">
        <label class="form-label">نوع</label>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">
          <?php foreach ([['form','📋','فرم'],['survey','📊','نظرسنجی'],['quiz','🧠','آزمون']] as [$v,$ic,$lb]): ?>
          <label style="border:1.5px solid var(--border);border-radius:10px;padding:14px;text-align:center;cursor:pointer;transition:all 0.2s" id="typeOpt_<?= $v ?>">
            <input type="radio" name="newFormType" value="<?= $v ?>" style="display:none" <?= $v==='form'?'checked':'' ?>>
            <div style="font-size:1.5rem;margin-bottom:4px"><?= $ic ?></div>
            <div style="font-size:0.78rem;font-weight:600"><?= $lb ?></div>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('createModal')">انصراف</button>
      <button class="btn btn-primary" onclick="createForm()">ایجاد و ورود به ساز →</button>
    </div>
  </div>
</div>

<script>
// Highlight selected type
document.querySelectorAll('input[name="newFormType"]').forEach(r => {
  r.addEventListener('change', () => {
    document.querySelectorAll('input[name="newFormType"]').forEach(x =>
      document.getElementById('typeOpt_' + x.value).style.borderColor = x.checked ? 'var(--primary)' : 'var(--border)');
  });
});
document.getElementById('typeOpt_form').style.borderColor = 'var(--primary)';

function createForm() {
  const title = document.getElementById('newFormTitle').value.trim();
  if (!title) { document.getElementById('newFormTitle').focus(); return; }
  const type = document.querySelector('input[name="newFormType"]:checked')?.value || 'form';
  adminPost({ action:'create', title, type }, d => { if(d.redirect) location.href = d.redirect; });
}
function toggleStatus(id, btn) {
  adminPost({ action:'toggle_status', id }, d => {
    const map = { active:['⏸ بستن','success'], closed:['▶ فعال','gray'] };
    btn.textContent = (map[d.status]||['?'])[0];
    btn.dataset.status = d.status;
    location.reload();
  });
}
function duplicateForm(id) {
  adminPost({ action:'duplicate', id }, d => { if(d.redirect) location.href = d.redirect; });
}
function deleteForm(id, title) {
  if (!confirm('حذف فرم "' + title + '"؟\nتمام پاسخ‌ها نیز حذف خواهند شد.')) return;
  adminPost({ action:'delete', id }, () => location.reload());
}
function copyLink(url) {
  navigator.clipboard.writeText(url).then(() => showToast('لینک کپی شد ✓'));
}
</script>

<?php require '_layout_end.php'; ?>
