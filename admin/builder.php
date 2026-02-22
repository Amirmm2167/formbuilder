<?php
require_once __DIR__ . '/../includes/db.php';
$admin = requireAdmin();
$formId = (int)($_GET['id'] ?? 0);
$form = $formId ? dbRow('SELECT * FROM forms WHERE id=? AND admin_id=?', [$formId, $admin['id']]) : null;
if (!$form) { header('Location: forms.php'); exit; }

$questions = getFormQuestions($formId);
$pageTitle  = 'ساز فرم: ' . $form['title'];
$pageActive = 'forms';

// Handle AJAX saves
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAjax()) {
    csrfCheck();
    $action = $_POST['action'] ?? $_POST['a'] ?? '';

    if ($action === 'save_form_settings') {
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $allowed = ['title','description','type','mode','is_public','password','deadline','max_responses',
            'allow_edit','allow_save_resume','limit_per_ip','limit_per_cookie','captcha_enabled',
            'show_progress_bar','show_question_numbers','theme_color',
            'thankyou_message','redirect_url','approval_required','quiz_mode','show_score',
            'passing_score','allow_partial','telegram_bot_token','telegram_chat_id',
            'bale_bot_token','bale_chat_id','notify_message_tpl','status'];
        $update = [];
        foreach ($allowed as $k) { if (isset($data[$k])) $update[$k] = $data[$k]; }
        if (!empty($update)) {
            $update['version'] = $form['version'] + 1;
            saveFormVersion($formId, $admin['id'], 'ذخیره تنظیمات');
            dbUpdate('forms', $update, 'id=?', [$formId]);
        }
        jsonOk(['version' => $form['version'] + 1]);
    }

    if ($action === 'save_questions') {
        $data = json_decode(file_get_contents('php://input'), true);
        $questionsData = $data['questions'] ?? [];
        saveFormVersion($formId, $admin['id'], 'ذخیره سوالات');
        // Delete removed questions
        $keepIds = array_filter(array_column($questionsData, 'id'));
        if ($keepIds) {
            dbq('DELETE FROM questions WHERE form_id=? AND id NOT IN (' . implode(',', array_fill(0,count($keepIds),'?')) . ')',
                array_merge([$formId], $keepIds));
        } else {
            dbq('DELETE FROM questions WHERE form_id=?', [$formId]);
        }
        foreach ($questionsData as $idx => $q) {
            $qData = [
                'form_id'     => $formId,
                'page'        => (int)($q['page'] ?? 1),
                'sort_order'  => $idx,
                'type'        => $q['type'],
                'title'       => clean($q['title'] ?? ''),
                'description' => clean($q['description'] ?? ''),
                'placeholder' => clean($q['placeholder'] ?? ''),
                'is_required' => !empty($q['is_required']) ? 1 : 0,
                'points'      => (int)($q['points'] ?? 0),
                'scale_min'   => (int)($q['scale_min'] ?? 1),
                'scale_max'   => (int)($q['scale_max'] ?? 10),
                'scale_min_label' => clean($q['scale_min_label'] ?? ''),
                'scale_max_label' => clean($q['scale_max_label'] ?? ''),
                'allowed_types'   => clean($q['allowed_types'] ?? 'jpg,png,pdf'),
                'max_file_size'   => (int)($q['max_file_size'] ?? 5),
                'conditions'  => !empty($q['conditions']) ? json_encode($q['conditions']) : null,
                'pipe_key'    => clean($q['pipe_key'] ?? ''),
                'min_value'   => clean($q['min_value'] ?? ''),
                'max_value'   => clean($q['max_value'] ?? ''),
            ];
            if (!empty($q['id'])) {
                dbUpdate('questions', $qData, 'id=? AND form_id=?', [$q['id'], $formId]);
                $qId = $q['id'];
            } else {
                $qId = dbInsert('questions', $qData);
            }
            // Save options
            if (!empty($q['options'])) {
                dbq('DELETE FROM question_options WHERE question_id=?', [$qId]);
                foreach ($q['options'] as $oi => $o) {
                    dbInsert('question_options', [
                        'question_id' => $qId,
                        'label'       => clean($o['label'] ?? ''),
                        'value'       => clean($o['value'] ?? $o['label'] ?? ''),
                        'sort_order'  => $oi,
                        'is_other'    => !empty($o['is_other']) ? 1 : 0,
                        'score'       => (int)($o['score'] ?? 0),
                        'row_label'   => clean($o['row_label'] ?? ''),
                    ]);
                }
            }
        }
        dbUpdate('forms', ['version' => $form['version'] + 1, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$formId]);
        jsonOk(['saved' => true]);
    }
    exit;
}

