<?php
// ==============================================================================
// i-AdminConnect Official SF10 / Form 137 Claim Stub
// Exact Taguig Science High School Word Template Format (Top-Centered DepEd Seal)
// Strictly View-Only for Students/Teachers (Printing & Screenshots Restricted to Admin/Registrar)
// ==============================================================================
require_once __DIR__ . '/config/db_conn.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$ref = trim($_GET['ref'] ?? '');
if (empty($ref)) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Error: Invalid Request Reference</h3><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

$stmt = $pdo->prepare("SELECT r.*, u.full_name, u.id_number, u.email as requester_email, u.role as requester_role, u.section, u.year_level, rt.name as request_type_name, rt.code as request_type_code 
    FROM requests r
    JOIN users u ON r.user_id = u.id
    JOIN request_types rt ON r.request_type_id = rt.id
    WHERE r.tracking_number = ? LIMIT 1");
$stmt->execute([$ref]);
$req = $stmt->fetch();

if (!$req) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Error: Request Record Not Found</h3><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

$curr_user_id = (int)$_SESSION['user_id'];
$curr_user_role = strtolower($_SESSION['role'] ?? 'student');
$is_staff = in_array($curr_user_role, ['admin', 'registrar']);

if (!$is_staff && $curr_user_id !== (int)$req['user_id']) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Access Denied</h3><p>You are not authorized to view this SF10/Form 137 Claim Stub.</p><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

$sdata = [];
if (!empty($req['structured_data'])) {
    $dec = json_decode($req['structured_data'], true);
    if (is_array($dec)) $sdata = $dec;
}
$notes_raw = $req['additional_notes'] ?? '';

function stub_extract($text, $label) {
    if (preg_match('/•\s*' . preg_quote($label, '/') . ':\s*(.+)/i', $text, $m)) {
        return trim($m[1]);
    }
    return '';
}

$stu_name = preg_replace('/\([^)]*\)?/', '', (string)($sdata['full_name'] ?? $req['full_name']));
$stu_name = trim(preg_replace('/\s+/', ' ', $stu_name));

$recent_sec = $sdata['recent_section'] ?? (stub_extract($notes_raw, 'Recent Section') ?: stub_extract($notes_raw, 'Section / Strand') ?: ($req['section'] ?: ''));
$grad_yr = $sdata['year_graduated'] ?? stub_extract($notes_raw, 'Year Graduated / Last SY');
$last_sy_section = '';
if (!empty($grad_yr) && !empty($recent_sec)) {
    $last_sy_section = "SY " . (((int)$grad_yr) - 1) . "-{$grad_yr} / {$recent_sec}";
} elseif (!empty($recent_sec)) {
    $last_sy_section = $recent_sec;
} elseif (!empty($grad_yr)) {
    $last_sy_section = "SY " . (((int)$grad_yr) - 1) . "-{$grad_yr}";
} else {
    $last_sy_section = ($req['year_level'] ? $req['year_level'] . ' - ' : '') . ($req['section'] ?: '—');
}

$current_school = $sdata['transferee_school'] ?? (stub_extract($notes_raw, 'Specific School / Transferee University') ?: stub_extract($notes_raw, 'Destination / Purpose') ?: $req['purpose']);
$course_val = $sdata['course'] ?? (stub_extract($notes_raw, 'Course') ?: '');
if (empty($course_val)) {
    $course_val = 'N/A (JHS / SHS)';
}

$date_filed = date('F j, Y', strtotime($req['created_at']));
$release_date_str = !empty($req['pickup_date']) ? date('F j, Y', strtotime($req['pickup_date'])) : 'Pending Registrar Schedule';
$processed_by_str = !empty($req['processed_by']) ? $req['processed_by'] : 'Pending Processing';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SF10/Form 137 Claim Stub — <?= htmlspecialchars($req['tracking_number']) ?></title>
  <link rel="icon" type="image/png" href="assets/logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800&family=UnifrakturMaguntia&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: "Times New Roman", Times, Georgia, serif;
      background: #e2e8f0;
      color: #0f172a;
      padding: 24px 16px 50px 16px;
    }
    .screen-actions {
      max-width: 720px;
      margin: 0 auto 16px auto;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .btn-action {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 9px 18px;
      border-radius: 9px;
      font-size: 0.86rem;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      border: none;
      transition: all 0.15s ease;
    }
    .btn-print { background: #16a34a; color: #ffffff; box-shadow: 0 3px 10px rgba(22, 163, 74, 0.25); }
    .btn-print:hover { background: #15803d; }
    .btn-back { background: #ffffff; color: #334155; border: 1.5px solid #cbd5e1; }
    .btn-back:hover { background: #f1f5f9; }

    .stub-info-banner {
      max-width: 720px;
      margin: 0 auto 14px auto;
      background: <?= $is_staff ? '#eff6ff' : '#fef2f2' ?>;
      border: 1.5px solid <?= $is_staff ? '#93c5fd' : '#fca5a5' ?>;
      color: <?= $is_staff ? '#1e40af' : '#991b1b' ?>;
      padding: 12px 16px;
      border-radius: 10px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      font-size: 0.84rem;
      line-height: 1.45;
    }

    /* Official Claim Stub Card (Exact TagSci Word Template Box with Top-Centered DepEd Seal) */
    .stub-box {
      max-width: 720px;
      margin: 0 auto;
      background: #ffffff;
      border: 2px solid #0f172a;
      padding: 20px 30px 24px 30px;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
      position: relative;
      overflow: hidden;
    }
    .stub-header {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding-bottom: 8px;
      border-bottom: 2px solid #0f172a;
      margin-bottom: 10px;
    }
    .stub-logo {
      width: 64px;
      height: 64px;
      object-fit: contain;
      margin-bottom: 4px;
    }
    .stub-header-text {
      text-align: center;
      line-height: 1.22;
    }
    .h-rep { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 11pt; }
    .h-dep { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 16pt; }
    .h-ncr { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 8.5pt; font-weight: 800; letter-spacing: 0.5px; margin-top: 2px; }
    .h-div { font-family: Tahoma, Arial, sans-serif; font-size: 8.5pt; font-weight: 700; }
    .h-sch { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 12pt; font-weight: 800; margin-top: 1px; }

    .stub-date-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-top: 6px;
      margin-bottom: 8px;
      font-size: 10pt;
    }
    .ref-pill {
      font-family: monospace;
      font-size: 9pt;
      font-weight: 800;
      background: #f1f5f9;
      padding: 2px 8px;
      border: 1px solid #cbd5e1;
      border-radius: 4px;
    }
    .underline-val {
      border-bottom: 1px solid #0f172a;
      display: inline-block;
      padding: 0 10px 1px 10px;
      font-weight: 700;
    }

    .stub-title {
      text-align: center;
      font-family: Arial, Helvetica, sans-serif;
      font-size: 12.5pt;
      font-weight: 900;
      letter-spacing: 0.5px;
      margin: 8px 0 14px 0;
      text-transform: uppercase;
    }

    .stub-fields {
      display: flex;
      flex-direction: column;
      gap: 9px;
      margin-bottom: 20px;
      font-size: 11pt;
    }
    .field-row {
      display: flex;
      align-items: baseline;
      gap: 8px;
    }
    .field-label {
      white-space: nowrap;
      font-weight: 400;
    }
    .field-line {
      flex: 1;
      border-bottom: 1px solid #0f172a;
      font-weight: 700;
      padding: 0 6px 1px 6px;
      min-height: 20px;
      font-family: Arial, Helvetica, sans-serif;
      font-size: 10.5pt;
    }

    .stub-sig-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 20px;
      margin-top: 22px;
      margin-bottom: 14px;
      flex-wrap: wrap;
    }
    .sig-block {
      text-align: center;
      min-width: 240px;
    }
    .sig-line {
      border-bottom: 1px solid #0f172a;
      height: 18px;
      margin-bottom: 3px;
    }
    .sig-caption {
      font-size: 8.5pt;
    }
    .release-date-block {
      font-size: 11.5pt;
      font-weight: 700;
    }
    .release-date-val {
      border-bottom: 1.5px solid #0f172a;
      padding: 0 10px 1px 10px;
      color: #1d4ed8;
    }

    /* Bottom Row matching Screenshot 4: Rectangular Boxed Note (left) & Processed by (right) */
    .stub-bottom-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 20px;
      margin-top: 12px;
      flex-wrap: wrap;
    }
    .stub-note-boxed {
      border: 1px solid #0f172a;
      padding: 7px 10px;
      max-width: 365px;
      font-size: 8.5pt;
      line-height: 1.35;
      color: #0f172a;
    }
    .processed-block {
      text-align: center;
      min-width: 240px;
    }
    .processed-title {
      font-size: 11.5pt;
      font-weight: 700;
      text-align: left;
      margin-bottom: 18px;
    }
    .processed-name {
      border-bottom: 1.5px solid #0f172a;
      font-weight: 700;
      font-size: 10.5pt;
      padding: 0 8px 2px 8px;
      font-family: Arial, Helvetica, sans-serif;
      text-transform: uppercase;
    }

    <?php if (!$is_staff): ?>
    .no-select-zone {
      -webkit-user-select: none;
      -moz-user-select: none;
      -ms-user-select: none;
      user-select: none;
      -webkit-touch-callout: none;
    }
    .stub-box.privacy-blur {
      filter: blur(20px) brightness(0.6);
    }
    .privacy-shield-banner {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 999999;
      background: rgba(15, 23, 42, 0.92);
      color: #ffffff;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: 24px;
      font-family: sans-serif;
    }
    .watermark-overlay {
      position: absolute;
      inset: 0;
      pointer-events: none;
      z-index: 50;
      display: flex;
      flex-direction: column;
      justify-content: space-around;
      align-items: center;
      overflow: hidden;
      opacity: 0.14;
    }
    .watermark-line {
      transform: rotate(-24deg);
      font-size: 1.25rem;
      font-weight: 900;
      color: #b91c1c;
      letter-spacing: 3px;
      white-space: nowrap;
      text-transform: uppercase;
      font-family: sans-serif;
      border: 2.5px solid #b91c1c;
      padding: 4px 18px;
      border-radius: 8px;
    }
    .print-blocked-msg { display: none; }
    @media print {
      body * { display: none !important; }
      .print-blocked-msg {
        display: block !important;
        text-align: center;
        padding: 60px 20px;
        font-family: sans-serif;
        color: #991b1b;
        font-size: 16pt;
        font-weight: bold;
      }
    }
    <?php else: ?>
    .print-blocked-msg { display: none; }
    @page {
      size: A4 portrait;
      margin: 10mm 12mm;
    }
    @media print {
      html, body {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
      }
      .screen-actions, .stub-info-banner { display: none !important; }
      .stub-box {
        box-shadow: none !important;
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
        border: 2px solid #000000 !important;
        margin: 0 auto !important;
        break-inside: avoid;
      }
      .release-date-val { color: #000000; }
    }
    <?php endif; ?>

    @media (max-width: 600px) {
      .stub-box { padding: 18px 16px; }
    }
  </style>
</head>
<body class="<?= !$is_staff ? 'no-select-zone' : '' ?>">

  <div class="print-blocked-msg">
    ⛔ PRINTING DISABLED BY SCHOOL POLICY<br><br>
    Official documents and claim stubs cannot be printed online by students.<br>
    Please view and present your schedule or claim directly at Taguig Science High School Office of the Registrar.
  </div>

  <?php if (!$is_staff): ?>
    <div id="privacy-shield-banner" class="privacy-shield-banner">
      <div>
        <div style="font-size: 3rem; margin-bottom: 12px;">🔒</div>
        <h2 style="margin: 0 0 8px 0;">View Protected (Anti-Screenshot &amp; Anti-Print Mode)</h2>
        <p style="max-width: 480px; margin: 0 auto 18px auto; color: #cbd5e1; line-height: 1.5;">
          Naka-blur ang Claim Stub habang wala sa aktibong window upang maiwasan ang screen capture. I-click pabalik ang pahinang ito upang makita ang schedule.
        </p>
      </div>
    </div>
  <?php endif; ?>

  <!-- Screen Action Bar -->
  <div class="screen-actions">
    <div style="display: flex; align-items: center; gap: 8px;">
      <a href="<?= $is_staff ? 'request_details.php?id=' . (int)$req['id'] : 'my_requests.php' ?>" class="btn-action btn-back">
        &laquo; <?= $is_staff ? 'Back to Details' : 'My Requests' ?>
      </a>
      <a href="dashboard.php" class="btn-action btn-back">Dashboard</a>
    </div>
    <?php if ($is_staff): ?>
      <button type="button" class="btn-action btn-print" onclick="window.print()">
        🖨️ Print Claim Stub
      </button>
    <?php else: ?>
      <span style="background: #fee2e2; color: #991b1b; padding: 6px 14px; border-radius: 20px; font-size: 0.78rem; font-weight: 800; border: 1px solid #fca5a5;">
        🔒 View-Only Mode (No Print / No Screenshot)
      </span>
    <?php endif; ?>
  </div>

  <div class="stub-info-banner">
    <?php if ($is_staff): ?>
      🎫 <strong>Registrar / Admin Copy:</strong> Maaari ninyong i-edit direkta ang anumang field kung kinakailangan o i-click ang <strong>Print Claim Stub</strong> para sa hard copy.
    <?php else: ?>
      🔒 <strong>TagSci SF10 / Form 137 Claim Stub (View Only):</strong> Puro pagtingin (View-Only) lamang ito base sa patakaran ng School Head. <strong>Ipinagbabawal ang pag-print o pag-screenshot.</strong> Ipakita lamang ang portal screen na ito sa <strong>Office of the Registrar</strong> kasama ang inyong Valid ID pagdating ng nakatakdang <strong>Release Date</strong>.<br>
      <span style="color: #92400e; font-weight: 700; display: inline-block; margin-top: 5px; line-height: 1.4;">Note: PLEASE OBSERVE PROPER DRESS CODE<br>No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.</span>
    <?php endif; ?>
  </div>

  <!-- Exact TagSci SF10 / Form 137 Claim Stub -->
  <div id="stub-box" class="stub-box">
    <?php if (!$is_staff): ?>
      <div class="watermark-overlay">
        <div class="watermark-line">VIEW ONLY &bull; NO PRINT / NO SCREENSHOT</div>
        <div class="watermark-line">TAGUIG SCIENCE HIGH SCHOOL REGISTRAR</div>
      </div>
    <?php endif; ?>

    <!-- Top-Centered DepEd Seal Header matching Original Word Template -->
    <div class="stub-header">
      <img src="assets/templates/deped_seal_stub.png" alt="DepEd Seal" class="stub-logo">
      <div class="stub-header-text">
        <div class="h-rep">Republic of the Philippines</div>
        <div class="h-dep">Department of Education</div>
        <div class="h-ncr">NATIONAL CAPITAL REGION</div>
        <div class="h-div">SCHOOLS DIVISION OF TAGUIG CITY AND PATEROS</div>
        <div class="h-sch">TAGUIG SCIENCE HIGH SCHOOL</div>
      </div>
    </div>

    <?php
      $verify_qr_url = 'https://iadminconnect.com/verify.php?ref=' . urlencode($req['tracking_number']);
      $qr_img_src = 'https://api.qrserver.com/v1/create-qr-code/?size=70x70&data=' . urlencode($verify_qr_url);
    ?>
    <div class="stub-date-row">
      <div style="display: flex; align-items: center; gap: 10px;">
        <img src="<?= htmlspecialchars($qr_img_src) ?>" alt="QR Verify" title="Scan to Verify Claim Stub" style="width: 52px; height: 52px; border: 1px solid #cbd5e1; padding: 2px; border-radius: 4px; background: #fff;" onerror="this.style.display='none'">
        <div>Ref No.: <span class="ref-pill"><?= htmlspecialchars($req['tracking_number']) ?></span></div>
      </div>
      <div>DATE: <span class="underline-val"><?= htmlspecialchars($date_filed) ?></span></div>
    </div>

    <div class="stub-title">SF10/FORM 137 CLAIM STUB</div>

    <div class="stub-fields" <?= $is_staff ? 'contenteditable="true" title="Registrar: Maaaring i-edit kung may dagdag na impormasyon"' : '' ?>>
      <div class="field-row">
        <span class="field-label">Name of Student:</span>
        <span class="field-line"><?= htmlspecialchars($stu_name) ?></span>
      </div>
      <div class="field-row">
        <span class="field-label">Last S.Y. and Section Attended:</span>
        <span class="field-line"><?= htmlspecialchars($last_sy_section) ?></span>
      </div>
      <div class="field-row">
        <span class="field-label">Current School:</span>
        <span class="field-line"><?= htmlspecialchars($current_school) ?></span>
      </div>
      <div class="field-row">
        <span class="field-label">Course:</span>
        <span class="field-line"><?= htmlspecialchars($course_val) ?></span>
      </div>
    </div>

    <div class="stub-sig-row">
      <div class="sig-block">
        <div class="sig-line"></div>
        <div class="sig-caption">Name over Signature of the Student/Representative</div>
      </div>
      <div class="release-date-block">
        Release Date: <span class="release-date-val"><?= htmlspecialchars($release_date_str) ?></span>
      </div>
    </div>

    <div class="stub-bottom-row">
      <div class="stub-note-boxed">
        <strong>Note:</strong> Release date will automatically be moved to the nearest working day in case of holiday/suspension.<br>
        <span style="display: inline-block; margin-top: 4px;"><strong>Note: PLEASE OBSERVE PROPER DRESS CODE</strong><br>No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.</span>
      </div>
      <div class="processed-block">
        <div class="processed-title">Processed by:</div>
        <div class="processed-name"><?= htmlspecialchars($processed_by_str) ?></div>
      </div>
    </div>
  </div>

  <?php if (!$is_staff): ?>
  <script>
    const stubEl = document.getElementById('stub-box');
    const shieldEl = document.getElementById('privacy-shield-banner');

    function activatePrivacyBlur() {
      if (stubEl) stubEl.classList.add('privacy-blur');
      if (shieldEl) shieldEl.style.display = 'flex';
    }
    function deactivatePrivacyBlur() {
      if (stubEl) stubEl.classList.remove('privacy-blur');
      if (shieldEl) shieldEl.style.display = 'none';
    }

    window.addEventListener('blur', activatePrivacyBlur);
    window.addEventListener('focus', deactivatePrivacyBlur);
    document.addEventListener('visibilitychange', function() {
      if (document.hidden) activatePrivacyBlur();
      else deactivatePrivacyBlur();
    });

    document.addEventListener('contextmenu', e => e.preventDefault());
    document.addEventListener('copy', e => e.preventDefault());
    document.addEventListener('cut', e => e.preventDefault());
    document.addEventListener('dragstart', e => e.preventDefault());

    document.addEventListener('keyup', function(e) {
      if (e.key === 'PrintScreen' || e.keyCode === 44) {
        activatePrivacyBlur();
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText('Screenshot disabled per TagSci School Head Policy.').catch(() => {});
        }
        alert('Bawal ang pag-screenshot o pag-print base sa patakaran ng School Head. View-only lamang ito.');
        deactivatePrivacyBlur();
      }
    });

    document.addEventListener('keydown', function(e) {
      const k = (e.key || '').toLowerCase();
      if (
        e.key === 'PrintScreen' || e.keyCode === 44 ||
        e.key === 'F12' ||
        ((e.ctrlKey || e.metaKey) && ['p', 's', 'c', 'u'].includes(k)) ||
        ((e.ctrlKey || e.metaKey) && e.shiftKey && ['s', 'i', 'j', 'c'].includes(k)) ||
        (e.metaKey && e.shiftKey && k === 's')
      ) {
        e.preventDefault();
        activatePrivacyBlur();
        alert('Bawal ang pag-print, pag-save, o pag-screenshot base sa patakaran ng School Head. View-only lamang ito.');
        setTimeout(deactivatePrivacyBlur, 600);
      }
    });
  </script>
  <?php endif; ?>

</body>
</html>
