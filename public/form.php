<?php
require_once __DIR__ . '/../includes/db.php';
$slug = $_GET['slug'] ?? '';
if (!$slug) { http_response_code(404); die('فرم یافت نشد.'); }

$form = getForm($slug);
if (!$form) { http_response_code(404); die('فرم یافت نشد.'); }

// Check form availability
$now = date('Y-m-d H:i:s');
if ($form['status'] !== 'active') { die('این فرم در حال حاضر فعال نیست.'); }
if ($form['deadline'] && $now > $form['deadline']) { die('مهلت پاسخ‌دهی به پایان رسیده است.'); }
if ($form['max_responses']) {
    $count = dbRow('SELECT COUNT(*) c FROM responses WHERE form_id=? AND status NOT IN ("partial")', [$form['id']])['c'] ?? 0;
    if ($count >= $form['max_responses']) die('ظرفیت این فرم تکمیل شده است.');
}

// Check spam (before rendering)
$spamErr = null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $spamErr = checkSpam($form);
}

// Resume token
$resumeToken = $_GET['resume'] ?? $_COOKIE['fb_resume_' . $form['id']] ?? '';
$resumeData  = null;
if ($resumeToken) {
    $rt = dbRow('SELECT * FROM resume_tokens WHERE token=? AND form_id=? AND expires_at > NOW()', [$resumeToken, $form['id']]);
    if ($rt) {
        $savedAnswers = dbAll('SELECT * FROM answers WHERE response_id=?', [$rt['response_id']]);
        $resumeData   = array_column($savedAnswers, 'value', 'question_id');
    }
}

$questions = getFormQuestions($form['id']);
$pages     = [];
$currPage  = 1;
$pageQs    = [];
foreach ($questions as $q) {
    if ($q['type'] === 'page_break') { $pages[$currPage] = $pageQs; $currPage++; $pageQs = []; continue; }
    $pageQs[] = $q;
}
$pages[$currPage] = $pageQs;
$totalPages = count($pages);