$questionsJson = json_encode($questions, JSON_UNESCAPED_UNICODE);
$formJson      = json_encode($form, JSON_UNESCAPED_UNICODE);
$csrf          = csrfToken();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= $admin['theme'] ?? 'light' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>ساز فرم — <?= clean($form['title']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/main.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
<style>
body { overflow: hidden; }
.builder-wrap {
  display: grid;
  grid-template-columns: 270px 1fr 300px;
  height: 100vh;
  overflow: hidden;
}
.b-panel {
  overflow-y: auto;
  background: var(--card);
  border-color: var(--border);
}
.b-left  { border-left: 1px solid var(--border); }
.b-right { border-right: 1px solid var(--border); }
.b-canvas { background: var(--bg); overflow-y: auto; padding: 24px 32px; }

.b-topbar {
  position: fixed; top: 0; left: 0; right: 0; height: 52px;
  background: var(--card); border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 20px; z-index: 200; gap: 12px;
}
.builder-wrap { padding-top: 52px; }

.panel-head {
  padding: 14px 16px;
  font-size: 0.78rem; font-weight: 700; color: var(--text-muted);
  letter-spacing: 0.5px; border-bottom: 1px solid var(--border);
  position: sticky; top: 0; background: var(--card); z-index: 2;
}

/* Question type palette */
.qtype-section { padding: 12px; }
.qtype-section h4 { font-size: 0.7rem; font-weight: 700; color: var(--text-muted); margin-bottom: 8px; padding-right: 4px; }
.qtype-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
.qtype-pill {
  display: flex; align-items: center; gap: 6px;
  padding: 7px 9px; border: 1.5px solid var(--border);
  border-radius: 8px; cursor: pointer; font-size: 0.72rem; font-weight: 600;
  color: var(--text-2); background: var(--card); transition: all 0.15s;
  user-select: none;
}
.qtype-pill:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-ghost); }
.qtype-pill .qi { font-size: 1rem; }

/* Canvas */
.canvas-form-title {
  text-align: center; margin-bottom: 24px;
}
.canvas-form-title h2 { font-size: 1.3rem; font-weight: 800; margin-bottom: 6px; }
.canvas-form-title p  { font-size: 0.85rem; color: var(--text-muted); }

.qcard {
  background: var(--card);
  border: 1.5px solid var(--border);
  border-radius: 12px;
  margin-bottom: 10px;
  transition: all 0.15s;
  cursor: pointer;
  position: relative;
}
.qcard:hover { border-color: var(--primary-light); box-shadow: var(--shadow); }
.qcard.active { border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-ghost); }
.qcard-top {
  display: flex; align-items: center; gap: 10px; padding: 12px 14px;
}
.qcard-drag { color: var(--text-muted); cursor: grab; font-size: 1rem; flex-shrink: 0; }
.qcard-num  { font-size: 0.65rem; font-weight: 800; background: var(--primary-ghost); color: var(--primary); width: 22px; height: 22px; border-radius: 5px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.qcard-title { flex: 1; font-size: 0.875rem; font-weight: 600; min-width: 0; }
.qcard-badge { font-size: 0.65rem; color: var(--text-muted); background: var(--hover); padding: 2px 7px; border-radius: 20px; white-space: nowrap; }
.qcard-req { color: var(--danger); font-size: 0.75rem; }
.qcard-acts { display: flex; gap: 3px; opacity: 0; transition: opacity 0.15s; }
.qcard:hover .qcard-acts { opacity: 1; }

.qcard-body { padding: 0 14px 12px 14px; }
.qcard-preview { font-size: 0.78rem; color: var(--text-muted); background: var(--bg); border-radius: 7px; padding: 8px 10px; }

.page-divider {
  display: flex; align-items: center; gap: 10px; padding: 8px 0; color: var(--text-muted);
  font-size: 0.75rem; font-weight: 700; margin: 4px 0;
}
.page-divider::before, .page-divider::after { content:''; flex:1; height:1px; background:var(--border); }
.page-divider-badge { background: var(--card); border: 1px solid var(--border); padding: 3px 12px; border-radius: 20px; white-space: nowrap; }

.drop-zone {
  border: 2px dashed var(--border); border-radius: 10px; padding: 16px;
  text-align: center; color: var(--text-muted); font-size: 0.8rem;
  margin-bottom: 10px; transition: all 0.2s;
}
.drop-zone.drag-over { border-color: var(--primary); background: var(--primary-ghost); color: var(--primary); }

/* Settings panel */
.settings-section { padding: 14px 16px; border-bottom: 1px solid var(--border); }
.settings-section h4 { font-size: 0.72rem; font-weight: 700; color: var(--text-muted); margin-bottom: 10px; letter-spacing: 0.5px; text-transform: uppercase; }
.setting-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; font-size: 0.82rem; }
.setting-row label { flex: 1; font-weight: 500; }

/* Options editor */
.option-row {
  display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
  background: var(--bg); border-radius: 7px; padding: 5px 8px;
}
.option-row input { flex: 1; background: none; border: none; outline: none; font-size: 0.8rem; color: var(--text); font-family: 'Vazirmatn', sans-serif; direction: rtl; }
.option-del { color: var(--danger); cursor: pointer; font-size: 0.9rem; flex-shrink: 0; opacity: 0.6; }
.option-del:hover { opacity: 1; }
.add-option-btn { font-size: 0.78rem; color: var(--primary); cursor: pointer; padding: 4px; display: inline-flex; align-items: center; gap: 4px; }
.add-option-btn:hover { opacity: 0.7; }

/* Save indicator */
#saveIndicator { font-size: 0.75rem; color: var(--text-muted); display: flex; align-items: center; gap: 6px; }
.save-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--success); }
.save-dot.saving { background: var(--warning); animation: pulse 1s infinite; }
@keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.4} }
</style>
</head>
<body>

