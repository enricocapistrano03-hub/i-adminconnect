<?php
// ==============================================================================
// i-AdminConnect Official SF10 / Form 137 Claim Stub
// Exact Taguig Science High School Word Template Format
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

// Parse structured_data JSON or fallback to legacy additional_notes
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

$stu_name = $sdata['full_name'] ?? $req['full_name'];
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
      background: #eff6ff;
      border: 1.5px solid #93c5fd;
      color: #1e40af;
      padding: 12px 16px;
      border-radius: 10px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      font-size: 0.84rem;
      line-height: 1.45;
    }

    /* Official Claim Stub Card (Exact TagSci Word Table Box Layout) */
    .stub-box {
      max-width: 720px;
      margin: 0 auto;
      background: #ffffff;
      border: 2px solid #0f172a;
      padding: 26px 32px 24px 32px;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
      position: relative;
    }
    .stub-header {
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      margin-bottom: 12px;
    }
    .stub-logo {
      position: absolute;
      left: 16px;
      top: 0;
      width: 72px;
      height: 72px;
      object-fit: contain;
    }
    .stub-header-text {
      text-align: center;
      line-height: 1.22;
    }
    .h-rep { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 10.5pt; }
    .h-dep { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 15.5pt; }
    .h-ncr { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 8.5pt; font-weight: 800; letter-spacing: 0.5px; margin-top: 2px; }
    .h-div { font-family: Tahoma, Arial, sans-serif; font-size: 8.5pt; font-weight: 700; }
    .h-sch { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 11.5pt; font-weight: 800; margin-top: 1px; }

    .stub-date-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-top: 10px;
      margin-bottom: 10px;
      font-size: 10pt;
    }
    .ref-pill {
      font-family: monospace;
      font-size: 9.5pt;
      font-weight: 800;
      background: #f1f5f9;
      padding: 2px 8px;
      border: 1px solid #cbd5e1;
      border-radius: 4px;
    }
    .underline-val {
      border-bottom: 1px solid #0f172a;
      display: inline-block;
      padding: 0 8px 1px 8px;
      font-weight: 700;
    }

    .stub-title {
      text-align: center;
      font-family: Arial, Helvetica, sans-serif;
      font-size: 13pt;
      font-weight: 900;
      letter-spacing: 0.6px;
      margin: 10px 0 16px 0;
      text-transform: uppercase;
    }

    .stub-fields {
      display: flex;
      flex-direction: column;
      gap: 10px;
      margin-bottom: 24px;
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
      margin-top: 26px;
      margin-bottom: 14px;
      flex-wrap: wrap;
    }
    .sig-block {
      text-align: center;
      min-width: 240px;
    }
    .sig-line {
      border-bottom: 1px solid #0f172a;
      height: 20px;
      margin-bottom: 3px;
    }
    .sig-caption {
      font-size: 8pt;
      font-family: Arial, Helvetica, sans-serif;
    }
    .release-date-block {
      font-size: 10.5pt;
      font-weight: 700;
    }
    .release-date-val {
      border-bottom: 1.5px solid #0f172a;
      padding: 0 10px 1px 10px;
      color: #1d4ed8;
    }

    .stub-note {
      font-size: 8pt;
      font-weight: 700;
      font-family: Arial, Helvetica, sans-serif;
      margin-bottom: 14px;
      color: #0f172a;
    }

    .processed-by-row {
      display: flex;
      justify-content: flex-end;
      margin-top: 10px;
    }
    .processed-block {
      text-align: center;
      min-width: 240px;
    }
    .processed-title {
      font-size: 11pt;
      font-weight: 700;
      text-align: left;
      margin-bottom: 12px;
    }
    .processed-name {
      border-bottom: 1px solid #0f172a;
      font-weight: 700;
      font-size: 10.5pt;
      padding: 0 8px 2px 8px;
      font-family: Arial, Helvetica, sans-serif;
      text-transform: uppercase;
    }

    @media print {
      body { background: #ffffff; padding: 0; }
      .screen-actions, .stub-info-banner { display: none !important; }
      .stub-box { box-shadow: none; max-width: 100%; border: 2px solid #000000; margin: 0; }
      .release-date-val { color: #000000; }
    }
    @media (max-width: 600px) {
      .stub-box { padding: 18px 16px; }
      .stub-logo { position: static; margin-bottom: 6px; width: 58px; height: 58px; }
      .stub-header { flex-direction: column; }
    }
  </style>
</head>
<body>

  <!-- Screen Action Bar -->
  <div class="screen-actions">
    <div style="display: flex; align-items: center; gap: 8px;">
      <a href="<?= $is_staff ? 'request_details.php?id=' . (int)$req['id'] : 'my_requests.php' ?>" class="btn-action btn-back">
        &laquo; <?= $is_staff ? 'Back to Details' : 'My Requests' ?>
      </a>
      <a href="dashboard.php" class="btn-action btn-back">Dashboard</a>
    </div>
    <button type="button" class="btn-action btn-print" onclick="window.print()">
      🖨️ Print Claim Stub
    </button>
  </div>

  <div class="stub-info-banner">
    🎫 <strong>TagSci SF10 / Form 137 Claim Stub:</strong> Maaari itong ipakita sa inyong smartphone o i-print ng mag-aaral pagdating sa nakatakdang <strong>Release Date</strong> sa Office of the Registrar (kasama ang Valid ID).
  </div>

  <!-- Exact TagSci SF10 / Form 137 Claim Stub -->
  <div class="stub-box">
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

    <div class="stub-date-row">
      <div>Ref No.: <span class="ref-pill"><?= htmlspecialchars($req['tracking_number']) ?></span></div>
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

    <div class="stub-note">
      Note: Release date will automatically be moved to the nearest working day in case of holiday/suspension.
    </div>

    <div class="processed-by-row">
      <div class="processed-block">
        <div class="processed-title">Processed by:</div>
        <div class="processed-name"><?= htmlspecialchars($processed_by_str) ?></div>
      </div>
    </div>
  </div>

</body>
</html>