// Handle form submission
$submitError   = '';
$submitSuccess = false;
$trackingCode  = '';
$scoreResult   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['_action'] ?? 'submit';

    // CSRF
    if (!hash_equals(csrfToken(), $_POST['csrf_token'] ?? '')) {
        $submitError = 'خطای امنیتی. لطفاً صفحه را بازنشانی کنید.';
    }

    // CAPTCHA
    if (!$submitError && $form['captcha_enabled'] && !empty($_POST['h-captcha-response'])) {
        if (!verifyCaptcha($_POST['h-captcha-response'])) {
            $submitError = 'تأیید CAPTCHA ناموفق بود.';
        }
    }

    // Spam check
    if (!$submitError) {
        $err = checkSpam($form);
        if ($err) $submitError = $err;
    }

    if (!$submitError) {
        $ip = clientIp();
        $fp = browserFingerprint();
        $isPartial = ($action === 'save_partial');
        $status = $form['approval_required'] ? 'pending_approval' : 'complete';
        if ($isPartial) $status = 'partial';

        $rid = null;
        // Resume: update existing partial
        if ($resumeToken && $rt) {
            $rid = $rt['response_id'];
            dbUpdate('responses', [
                'status'       => $status,
                'completed_at' => $isPartial ? null : date('Y-m-d H:i:s'),
                'fingerprint'  => $fp,
            ], 'id=?', [$rid]);
        } else {
            $rid = dbInsert('responses', [
                'uuid'         => uuid(),
                'form_id'      => $form['id'],
                'ip_address'   => $ip,
                'user_agent'   => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                'fingerprint'  => $fp,
                'status'       => $status,
                'started_at'   => date('Y-m-d H:i:s'),
                'completed_at' => $isPartial ? null : date('Y-m-d H:i:s'),
            ]);
        }

        // Save answers
        $totalScore   = 0;
        $prevAnswers  = [];
        foreach ($questions as $q) {
            $key = 'q_' . $q['id'];
            $val = null;
            if (isset($_POST[$key])) {
                $val = is_array($_POST[$key]) ? implode(', ', array_map('clean', $_POST[$key])) : clean($_POST[$key]);
            }
            if ($val !== null) {
                // Upsert answer
                $existing = dbRow('SELECT id FROM answers WHERE response_id=? AND question_id=?', [$rid, $q['id']]);
                if ($existing) {
                    dbUpdate('answers', ['value'=>$val], 'id=?', [$existing['id']]);
                } else {
                    dbInsert('answers', ['response_id'=>$rid,'question_id'=>$q['id'],'value'=>$val,'score'=>0]);
                }
                if ($q['pipe_key']) $prevAnswers[$q['pipe_key']] = $val;
                // Quiz scoring
                if ($form['quiz_mode'] && !empty($q['options'])) {
                    foreach ($q['options'] as $o) {
                        if ($o['label'] === $val && $o['score'] > 0) $totalScore += $o['score'];
                    }
                }
            }
            // File upload
            if (!empty($_FILES[$key]['tmp_name']) && is_uploaded_file($_FILES[$key]['tmp_name'])) {
                $ext  = strtolower(pathinfo($_FILES[$key]['name'], PATHINFO_EXTENSION));
                $name = $rid . '_' . $q['id'] . '.' . $ext;
                $path = UPLOAD_DIR . '/' . $name;
                if (move_uploaded_file($_FILES[$key]['tmp_name'], $path)) {
                    dbq('UPDATE answers SET file_path=? WHERE response_id=? AND question_id=?', [UPLOAD_URL.'/'.$name, $rid, $q['id']]);
                }
            }
        }

        if ($form['quiz_mode']) {
            dbUpdate('responses', ['total_score'=>$totalScore], 'id=?', [$rid]);
            $scoreResult = $totalScore;
        }

        $respRow = dbRow('SELECT uuid FROM responses WHERE id=?', [$rid]);
        $trackingCode = 'FB-' . strtoupper(substr($respRow['uuid'] ?? uniqid(), 0, 8));

        if (!$isPartial) {
            // Set cookie
            if ($form['limit_per_cookie']) {
                setcookie(COOKIE_RESPONSE . $form['id'], '1', time() + 86400 * 365, '/', '', true, true);
            }
            // Bot notification
            $response = dbRow('SELECT * FROM responses WHERE id=?', [$rid]);
            sendBotNotification($form, $response, []);
            // Increment counter
            dbq('UPDATE forms SET response_count=response_count+1 WHERE id=?', [$form['id']]);
            $submitSuccess = true;
        } else {
            // Save resume token
            $token = bin2hex(random_bytes(32));
            dbInsert('resume_tokens', ['token'=>$token,'form_id'=>$form['id'],'response_id'=>$rid,'expires_at'=>date('Y-m-d H:i:s', strtotime('+7 days'))]);
            setcookie('fb_resume_' . $form['id'], $token, time() + 86400 * 7, '/', '', true, true);
            $trackingCode = $token;
            $submitSuccess = true;
            $submitError   = 'PARTIAL_SAVED';
        }
    }
}