<!-- TOP BAR -->
<div class="b-topbar">
  <div style="display:flex;align-items:center;gap:12px">
    <a href="forms.php" style="color:var(--text-muted);font-size:0.9rem">← فرم‌ها</a>
    <span style="color:var(--border)">|</span>
    <span id="formTitleDisplay" style="font-weight:700;font-size:0.95rem"><?= clean($form['title']) ?></span>
    <span class="badge badge-gray" id="formStatusBadge"><?= $form['status'] === 'active' ? 'فعال' : 'پیش‌نویس' ?></span>
  </div>
  <div style="display:flex;align-items:center;gap:10px">
    <div id="saveIndicator"><div class="save-dot" id="saveDot"></div><span id="saveText">ذخیره شد</span></div>
    <button onclick="saveAll()" class="btn btn-primary btn-sm">💾 ذخیره</button>
    <a href="<?= APP_URL ?>/f/<?= $form['slug'] ?>" target="_blank" class="btn btn-ghost btn-sm">👁 پیش‌نمایش</a>
    <a href="results.php?id=<?= $form['id'] ?>" class="btn btn-ghost btn-sm">📊 نتایج</a>
    <button onclick="toggleTheme()" class="btn btn-ghost btn-sm btn-icon">🌙</button>
  </div>
</div>

<!-- BUILDER LAYOUT -->
<div class="builder-wrap">

  <!-- LEFT: Question Types -->
  <div class="b-panel b-left">
    <div class="panel-head">افزودن سوال</div>
    <div class="qtype-section">
      <h4>ورودی متن</h4>
      <div class="qtype-grid">
        <?php $textTypes = [['short_text','✏️','متن کوتاه'],['long_text','📝','متن بلند'],['email','📧','ایمیل'],['phone','📱','تلفن'],['number','🔢','عدد'],['url','🔗','لینک']]; ?>
        <?php foreach ($textTypes as [$t,$i,$l]): ?>
        <div class="qtype-pill" onclick="addQuestion('<?= $t ?>')"><span class="qi"><?= $i ?></span><?= $l ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="qtype-section">
      <h4>انتخابی</h4>
      <div class="qtype-grid">
        <?php $choiceTypes = [['radio','🔘','تک‌انتخابی'],['checkbox','☑️','چندانتخابی'],['dropdown','📋','کشویی'],['likert','📊','لیکرت']]; ?>
        <?php foreach ($choiceTypes as [$t,$i,$l]): ?>
        <div class="qtype-pill" onclick="addQuestion('<?= $t ?>')"><span class="qi"><?= $i ?></span><?= $l ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="qtype-section">
      <h4>مقیاس و امتیاز</h4>
      <div class="qtype-grid">
        <div class="qtype-pill" onclick="addQuestion('rating')"><span class="qi">⭐</span>امتیاز</div>
        <div class="qtype-pill" onclick="addQuestion('linear_scale')"><span class="qi">📏</span>مقیاس</div>
        <div class="qtype-pill" onclick="addQuestion('matrix')"><span class="qi">🔲</span>ماتریس</div>
      </div>
    </div>
    <div class="qtype-section">
      <h4>زمان و فایل</h4>
      <div class="qtype-grid">
        <div class="qtype-pill" onclick="addQuestion('date')"><span class="qi">📅</span>تاریخ</div>
        <div class="qtype-pill" onclick="addQuestion('time')"><span class="qi">🕐</span>ساعت</div>
        <div class="qtype-pill" onclick="addQuestion('file_upload')"><span class="qi">📎</span>آپلود</div>
        <div class="qtype-pill" onclick="addQuestion('signature')"><span class="qi">✍️</span>امضا</div>
      </div>
    </div>
    <div class="qtype-section">
      <h4>ساختار</h4>
      <div class="qtype-grid">
        <div class="qtype-pill" onclick="addQuestion('section_break')"><span class="qi">➖</span>جداکننده</div>
        <div class="qtype-pill" onclick="addQuestion('statement')"><span class="qi">💬</span>توضیح</div>
        <div class="qtype-pill" onclick="addPageBreak()"><span class="qi">📄</span>صفحه جدید</div>
      </div>
    </div>
  </div>

  <!-- CENTER: Canvas -->
  <div class="b-canvas">
    <div class="canvas-form-title">
      <h2 id="canvasTitle"><?= clean($form['title']) ?></h2>
      <p id="canvasDesc"><?= clean($form['description'] ?? '') ?></p>
    </div>

    <div id="questionList"></div>

    <div class="drop-zone" id="dropZone" ondragover="event.preventDefault();this.classList.add('drag-over')" ondragleave="this.classList.remove('drag-over')" ondrop="handleDropZone(event)">
      + اینجا کلیک کنید یا سوال را از پانل چپ اضافه کنید
    </div>
  </div>

  <!-- RIGHT: Settings Panel -->
  <div class="b-panel b-right">
    <div class="panel-head" id="settingsPanelTitle">تنظیمات فرم</div>
    <div id="settingsContent">
      <!-- Form settings (default) -->
      <div id="formSettings">
        <div class="settings-section">
          <h4>اطلاعات پایه</h4>
          <div class="form-group" style="margin-bottom:10px">
            <label class="form-label" style="font-size:0.72rem">عنوان فرم</label>
            <input type="text" id="s_title" class="form-control" value="<?= clean($form['title']) ?>" oninput="syncTitle(this.value)">
          </div>
          <div class="form-group" style="margin-bottom:10px">
            <label class="form-label" style="font-size:0.72rem">توضیحات</label>
            <textarea id="s_desc" class="form-control" rows="2" oninput="syncDesc(this.value)"><?= clean($form['description'] ?? '') ?></textarea>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">رنگ اصلی</label>
            <input type="color" id="s_color" value="<?= $form['theme_color'] ?>" style="width:100%;height:36px;border:none;border-radius:8px;cursor:pointer;background:none">
          </div>
        </div>

        <div class="settings-section">
          <h4>دسترسی</h4>
          <div class="setting-row">
            <label>فرم عمومی</label>
            <label class="toggle"><input type="checkbox" id="s_public" <?= $form['is_public']?'checked':'' ?>><span class="toggle-track"></span></label>
          </div>
          <div class="setting-row">
            <label>وضعیت</label>
            <select id="s_status" class="form-control" style="width:100px;padding:5px 8px;font-size:0.78rem">
              <option value="draft"  <?= $form['status']==='draft'  ?'selected':'' ?>>پیش‌نویس</option>
              <option value="active" <?= $form['status']==='active' ?'selected':'' ?>>فعال</option>
              <option value="closed" <?= $form['status']==='closed' ?'selected':'' ?>>بسته</option>
            </select>
          </div>
        </div>

        <div class="settings-section">
          <h4>محدودیت‌ها</h4>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">مهلت پاسخ‌دهی</label>
            <input type="datetime-local" id="s_deadline" class="form-control" value="<?= $form['deadline'] ?? '' ?>">
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">حداکثر پاسخ</label>
            <input type="number" id="s_max_resp" class="form-control" placeholder="بدون محدودیت" value="<?= $form['max_responses'] ?? '' ?>">
          </div>
        </div>

        <div class="settings-section">
          <h4>ضد اسپم</h4>
          <div class="setting-row"><label>محدودیت IP</label><label class="toggle"><input type="checkbox" id="s_limit_ip" <?= $form['limit_per_ip']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>محدودیت مرورگر</label><label class="toggle"><input type="checkbox" id="s_limit_cookie" <?= $form['limit_per_cookie']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>CAPTCHA</label><label class="toggle"><input type="checkbox" id="s_captcha" <?= $form['captcha_enabled']?'checked':'' ?>><span class="toggle-track"></span></label></div>
        </div>

        <div class="settings-section">
          <h4>رابط کاربری</h4>
          <div class="setting-row"><label>نوار پیشرفت</label><label class="toggle"><input type="checkbox" id="s_progress" <?= $form['show_progress_bar']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>شماره سوالات</label><label class="toggle"><input type="checkbox" id="s_qnums" <?= $form['show_question_numbers']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>حالت مکالمه‌ای</label><label class="toggle"><input type="checkbox" id="s_convo" <?= $form['mode']==='conversational'?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>ذخیره و ادامه</label><label class="toggle"><input type="checkbox" id="s_resume" <?= $form['allow_save_resume']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="setting-row"><label>پاسخ ناقص</label><label class="toggle"><input type="checkbox" id="s_partial" <?= $form['allow_partial']?'checked':'' ?>><span class="toggle-track"></span></label></div>
        </div>

        <div class="settings-section">
          <h4>تأیید و تکمیل</h4>
          <div class="setting-row"><label>تأیید ادمین</label><label class="toggle"><input type="checkbox" id="s_approval" <?= $form['approval_required']?'checked':'' ?>><span class="toggle-track"></span></label></div>
          <div class="form-group" style="margin-bottom:8px;margin-top:8px">
            <label class="form-label" style="font-size:0.72rem">پیام تشکر</label>
            <textarea id="s_thankyou" class="form-control" rows="2"><?= clean($form['thankyou_message'] ?? '') ?></textarea>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">ریدایرکت پس از ثبت</label>
            <input type="url" id="s_redirect" class="form-control" placeholder="https://..." value="<?= clean($form['redirect_url'] ?? '') ?>">
          </div>
        </div>

        <div class="settings-section">
          <h4>اطلاع‌رسانی ربات</h4>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">توکن ربات تلگرام</label>
            <input type="text" id="s_tg_token" class="form-control" value="<?= clean($form['telegram_bot_token'] ?? '') ?>">
          </div>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">Chat ID تلگرام</label>
            <input type="text" id="s_tg_chat" class="form-control" value="<?= clean($form['telegram_chat_id'] ?? '') ?>">
          </div>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">توکن ربات بله</label>
            <input type="text" id="s_bale_token" class="form-control" value="<?= clean($form['bale_bot_token'] ?? '') ?>">
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">Chat ID بله</label>
            <input type="text" id="s_bale_chat" class="form-control" value="<?= clean($form['bale_chat_id'] ?? '') ?>">
          </div>
        </div>

        <div class="settings-section">
          <h4>اشتراک‌گذاری</h4>
          <div style="font-size:0.75rem;color:var(--text-muted);margin-bottom:8px">لینک فرم:</div>
          <div style="display:flex;gap:6px">
            <input type="text" class="form-control" value="<?= APP_URL ?>/f/<?= $form['slug'] ?>" readonly style="font-size:0.72rem">
            <button onclick="copyLink('<?= APP_URL ?>/f/<?= $form['slug'] ?>')" class="btn btn-ghost btn-sm">📋</button>
          </div>
          <div id="qrCode" style="text-align:center;margin-top:12px">
            <img src="<?= APP_URL ?>/api/qrcode.php?text=<?= urlencode(APP_URL . '/f/' . $form['slug']) ?>&size=120" alt="QR" style="border-radius:8px;border:1px solid var(--border)">
          </div>
        </div>
      </div>

      <!-- Question settings (shown when a question is selected) -->
      <div id="questionSettings" style="display:none">
        <div class="settings-section">
          <h4>تنظیمات سوال</h4>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">عنوان سوال</label>
            <textarea id="qs_title" class="form-control" rows="2" oninput="updateActiveQ('title',this.value)"></textarea>
          </div>
          <div class="form-group" style="margin-bottom:8px">
            <label class="form-label" style="font-size:0.72rem">توضیح</label>
            <input type="text" id="qs_desc" class="form-control" oninput="updateActiveQ('description',this.value)">
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">placeholder</label>
            <input type="text" id="qs_placeholder" class="form-control" oninput="updateActiveQ('placeholder',this.value)">
          </div>
        </div>
        <div class="settings-section">
          <div class="setting-row">
            <label>الزامی</label>
            <label class="toggle"><input type="checkbox" id="qs_required" onchange="updateActiveQ('is_required',this.checked)"><span class="toggle-track"></span></label>
          </div>
        </div>
        <div id="qs_options_section" class="settings-section" style="display:none">
          <h4>گزینه‌ها</h4>
          <div id="qs_options_list"></div>
          <div class="add-option-btn" onclick="addOption()">+ افزودن گزینه</div>
        </div>
        <div id="qs_scale_section" class="settings-section" style="display:none">
          <h4>تنظیمات مقیاس</h4>
          <div class="form-row cols-2" style="margin-bottom:8px">
            <div class="form-group" style="margin:0"><label class="form-label" style="font-size:0.72rem">از</label>
              <input type="number" id="qs_scale_min" class="form-control" oninput="updateActiveQ('scale_min',+this.value)"></div>
            <div class="form-group" style="margin:0"><label class="form-label" style="font-size:0.72rem">تا</label>
              <input type="number" id="qs_scale_max" class="form-control" oninput="updateActiveQ('scale_max',+this.value)"></div>
          </div>
        </div>
        <div id="qs_quiz_section" class="settings-section" style="display:none">
          <h4>نمره آزمون</h4>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">امتیاز این سوال</label>
            <input type="number" id="qs_points" class="form-control" oninput="updateActiveQ('points',+this.value)">
          </div>
        </div>
        <div class="settings-section">
          <h4>منطق شرطی</h4>
          <div id="qs_conditions"></div>
          <div class="add-option-btn" onclick="addCondition()">+ افزودن شرط</div>
        </div>
        <div class="settings-section">
          <h4>Answer Piping</h4>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:0.72rem">کلید متغیر (مثال: Q1)</label>
            <input type="text" id="qs_pipekey" class="form-control" placeholder="Q1" oninput="updateActiveQ('pipe_key',this.value)">
          </div>
          <div style="font-size:0.7rem;color:var(--text-muted);margin-top:6px">در سوالات بعدی از {{Q1}} استفاده کنید</div>
        </div>
        <div class="settings-section">
          <button onclick="deleteActiveQ()" class="btn btn-danger btn-sm w-full">🗑 حذف سوال</button>
        </div>
      </div>
    </div>
  </div>