$csrf     = csrfToken();
$pubColor = $form['theme_color'] ?? '#4f46e5';
$isConvo  = $form['mode'] === 'conversational';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= clean($form['title']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<?php if ($form['captcha_enabled']): ?>
<script src="https://js.hcaptcha.com/1/api.js" async defer></script>
<?php endif; ?>
<style>
:root {
  --primary: <?= $pubColor ?>;
  --primary-light: <?= $pubColor ?>cc;
  --bg: #f5f7ff;
  --card: #ffffff;
  --text: #1e1b4b;
  --text-muted: #9ca3af;
  --border: #e5e7eb;
  --radius: 14px;
  --shadow: 0 8px 32px rgba(0,0,0,0.10);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Vazirmatn', sans-serif; background: var(--bg); color: var(--text); direction: rtl; min-height: 100vh; }
.form-header { background: linear-gradient(135deg, var(--primary), var(--primary-light)); color: white; padding: 40px 24px 70px; text-align: center; position: relative; }
.form-header::after { content:''; position:absolute; bottom:-2px; left:0; right:0; height:50px; background:var(--bg); clip-path:ellipse(55% 100% at 50% 100%); }
.form-header h1 { font-size: 1.5rem; font-weight: 800; margin-bottom: 8px; }
.form-header p  { opacity: 0.85; font-size: 0.9rem; }
.progress-wrap  { max-width: 600px; margin: -18px auto 0; padding: 0 20px; position: relative; z-index: 1; }
.progress-bar   { background: white; height: 6px; border-radius: 10px; box-shadow: var(--shadow); overflow: hidden; }
.progress-fill  { height: 100%; background: var(--primary); border-radius: 10px; transition: width 0.4s ease; }
.progress-text  { text-align: center; font-size: 0.75rem; color: var(--text-muted); margin-top: 6px; }
.container { max-width: 600px; margin: 24px auto 60px; padding: 0 16px; }
.form-card { background: var(--card); border-radius: var(--radius); box-shadow: var(--shadow); overflow: hidden; }

.form-page { display: none; padding: 32px; animation: fadeSlide 0.35s ease; }
.form-page.active { display: block; }
@keyframes fadeSlide { from { opacity:0; transform:translateX(12px); } to { opacity:1; transform:none; } }

.question-wrap { margin-bottom: 28px; }
.q-label { font-weight: 700; font-size: 0.95rem; margin-bottom: 6px; display: flex; align-items: flex-start; gap: 4px; }
.q-num   { color: var(--primary); font-size: 0.78rem; font-weight: 800; background: rgba(79,70,229,0.08); padding: 2px 7px; border-radius: 5px; flex-shrink: 0; margin-top: 2px; }
.q-req   { color: #ef4444; }
.q-desc  { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 10px; }
input[type="text"], input[type="email"], input[type="tel"], input[type="number"], input[type="url"], input[type="date"], input[type="time"], select, textarea {
  width: 100%; padding: 11px 14px; border: 1.5px solid var(--border); border-radius: 10px;
  font-family: 'Vazirmatn', sans-serif; font-size: 0.9rem; color: var(--text);
  outline: none; transition: border-color 0.2s, box-shadow 0.2s; background: #f9fafb; direction: rtl;
}
input:focus, select:focus, textarea:focus { border-color: var(--primary); background: white; box-shadow: 0 0 0 3px <?= $pubColor ?>22; }
textarea { min-height: 90px; resize: vertical; }
.field-error { font-size: 0.75rem; color: #ef4444; margin-top: 5px; }

/* Radio / Checkbox options */
.options-list { display: flex; flex-direction: column; gap: 8px; }
.option-item  { display: flex; align-items: center; gap: 10px; padding: 11px 14px; border: 1.5px solid var(--border); border-radius: 10px; cursor: pointer; transition: all 0.2s; }
.option-item:hover { border-color: var(--primary); background: <?= $pubColor ?>08; }
.option-item input[type="radio"], .option-item input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--primary); flex-shrink: 0; cursor: pointer; }
.option-item.selected { border-color: var(--primary); background: <?= $pubColor ?>10; }

/* Rating stars */
.stars-wrap { display: flex; gap: 8px; font-size: 2rem; }
.star-btn { cursor: pointer; color: var(--border); transition: color 0.15s, transform 0.15s; }
.star-btn:hover, .star-btn.active { color: #f59e0b; transform: scale(1.15); }

/* Linear scale */
.scale-wrap  { display: flex; flex-direction: column; gap: 8px; }
.scale-nums  { display: flex; gap: 0; }
.scale-btn   { flex: 1; text-align: center; padding: 10px 4px; border: 1.5px solid var(--border); font-size: 0.85rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
.scale-btn:first-child { border-radius: 10px 0 0 10px; }
.scale-btn:last-child  { border-radius: 0 10px 10px 0; }
.scale-btn:hover, .scale-btn.active { background: var(--primary); border-color: var(--primary); color: white; }
.scale-labels { display: flex; justify-content: space-between; font-size: 0.72rem; color: var(--text-muted); }

/* File upload */
.file-drop { border: 2px dashed var(--border); border-radius: 10px; padding: 24px; text-align: center; cursor: pointer; transition: all 0.2s; }
.file-drop:hover, .file-drop.drag { border-color: var(--primary); background: <?= $pubColor ?>08; }
.file-drop-icon { font-size: 2rem; margin-bottom: 8px; }
.file-drop-text { font-size: 0.82rem; color: var(--text-muted); }

/* Matrix */
.matrix-table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
.matrix-table th, .matrix-table td { padding: 8px 10px; border: 1px solid var(--border); text-align: center; }
.matrix-table th:first-child, .matrix-table td:first-child { text-align: right; font-weight: 600; }

/* Buttons */
.form-nav { display: flex; justify-content: space-between; padding: 20px 32px; background: #f9fafb; border-top: 1px solid var(--border); gap: 12px; }
.btn-form { font-family: 'Vazirmatn', sans-serif; font-weight: 700; font-size: 0.9rem; padding: 12px 24px; border-radius: 10px; border: none; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 8px; }
.btn-next   { background: var(--primary); color: white; margin-right: auto; }
.btn-next:hover { filter: brightness(0.9); transform: translateY(-1px); }
.btn-prev   { background: white; color: var(--text); border: 1.5px solid var(--border); }
.btn-submit { background: #10b981; color: white; margin-right: auto; }
.btn-submit:hover { filter: brightness(0.9); }
.btn-save-later { background: none; border: none; font-size: 0.78rem; color: var(--text-muted); cursor: pointer; font-family: 'Vazirmatn', sans-serif; padding: 4px 8px; align-self: center; }
.btn-save-later:hover { color: var(--primary); }

/* Success screen */
.success-screen { text-align: center; padding: 60px 32px; display: none; }
.success-icon { width: 72px; height: 72px; background: #10b981; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: white; margin: 0 auto 20px; animation: pop 0.5s cubic-bezier(.26,1.4,.38,1); }
@keyframes pop { from{transform:scale(0);opacity:0} to{transform:scale(1);opacity:1} }
.tracking { display: inline-block; background: var(--bg); border: 1.5px dashed var(--border); border-radius: 10px; padding: 10px 20px; margin: 12px 0; font-size: 0.8rem; color: var(--primary); font-weight: 700; }
.score-result { background: var(--primary); color: white; border-radius: 14px; padding: 20px; margin: 16px 0; }
.score-result .score-num { font-size: 2.5rem; font-weight: 900; }
</style>
</head>
<body>

<!-- HEADER -->
<div class="form-header">
  <h1><?= clean($form['title']) ?></h1>
  <?php if ($form['description']): ?><p><?= clean($form['description']) ?></p><?php endif; ?>
</div>

<?php if ($form['show_progress_bar'] && $totalPages > 1): ?>
<div class="progress-wrap">
  <div class="progress-bar"><div class="progress-fill" id="progressFill" style="width:<?= round(1/$totalPages*100) ?>%"></div></div>
  <div class="progress-text" id="progressText">صفحه ۱ از <?= $totalPages ?></div>
</div>
<?php endif; ?>

<div class="container">
  <div class="form-card">

    <?php if ($spamErr): ?>
    <div style="padding:32px;text-align:center">
      <div style="font-size:2rem;margin-bottom:12px">🚫</div>
      <h3 style="margin-bottom:8px">دسترسی محدود شده</h3>
      <p style="color:var(--text-muted)"><?= clean($spamErr) ?></p>
    </div>

    <?php elseif ($submitSuccess && $submitError !== 'PARTIAL_SAVED'): ?>
    <div class="success-screen" style="display:block">
      <div class="success-icon">✓</div>
      <h2 style="font-size:1.4rem;font-weight:800;margin-bottom:8px"><?= clean($form['thankyou_message'] ?: 'با تشکر از شرکت شما!') ?></h2>
      <?php if ($form['approval_required']): ?>
      <p style="color:var(--text-muted);font-size:0.88rem">پاسخ شما دریافت شد و پس از بررسی تأیید خواهد شد.</p>
      <?php endif; ?>
      <div class="tracking">کد پیگیری: <?= clean($trackingCode) ?></div>
      <?php if ($scoreResult !== null && $form['show_score']): ?>
      <div class="score-result">
        <div style="font-size:0.9rem;margin-bottom:4px">نتیجه آزمون شما</div>
        <div class="score-num"><?= $scoreResult ?></div>
        <div style="font-size:0.8rem;opacity:0.8">امتیاز کسب‌شده</div>
        <?php if ($form['passing_score']): ?>
        <div style="margin-top:8px;font-size:0.9rem;font-weight:700"><?= $scoreResult >= $form['passing_score'] ? '✓ قبول شدید' : '✕ قبول نشدید' ?></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php else: ?>

    <form method="POST" enctype="multipart/form-data" id="formEl" novalidate>
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="_action" value="submit" id="formAction">

      <?php
      $qNum = 0;
      foreach ($pages as $pageNum => $pageQuestions):
      ?>
      <div class="form-page <?= $pageNum === 1 ? 'active' : '' ?>" id="page_<?= $pageNum ?>">
        <?php foreach ($pageQuestions as $q):
          if (in_array($q['type'],['section_break','statement'])) {
            echo '<div style="border-top:2px solid var(--border);margin:16px 0;padding-top:16px">';
            if ($q['title'] !== 'section_break') echo '<div style="font-weight:700;font-size:1rem;margin-bottom:4px">' . clean($q['title']) . '</div>';
            if ($q['description']) echo '<div style="font-size:0.85rem;color:var(--text-muted)">' . clean($q['description']) . '</div>';
            echo '</div>';
            continue;
          }
          $qNum++;
          $savedVal = $resumeData[$q['id']] ?? '';
          $titlePiped = pipingReplace($q['title'], $resumeData ?? []);
        ?>
        <div class="question-wrap" data-qid="<?= $q['id'] ?>">
          <div class="q-label">
            <?php if ($form['show_question_numbers']): ?><span class="q-num"><?= $qNum ?></span><?php endif; ?>
            <?= clean($titlePiped) ?>
            <?php if ($q['is_required']): ?><span class="q-req">*</span><?php endif; ?>
          </div>
          <?php if ($q['description']): ?><div class="q-desc"><?= clean($q['description']) ?></div><?php endif; ?>

          <?php // ─── RENDER INPUT BY TYPE ───────────────────────────
          $name = 'q_' . $q['id'];
          switch ($q['type']):
            case 'short_text': case 'email': case 'phone': case 'number': case 'url': ?>
              <input type="<?= $q['type']==='short_text'?'text':$q['type'] ?>" name="<?= $name ?>" class="form-control-pub" placeholder="<?= clean($q['placeholder'] ?? '') ?>" value="<?= clean($savedVal) ?>" <?= $q['is_required']?'required':'' ?>>
            <?php break;
            case 'long_text': ?>
              <textarea name="<?= $name ?>" placeholder="<?= clean($q['placeholder'] ?? '') ?>" <?= $q['is_required']?'required':'' ?>><?= clean($savedVal) ?></textarea>
            <?php break;
            case 'date': ?>
              <input type="date" name="<?= $name ?>" value="<?= clean($savedVal) ?>" <?= $q['is_required']?'required':'' ?>>
            <?php break;
            case 'time': ?>
              <input type="time" name="<?= $name ?>" value="<?= clean($savedVal) ?>" <?= $q['is_required']?'required':'' ?>>
            <?php break;
            case 'dropdown': ?>
              <select name="<?= $name ?>" <?= $q['is_required']?'required':'' ?>>
                <option value="">انتخاب کنید</option>
                <?php foreach ($q['options'] as $o): ?>
                <option value="<?= clean($o['label']) ?>" <?= $savedVal===$o['label']?'selected':'' ?>><?= clean($o['label']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php break;
            case 'radio': ?>
              <div class="options-list">
                <?php foreach ($q['options'] as $o): ?>
                <label class="option-item <?= $savedVal===$o['label']?'selected':'' ?>">
                  <input type="radio" name="<?= $name ?>" value="<?= clean($o['label']) ?>" <?= $savedVal===$o['label']?'checked':'' ?> <?= $q['is_required']?'required':'' ?> onchange="markOption(this)">
                  <?= clean($o['label']) ?>
                </label>
                <?php endforeach; ?>
              </div>
            <?php break;
            case 'checkbox': case 'likert': ?>
              <div class="options-list">
                <?php $savedVals = $savedVal ? explode(', ', $savedVal) : []; ?>
                <?php foreach ($q['options'] as $o): ?>
                <label class="option-item <?= in_array($o['label'],$savedVals)?'selected':'' ?>">
                  <input type="checkbox" name="<?= $name ?>[]" value="<?= clean($o['label']) ?>" <?= in_array($o['label'],$savedVals)?'checked':'' ?> onchange="markOption(this)">
                  <?= clean($o['label']) ?>
                </label>
                <?php endforeach; ?>
              </div>
            <?php break;
            case 'rating': ?>
              <div class="stars-wrap" id="stars_<?= $q['id'] ?>">
                <input type="hidden" name="<?= $name ?>" id="star_val_<?= $q['id'] ?>" value="<?= $savedVal ?>">
                <?php for ($s = 1; $s <= ($q['scale_max'] ?: 5); $s++): ?>
                <span class="star-btn <?= $savedVal>=$s?'active':'' ?>" onclick="setStar(<?= $q['id'] ?>,<?= $s ?>,<?= $q['scale_max']??5 ?>)" data-val="<?= $s ?>">★</span>
                <?php endfor; ?>
              </div>
            <?php break;
            case 'linear_scale': ?>
              <div class="scale-wrap">
                <input type="hidden" name="<?= $name ?>" id="scale_val_<?= $q['id'] ?>" value="<?= $savedVal ?>">
                <div class="scale-nums">
                  <?php for ($s = ($q['scale_min']??1); $s <= ($q['scale_max']??10); $s++): ?>
                  <div class="scale-btn <?= $savedVal==$s?'active':'' ?>" onclick="setScale(<?= $q['id'] ?>,<?= $s ?>)"><?= $s ?></div>
                  <?php endfor; ?>
                </div>
                <?php if ($q['scale_min_label'] || $q['scale_max_label']): ?>
                <div class="scale-labels">
                  <span><?= clean($q['scale_min_label'] ?? '') ?></span>
                  <span><?= clean($q['scale_max_label'] ?? '') ?></span>
                </div>
                <?php endif; ?>
              </div>
            <?php break;
            case 'matrix': ?>
              <div style="overflow-x:auto">
                <table class="matrix-table">
                  <thead>
                    <tr>
                      <th></th>
                      <?php foreach ($q['options'] as $o): if (!$o['row_label']) echo '<th>' . clean($o['label']) . '</th>'; endforeach; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php $rows = array_filter($q['options'], fn($o)=>!empty($o['row_label']));
                    $cols = array_filter($q['options'], fn($o)=>empty($o['row_label']));
                    foreach ($rows as $row): ?>
                    <tr>
                      <td><?= clean($row['row_label']) ?></td>
                      <?php foreach ($cols as $col): ?>
                      <td><input type="radio" name="<?= $name . '_' . $row['id'] ?>" value="<?= clean($col['label']) ?>"></td>
                      <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php break;
            case 'file_upload': ?>
              <div class="file-drop" onclick="document.getElementById('file_<?= $q['id'] ?>').click()" id="fileDrop_<?= $q['id'] ?>">
                <div class="file-drop-icon">📎</div>
                <div class="file-drop-text">کلیک کنید یا فایل را اینجا بکشید</div>
                <div style="font-size:0.7rem;color:var(--text-muted);margin-top:4px">فرمت‌های مجاز: <?= clean($q['allowed_types']) ?> · حداکثر <?= $q['max_file_size'] ?>MB</div>
              </div>
              <input type="file" id="file_<?= $q['id'] ?>" name="<?= $name ?>" style="display:none" accept=".<?= str_replace(',',',.', $q['allowed_types']) ?>" onchange="showFileName(this,'fileDrop_<?= $q['id'] ?>')">
            <?php break;
          endswitch; ?>

          <div class="field-error" id="err_<?= $q['id'] ?>"></div>
        </div>
        <?php endforeach; // questions ?>
      </div>
      <?php endforeach; // pages ?>

      <?php if ($form['captcha_enabled']): ?>
      <div style="padding:0 32px 16px;display:flex;justify-content:flex-end">
        <div class="h-captcha" data-sitekey="<?= HCAPTCHA_SITE_KEY ?>"></div>
      </div>
      <?php endif; ?>

      <div class="form-nav" id="formNav">
        <?php if ($totalPages > 1): ?>
        <button type="button" class="btn-form btn-prev" id="btnPrev" onclick="prevPage()" style="display:none">← قبلی</button>
        <?php endif; ?>
        <?php if ($form['allow_save_resume']): ?>
        <button type="button" class="btn-save-later" onclick="saveLater()">💾 ذخیره و ادامه بعداً</button>
        <?php endif; ?>
        <?php if ($totalPages > 1): ?>
        <button type="button" class="btn-form btn-next" id="btnNext" onclick="nextPage()">بعدی ←</button>
        <?php endif; ?>
        <button type="submit" class="btn-form btn-submit" id="btnSubmit" <?= $totalPages > 1 ? 'style="display:none"' : '' ?>>
          <span id="submitSpinner" style="display:none;width:16px;height:16px;border:2px solid rgba(255,255,255,0.3);border-top-color:white;border-radius:50%;animation:spin 0.6s linear infinite;display:none"></span>
          ثبت پاسخ ✓
        </button>
      </div>
    </form>
    <?php endif; ?>

  </div>
</div>

<script>
let curPage = 1;
const totalPages = <?= $totalPages ?>;

function nextPage() {
  if (!validatePage(curPage)) return;
  if (curPage < totalPages) {
    document.getElementById('page_' + curPage).classList.remove('active');
    curPage++;
    document.getElementById('page_' + curPage).classList.add('active');
    updateNav();
    window.scrollTo({top:0,behavior:'smooth'});
  }
}
function prevPage() {
  if (curPage > 1) {
    document.getElementById('page_' + curPage).classList.remove('active');
    curPage--;
    document.getElementById('page_' + curPage).classList.add('active');
    updateNav();
    window.scrollTo({top:0,behavior:'smooth'});
  }
}
function updateNav() {
  const prev = document.getElementById('btnPrev');
  const next = document.getElementById('btnNext');
  const sub  = document.getElementById('btnSubmit');
  if (prev) prev.style.display = curPage > 1 ? '' : 'none';
  if (next) next.style.display = curPage < totalPages ? '' : 'none';
  if (sub)  sub.style.display  = curPage === totalPages ? '' : 'none';
  const fill = document.getElementById('progressFill');
  const txt  = document.getElementById('progressText');
  if (fill) fill.style.width = (curPage / totalPages * 100) + '%';
  if (txt)  txt.textContent = 'صفحه ' + curPage + ' از ' + totalPages;
}

function validatePage(pg) {
  let ok = true;
  document.querySelectorAll('#page_' + pg + ' [required]').forEach(el => {
    const wrap = el.closest('.question-wrap');
    const errEl = wrap ? document.getElementById('err_' + wrap.dataset.qid) : null;
    if (!el.value || (el.type === 'checkbox' && !document.querySelector('[name="'+el.name+'"]:checked'))) {
      if (errEl) errEl.textContent = '⚠ این فیلد الزامی است';
      el.style.borderColor = '#ef4444';
      ok = false;
    } else {
      if (errEl) errEl.textContent = '';
      el.style.borderColor = '';
    }
  });
  if (!ok) document.querySelector('#page_' + pg + ' [required]')?.scrollIntoView({behavior:'smooth',block:'center'});
  return ok;
}

document.getElementById('formEl')?.addEventListener('submit', function(e) {
  if (!validatePage(curPage)) { e.preventDefault(); return; }
  document.getElementById('submitSpinner').style.display = 'inline-block';
  document.getElementById('btnSubmit').disabled = true;
  document.getElementById('btnSubmit').style.opacity = '0.8';
});

function saveLater() {
  document.getElementById('formAction').value = 'save_partial';
  document.getElementById('formEl').submit();
}

function setStar(qid, val, max) {
  document.getElementById('star_val_' + qid).value = val;
  document.querySelectorAll('#stars_' + qid + ' .star-btn').forEach((s, i) =>
    s.classList.toggle('active', i < val));
}

function setScale(qid, val) {
  document.getElementById('scale_val_' + qid).value = val;
  document.querySelectorAll('[onclick*="setScale(' + qid + '"]').forEach(b =>
    b.classList.toggle('active', +b.textContent === val));
}

function markOption(el) {
  const wrap = el.closest('.options-list');
  if (el.type === 'radio') {
    wrap.querySelectorAll('.option-item').forEach(i => i.classList.remove('selected'));
  }
  el.closest('.option-item').classList.toggle('selected', el.checked);
}

function showFileName(input, dropId) {
  const drop = document.getElementById(dropId);
  if (input.files[0]) {
    drop.innerHTML = '<div class="file-drop-icon">✅</div><div class="file-drop-text" style="color:#10b981;font-weight:600">' + input.files[0].name + '</div>';
  }
}

// Drag & drop file
document.querySelectorAll('.file-drop').forEach(d => {
  d.addEventListener('dragover', e => { e.preventDefault(); d.classList.add('drag'); });
  d.addEventListener('dragleave', () => d.classList.remove('drag'));
  d.addEventListener('drop', e => {
    e.preventDefault(); d.classList.remove('drag');
    const inp = d.nextElementSibling;
    if (inp && e.dataTransfer.files[0]) { inp.files = e.dataTransfer.files; showFileName(inp, d.id); }
  });
});
</script>
</body>
</html>