</div><!-- builder-wrap -->

<script>
const CSRF = '<?= $csrf ?>';
const FORM_ID = <?= $form['id'] ?>;
const API_URL = '<?= APP_URL ?>/admin/builder.php?id=' + FORM_ID;
const IS_QUIZ = <?= $form['quiz_mode'] ? 'true' : 'false' ?>;

// State
let questions = <?= $questionsJson ?>;
let activeQIdx = -1;
let saveTimer  = null;
let isDirty    = false;

// ─── RENDER ──────────────────────────────────────────────
function render() {
  const list = document.getElementById('questionList');
  list.innerHTML = '';
  let currentPage = 1, qNum = 0;

  questions.forEach((q, idx) => {
    if (q.type === 'page_break') {
      currentPage++;
      list.insertAdjacentHTML('beforeend', `
        <div class="page-divider">
          <span class="page-divider-badge">📄 صفحه ${currentPage}</span>
          <button onclick="removePageBreak(${idx})" style="background:none;border:none;cursor:pointer;color:var(--danger);font-size:0.75rem;padding:2px 6px">✕</button>
        </div>`);
      return;
    }
    if (q.type !== 'section_break' && q.type !== 'statement') qNum++;

    const isActive = idx === activeQIdx;
    const icon = questionIcons[q.type] || '❓';
    const label = questionLabels[q.type] || q.type;

    list.insertAdjacentHTML('beforeend', `
      <div class="qcard ${isActive?'active':''}" data-idx="${idx}" onclick="selectQ(${idx})">
        <div class="qcard-top">
          <span class="qcard-drag" title="درگ کنید">⠿</span>
          <span class="qcard-num">${q.type==='section_break'||q.type==='statement' ? icon : qNum}</span>
          <span class="qcard-title">${escHtml(q.title||'بدون عنوان')}</span>
          ${q.is_required ? '<span class="qcard-req">*</span>' : ''}
          <span class="qcard-badge">${icon} ${label}</span>
          <div class="qcard-acts">
            <button class="btn btn-ghost btn-sm btn-icon" onclick="event.stopPropagation();dupQ(${idx})" title="کپی">⧉</button>
            <button class="btn btn-danger btn-sm btn-icon" onclick="event.stopPropagation();delQ(${idx})" title="حذف">🗑</button>
          </div>
        </div>
        <div class="qcard-body">
          <div class="qcard-preview">${renderPreview(q)}</div>
        </div>
      </div>`);
  });

  // Sortable
  Sortable.create(list, {
    animation: 150,
    handle: '.qcard-drag',
    ghostClass: 'sortable-ghost',
    onEnd: e => {
      const moved = questions.splice(e.oldIndex, 1)[0];
      questions.splice(e.newIndex, 0, moved);
      activeQIdx = e.newIndex;
      markDirty();
      render();
    }
  });
}

function renderPreview(q) {
  switch(q.type) {
    case 'short_text':   return '<input disabled style="width:100%;border:1px solid var(--border);border-radius:5px;padding:5px 8px;background:var(--input-bg);font-size:0.8rem" placeholder="' + escHtml(q.placeholder||'پاسخ کوتاه') + '">';
    case 'long_text':    return '<textarea disabled style="width:100%;border:1px solid var(--border);border-radius:5px;padding:5px 8px;background:var(--input-bg);font-size:0.8rem;height:50px" placeholder="' + escHtml(q.placeholder||'پاسخ بلند') + '"></textarea>';
    case 'radio': case 'checkbox':
      return (q.options||[]).slice(0,3).map(o=>`<div style="display:flex;align-items:center;gap:6px;margin:2px 0"><span style="width:14px;height:14px;border:1.5px solid var(--border);border-radius:${q.type==='radio'?'50%':'3px'};display:inline-block"></span><span style="font-size:0.78rem">${escHtml(o.label)}</span></div>`).join('') + (q.options?.length > 3 ? '<div style="font-size:0.7rem;color:var(--text-muted)">... و بیشتر</div>' : '');
    case 'dropdown':     return '<select disabled style="width:100%;border:1px solid var(--border);border-radius:5px;padding:5px 8px;font-size:0.8rem"><option>انتخاب کنید</option></select>';
    case 'rating':       return '<div>⭐⭐⭐⭐⭐</div>';
    case 'linear_scale': return `<div style="display:flex;justify-content:space-between;font-size:0.72rem;color:var(--text-muted)">${Array.from({length:Math.min(q.scale_max-q.scale_min+1,10)},(_,i)=>`<span>${q.scale_min+i}</span>`).join('')}</div>`;
    case 'date':         return '<input type="date" disabled style="border:1px solid var(--border);border-radius:5px;padding:5px 8px;font-size:0.8rem">';
    case 'file_upload':  return '<div style="border:2px dashed var(--border);border-radius:7px;padding:10px;text-align:center;font-size:0.75rem;color:var(--text-muted)">📎 آپلود فایل</div>';
    case 'section_break':return '<hr style="border:none;border-top:2px solid var(--border)">';
    case 'statement':    return `<div style="font-size:0.8rem;color:var(--text-muted)">${escHtml(q.description||'متن توضیحی')}</div>`;
    case 'matrix':       return '<div style="font-size:0.72rem;color:var(--text-muted)">جدول ماتریس</div>';
    default:             return '<div style="font-size:0.72rem;color:var(--text-muted)">' + escHtml(q.placeholder||'') + '</div>';
  }
}

const questionIcons  = {short_text:'✏️',long_text:'📝',email:'📧',phone:'📱',number:'🔢',url:'🔗',radio:'🔘',checkbox:'☑️',dropdown:'📋',likert:'📊',rating:'⭐',linear_scale:'📏',matrix:'🔲',date:'📅',time:'🕐',datetime:'🗓️',file_upload:'📎',signature:'✍️',section_break:'➖',statement:'💬'};
const questionLabels = {short_text:'متن کوتاه',long_text:'متن بلند',email:'ایمیل',phone:'تلفن',number:'عدد',url:'لینک',radio:'تک‌انتخابی',checkbox:'چندانتخابی',dropdown:'کشویی',likert:'لیکرت',rating:'امتیاز',linear_scale:'مقیاس',matrix:'ماتریس',date:'تاریخ',time:'ساعت',datetime:'تاریخ+ساعت',file_upload:'آپلود',signature:'امضا',section_break:'جداکننده',statement:'توضیح'};

// ─── QUESTION ACTIONS ────────────────────────────────────
function addQuestion(type) {
  const defaults = {short_text:{placeholder:'پاسخ خود را بنویسید...'},radio:{options:[{label:'گزینه ۱'},{label:'گزینه ۲'}]},checkbox:{options:[{label:'گزینه ۱'},{label:'گزینه ۲'}]},dropdown:{options:[{label:'گزینه ۱'},{label:'گزینه ۲'}]},likert:{options:[{label:'کاملاً مخالفم'},{label:'مخالفم'},{label:'بی‌نظرم'},{label:'موافقم'},{label:'کاملاً موافقم'}]},linear_scale:{scale_min:1,scale_max:10},rating:{scale_max:5}};
  const q = {type, title: questionLabels[type] + ' ?', description:'', placeholder:'', is_required:0, options:[], conditions:[], scale_min:1, scale_max:5, points:0, ...(defaults[type]||{})};
  questions.push(q);
  activeQIdx = questions.length - 1;
  markDirty();
  render();
  selectQ(activeQIdx);
  document.querySelector(`[data-idx="${activeQIdx}"]`)?.scrollIntoView({behavior:'smooth',block:'center'});
}

function addPageBreak() {
  questions.push({type:'page_break',title:'صفحه جدید'});
  markDirty();
  render();
}

function removePageBreak(idx) {
  questions.splice(idx, 1);
  markDirty();
  render();
}

function selectQ(idx) {
  activeQIdx = idx;
  render();
  showQuestionSettings(questions[idx]);
}

function delQ(idx) {
  if (!confirm('حذف این سوال؟')) return;
  questions.splice(idx, 1);
  if (activeQIdx >= questions.length) activeQIdx = questions.length - 1;
  markDirty();
  render();
  if (activeQIdx >= 0) showQuestionSettings(questions[activeQIdx]);
  else showFormSettings();
}

function dupQ(idx) {
  const clone = JSON.parse(JSON.stringify(questions[idx]));
  delete clone.id;
  questions.splice(idx + 1, 0, clone);
  activeQIdx = idx + 1;
  markDirty();
  render();
}

function deleteActiveQ() { if (activeQIdx >= 0) delQ(activeQIdx); }

function updateActiveQ(key, val) {
  if (activeQIdx < 0) return;
  questions[activeQIdx][key] = val;
  markDirty();
  // Re-render only the card
  const card = document.querySelector(`[data-idx="${activeQIdx}"] .qcard-preview`);
  if (card) card.innerHTML = renderPreview(questions[activeQIdx]);
  const titleEl = document.querySelector(`[data-idx="${activeQIdx}"] .qcard-title`);
  if (titleEl && key === 'title') titleEl.textContent = val || 'بدون عنوان';
}

// ─── SETTINGS PANEL ──────────────────────────────────────
function showFormSettings() {
  activeQIdx = -1;
  document.getElementById('settingsPanelTitle').textContent = 'تنظیمات فرم';
  document.getElementById('formSettings').style.display = '';
  document.getElementById('questionSettings').style.display = 'none';
}

function showQuestionSettings(q) {
  document.getElementById('settingsPanelTitle').textContent = 'تنظیمات سوال';
  document.getElementById('formSettings').style.display = 'none';
  document.getElementById('questionSettings').style.display = '';

  document.getElementById('qs_title').value = q.title || '';
  document.getElementById('qs_desc').value = q.description || '';
  document.getElementById('qs_placeholder').value = q.placeholder || '';
  document.getElementById('qs_required').checked = !!q.is_required;
  document.getElementById('qs_pipekey').value = q.pipe_key || '';

  const hasOpts = ['radio','checkbox','dropdown','likert','matrix'].includes(q.type);
  document.getElementById('qs_options_section').style.display = hasOpts ? '' : 'none';
  if (hasOpts) renderOptionsList(q.options || []);

  const hasScale = ['linear_scale'].includes(q.type);
  document.getElementById('qs_scale_section').style.display = hasScale ? '' : 'none';
  if (hasScale) { document.getElementById('qs_scale_min').value = q.scale_min||1; document.getElementById('qs_scale_max').value = q.scale_max||10; }

  document.getElementById('qs_quiz_section').style.display = IS_QUIZ ? '' : 'none';
  document.getElementById('qs_points').value = q.points || 0;
}

function renderOptionsList(opts) {
  const el = document.getElementById('qs_options_list');
  el.innerHTML = '';
  opts.forEach((o, i) => {
    el.insertAdjacentHTML('beforeend', `
      <div class="option-row" data-oi="${i}">
        <span style="color:var(--text-muted);cursor:grab;font-size:0.9rem">⠿</span>
        <input value="${escHtml(o.label)}" placeholder="گزینه ${i+1}" oninput="updateOption(${i},'label',this.value)">
        ${IS_QUIZ ? `<input type="number" style="width:44px;border:none;background:none;font-size:0.75rem;color:var(--primary);direction:ltr;outline:none;font-family:inherit" placeholder="نمره" value="${o.score||0}" oninput="updateOption(${i},'score',+this.value)">` : ''}
        <span class="option-del" onclick="removeOption(${i})">✕</span>
      </div>`);
  });
  Sortable.create(el, { animation:100, handle:'[style*="cursor:grab"]', onEnd: e => {
    const q = questions[activeQIdx]; const moved = q.options.splice(e.oldIndex,1)[0]; q.options.splice(e.newIndex,0,moved); renderOptionsList(q.options); markDirty();
  }});
}

function addOption() {
  if (activeQIdx < 0) return;
  questions[activeQIdx].options = questions[activeQIdx].options || [];
  questions[activeQIdx].options.push({label: 'گزینه ' + (questions[activeQIdx].options.length + 1), score: 0});
  renderOptionsList(questions[activeQIdx].options);
  markDirty();
}

function removeOption(i) {
  questions[activeQIdx].options.splice(i, 1);
  renderOptionsList(questions[activeQIdx].options);
  markDirty();
}

function updateOption(i, key, val) {
  questions[activeQIdx].options[i][key] = val;
  markDirty();
}

function addCondition() { /* TODO: open condition builder modal */ showToast('منطق شرطی در نسخه بعدی'); }

// ─── SAVE ─────────────────────────────────────────────────
function markDirty() {
  isDirty = true;
  document.getElementById('saveDot').classList.add('saving');
  document.getElementById('saveText').textContent = 'تغییرات ذخیره نشده';
  clearTimeout(saveTimer);
  saveTimer = setTimeout(saveAll, 3000);
}

async function saveAll() {
  clearTimeout(saveTimer);
  document.getElementById('saveText').textContent = 'در حال ذخیره...';

  const settings = {
    title: document.getElementById('s_title').value,
    description: document.getElementById('s_desc').value,
    theme_color: document.getElementById('s_color').value,
    is_public: document.getElementById('s_public').checked ? 1 : 0,
    status: document.getElementById('s_status').value,
    deadline: document.getElementById('s_deadline').value || null,
    max_responses: document.getElementById('s_max_resp').value || null,
    limit_per_ip: document.getElementById('s_limit_ip').checked ? 1 : 0,
    limit_per_cookie: document.getElementById('s_limit_cookie').checked ? 1 : 0,
    captcha_enabled: document.getElementById('s_captcha').checked ? 1 : 0,
    show_progress_bar: document.getElementById('s_progress').checked ? 1 : 0,
    show_question_numbers: document.getElementById('s_qnums').checked ? 1 : 0,
    mode: document.getElementById('s_convo').checked ? 'conversational' : 'standard',
    allow_save_resume: document.getElementById('s_resume').checked ? 1 : 0,
    allow_partial: document.getElementById('s_partial').checked ? 1 : 0,
    approval_required: document.getElementById('s_approval').checked ? 1 : 0,
    thankyou_message: document.getElementById('s_thankyou').value,
    redirect_url: document.getElementById('s_redirect').value,
    telegram_bot_token: document.getElementById('s_tg_token').value,
    telegram_chat_id: document.getElementById('s_tg_chat').value,
    bale_bot_token: document.getElementById('s_bale_token').value,
    bale_chat_id: document.getElementById('s_bale_chat').value,
  };

  try {
    await apiPost(API_URL, {action:'save_form_settings', ...settings});
    await apiPost(API_URL, {action:'save_questions', questions});
    isDirty = false;
    document.getElementById('saveDot').classList.remove('saving');
    document.getElementById('saveText').textContent = 'ذخیره شد ✓';
  } catch(e) {
    document.getElementById('saveText').textContent = 'خطا در ذخیره!';
    console.error(e);
  }
}

async function apiPost(url, data) {
  const resp = await fetch(url, {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'X-CSRF-Token': CSRF, 'X-Requested-With': 'XMLHttpRequest'},
    body: JSON.stringify(data)
  });
  return resp.json();
}

// ─── HELPERS ──────────────────────────────────────────────
function syncTitle(v)  { document.getElementById('canvasTitle').textContent = v; }
function syncDesc(v)   { document.getElementById('canvasDesc').textContent = v; }
function escHtml(s)    { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function copyLink(u)   { navigator.clipboard.writeText(u).then(()=>showToast('لینک کپی شد!')); }
function showToast(msg){ const t=document.createElement('div'); t.textContent=msg; t.style.cssText='position:fixed;bottom:24px;right:50%;transform:translateX(50%);background:#1e1b4b;color:white;padding:10px 20px;border-radius:50px;font-size:0.85rem;z-index:9999;animation:slideUp 0.3s ease'; document.body.appendChild(t); setTimeout(()=>t.remove(),2500); }
function toggleTheme() { const d=document.documentElement; d.dataset.theme=d.dataset.theme==='dark'?'light':'dark'; document.querySelector('#themeToggle') && (document.querySelector('.b-topbar [onclick*="toggleTheme"]').textContent = d.dataset.theme==='dark'?'☀️':'🌙'); fetch('<?= APP_URL ?>/api/set_theme.php?theme='+d.dataset.theme); }
function handleDropZone(e) { e.preventDefault(); document.getElementById('dropZone').classList.remove('drag-over'); }

// Warn on unsaved
window.addEventListener('beforeunload', e => { if (isDirty) { e.preventDefault(); e.returnValue=''; } });

// Init
render();
showFormSettings();
</script>
</body>
</html>
