<?php
// ==============================================================================
// i-AdminConnect Official Document Template Generator, Viewer & In-Line Editor
// Matches Taguig Science High School Official MS Word Layouts
// Enforces School Head Delimitation: Option B (View-Only for Requester, No Print)
// ==============================================================================
require_once __DIR__ . '/config/db_conn.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$curr_user_id = (int)$_SESSION['user_id'];
$curr_user_role = strtolower($_SESSION['role'] ?? 'student');
$curr_user_name = $_SESSION['full_name'] ?? 'Staff';
$is_staff = in_array($curr_user_role, ['admin', 'registrar']);

$ref = trim($_GET['ref'] ?? ($_POST['ref'] ?? ''));
if (empty($ref)) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Missing Request Reference</h3><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

$stmt = $pdo->prepare("SELECT r.*, u.full_name, u.id_number, u.email as requester_email, u.role as requester_role, u.section, u.year_level, rt.name as request_type_name, rt.code as request_type_code 
    FROM requests r
    JOIN users u ON r.user_id = u.id
    JOIN request_types rt ON r.request_type_id = rt.id
    WHERE r.tracking_number = ? LIMIT 1");
$stmt->execute([$ref]);
$req = $stmt->fetch();

if (!$req) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Request Record Not Found</h3><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

// Access control: Staff or Owner only
if (!$is_staff && $curr_user_id !== (int)$req['user_id']) {
    die("<div style='font-family: sans-serif; padding: 30px; text-align: center; color: #dc2626;'><h3>Access Denied</h3><p>You are not authorized to view this document draft.</p><p><a href='dashboard.php'>&laquo; Return to Dashboard</a></p></div>");
}

// Handle Staff Save / Reset / Word Export
$save_alert = '';
if ($is_staff && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $post_action = $_POST['doc_action'] ?? '';
    if ($post_action === 'save_draft') {
        $edited_html = $_POST['edited_html'] ?? '';
        // Strip dangerous script tags while preserving formatting
        $clean_html = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $edited_html);
        $pdo->prepare("UPDATE requests SET edited_document_html = ?, processed_by = COALESCE(processed_by, ?) WHERE id = ?")
            ->execute([$clean_html, $curr_user_name, $req['id']]);
        log_audit_action($pdo, $curr_user_name, strtoupper($curr_user_role), "Edited and saved official document draft for {$req['tracking_number']} ({$req['request_type_name']})");
        $req['edited_document_html'] = $clean_html;
        $save_alert = "✅ Document changes successfully saved! Both staff and requester will now see this updated version.";
    } elseif ($post_action === 'reset_draft') {
        $pdo->prepare("UPDATE requests SET edited_document_html = NULL WHERE id = ?")->execute([$req['id']]);
        log_audit_action($pdo, $curr_user_name, strtoupper($curr_user_role), "Reset document draft to auto-generated template for {$req['tracking_number']}");
        $req['edited_document_html'] = null;
        $save_alert = "🔄 Document draft has been reset to the fresh auto-generated TagSci template.";
    }
}

// Parse structured_data JSON or fallback to legacy additional_notes parsing
$data = [];
if (!empty($req['structured_data'])) {
    $decoded = json_decode($req['structured_data'], true);
    if (is_array($decoded)) $data = $decoded;
}

$notes_raw = $req['additional_notes'] ?? '';
$doc_code = $req['request_type_code'] ?? '';
if (empty($doc_code)) {
    $n = strtolower($req['request_type_name'] ?? '');
    if (strpos($n, 'employment') !== false) $doc_code = 'COE';
    elseif (strpos($n, 'good moral') !== false) $doc_code = 'GMC';
    elseif (strpos($n, 'rating') !== false) $doc_code = 'CR';
    elseif (strpos($n, 'enrollment') !== false) $doc_code = 'COE_ST';
    elseif (strpos($n, 'grades') !== false) $doc_code = 'COG';
    elseif (strpos($n, 'service record') !== false) $doc_code = 'SR';
}

// Helper for ordinal date (e.g., 5th, 22nd, 1st)
function ordinal_day($day) {
    $d = (int)$day;
    if (!in_array(($d % 100), [11, 12, 13])) {
        switch ($d % 10) {
            case 1: return $d . 'st';
            case 2: return $d . 'nd';
            case 3: return $d . 'rd';
        }
    }
    return $d . 'th';
}

// Extract helper fields with graceful fallbacks from additional_notes
function extract_bullet($text, $label) {
    if (preg_match('/•\s*' . preg_quote($label, '/') . ':\s*(.+)/i', $text, $m)) {
        return trim($m[1]);
    }
    return '';
}

function sanitize_person_name($name) {
    // Remove test role tags like "(TEACHER V)" or unclosed "(TEACHER V"
    $clean = preg_replace('/\([^)]*\)?/', '', (string)$name);
    return trim(preg_replace('/\s+/', ' ', $clean));
}

function format_last_name($full_name) {
    $clean = sanitize_person_name($full_name);
    if (strpos($clean, ',') !== false) {
        return trim(explode(',', $clean)[0]);
    }
    $parts = preg_split('/\s+/', $clean);
    return end($parts) ?: $clean;
}

$issue_ts = time();
$issue_date_full = date('F j, Y', $issue_ts);
$issue_day_ord = ordinal_day(date('j', $issue_ts));
$issue_month_year = date('F Y', $issue_ts);

// Build auto-generated document body HTML if not yet manually saved
$auto_body_html = '';
$with_comp_notice = false;

if ($doc_code === 'COE') {
    $sal = $data['salutation'] ?? (extract_bullet($notes_raw, 'Title / Salutation') ?: 'Mr.');
    $sal_upper = strtoupper($sal);
    $emp_name = sanitize_person_name($data['full_name'] ?? (extract_bullet($notes_raw, 'Full Name') ?: $req['full_name']));
    $emp_name_upper = strtoupper($emp_name);
    $emp_num = $data['emp_number'] ?? (extract_bullet($notes_raw, 'Employee Number') ?: ($req['id_number'] ?: '________'));
    $emp_pos = $data['position'] ?? (extract_bullet($notes_raw, 'Position') ?: 'Teacher I');
    $emp_sg = strtolower($data['salary_grade'] ?? (extract_bullet($notes_raw, 'Salary Grade') ?: 'SG 11'));
    $emp_sg_formatted = str_replace('sg ', 'salary grade ', $emp_sg);
    $emp_step = $data['step'] ?? (extract_bullet($notes_raw, 'Step') ?: 'Step 1');
    $date_hired_raw = $data['date_hired'] ?? extract_bullet($notes_raw, 'Date Hired');
    $date_hired_fmt = (!empty($date_hired_raw) && strtotime($date_hired_raw)) ? date('F d, Y', strtotime($date_hired_raw)) : ($date_hired_raw ?: '____________');
    $with_comp = $data['with_compensation'] ?? extract_bullet($notes_raw, 'With Compensation');
    if (strtolower($with_comp) === 'yes') {
        $with_comp_notice = true;
    }

    $last_name = ucwords(strtolower(format_last_name($emp_name)));
    $pronoun_obj = (stripos($sal, 'Ms') !== false || stripos($sal, 'Mrs') !== false) ? 'her' : 'him';
    $purpose_raw = trim($data['purpose'] ?? $req['purpose']);
    $purpose_clause = !empty($purpose_raw)
        ? htmlspecialchars($purpose_raw) . ", or <u>whatever legal purpose may serve {$pronoun_obj} best</u>"
        : "<u>whatever legal purpose may serve {$pronoun_obj} best</u>";

    $auto_body_html = '
      <p style="text-align: right; margin: 0 0 26px 0; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt;">' . htmlspecialchars($issue_date_full) . '</p>
      <h2 style="text-align: center; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 17pt; font-weight: 700; font-style: italic; margin: 0 0 28px 0; letter-spacing: 0.5px;">CERTIFICATION OF EMPLOYMENT</h2>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 20px 0;">
        This is to certify that <strong>' . htmlspecialchars($sal_upper . ' ' . $emp_name_upper) . '</strong> is an employee of Taguig Science High School since ' . htmlspecialchars($date_hired_fmt) . ', to present, holding a regular permanent position as ' . htmlspecialchars($emp_pos . ' ' . $emp_step) . ', ' . htmlspecialchars($emp_sg_formatted) . ' with employee number ' . htmlspecialchars($emp_num) . '.
      </p>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 56px 0;">
        This certification is issued upon the request of ' . htmlspecialchars($sal . ' ' . $last_name) . ' for ' . $purpose_clause . '.
      </p>
      <div style="text-align: center; margin-top: 48px; font-family: \'Bookman Old Style\', Georgia, serif;">
        <div style="font-weight: 700; font-size: 11.5pt; text-transform: uppercase;">DONALD S. BRUNO</div>
        <div style="font-size: 11pt;">Principal II</div>
      </div>
    ';

} elseif ($doc_code === 'GMC') {
    $stu_name = sanitize_person_name($data['full_name'] ?? (extract_bullet($notes_raw, 'Full Name') ?: $req['full_name']));
    $stu_name_upper = strtoupper($stu_name);
    $stu_sex = $data['sex'] ?? (extract_bullet($notes_raw, 'Sex') ?: 'Male');
    $pronoun_poss = (strtolower($stu_sex) === 'female') ? 'her' : 'his';
    $sec_strand = $data['section_strand'] ?? (extract_bullet($notes_raw, 'Section / Strand') ?: ($req['section'] ?: 'Grade 12'));
    $status_raw = $data['status'] ?? extract_bullet($notes_raw, 'Student Status');
    $is_grad = (stripos($status_raw, 'Graduated') !== false || stripos($status_raw, 'Alumnus') !== false);
    $grad_yr = $data['year_graduated'] ?? '';
    $grad_date_raw = $data['graduation_date'] ?? '';
    $grad_date_fmt = (!empty($grad_date_raw) && strtotime($grad_date_raw))
        ? date('F j, Y', strtotime($grad_date_raw))
        : (!empty($grad_yr) ? "March 31, {$grad_yr}" : "March 31, " . date('Y'));
    $purpose_upper = strtoupper($data['purpose_school'] ?? (extract_bullet($notes_raw, 'Destination / Purpose') ?: $req['purpose']));

    if ($is_grad) {
        $track_desc = $sec_strand;
        if (stripos($sec_strand, 'STEM') !== false && stripos($sec_strand, 'Academic Track') === false) {
            $track_desc = "Grade-12 Senior High School student of Academic Track: STEM STRAND";
        } elseif (stripos($sec_strand, 'ABM') !== false && stripos($sec_strand, 'Academic Track') === false) {
            $track_desc = "Grade-12 Senior High School student of Academic Track: ABM STRAND";
        } elseif (stripos($sec_strand, 'HUMSS') !== false && stripos($sec_strand, 'Academic Track') === false) {
            $track_desc = "Grade-12 Senior High School student of Academic Track: HUMSS STRAND";
        }

        $p1 = "This is to certify that <strong><u>" . htmlspecialchars($stu_name_upper) . "</u></strong> " . htmlspecialchars($track_desc) . ", had graduated in this Institution last " . htmlspecialchars($grad_date_fmt) . ".";
    } else {
        $cur_y = (int)date('Y');
        $cur_m = (int)date('n');
        $sy_start = ($cur_m >= 6) ? $cur_y : ($cur_y - 1);
        $current_sy = "{$sy_start}-" . ($sy_start + 1);
        $p1 = "This is to certify that <strong><u>" . htmlspecialchars($stu_name_upper) . "</u></strong> is a " . htmlspecialchars($sec_strand) . " student in this Institution for the School Year " . htmlspecialchars($current_sy) . ".";
    }

    $auto_body_html = '
      <h2 style="text-align: center; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 19pt; font-weight: 700; font-style: italic; margin: 14px 0 34px 0; letter-spacing: 5px;">C E R T I F I C A T I O N</h2>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 18px 0;">
        ' . $p1 . '
      </p>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 18px 0;">
        This is to further certify that the above-mentioned student has not been subjected to any disciplinary action during ' . htmlspecialchars($pronoun_poss) . ' stay in this school.
      </p>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 54px 0;">
        This certification is issued on the ' . htmlspecialchars($issue_day_ord) . ' day of ' . htmlspecialchars($issue_month_year) . ' at Taguig Science High School (TSHS), Barangay San Miguel, Taguig City, for <strong><u>' . htmlspecialchars($purpose_upper) . '</u></strong>.
      </p>
      <div style="text-align: center; margin-top: 52px; font-family: \'Bookman Old Style\', Georgia, serif;">
        <div style="font-weight: 700; font-size: 11.5pt; text-transform: uppercase;">VIRGINIA V. BAYANI</div>
        <div style="font-size: 11pt;">Guidance Coordinator</div>
      </div>
    ';

} elseif ($doc_code === 'CR') {
    $sal = $data['salutation'] ?? 'Ms.';
    $fac_name = sanitize_person_name($data['full_name'] ?? $req['full_name']);
    $fac_name_upper = strtoupper($fac_name);
    $fac_pos = $data['position'] ?? 'Teacher II';
    $yrs_count = (int)($data['years_count'] ?? 3);
    $yrs_word = ($yrs_count === 2) ? 'two' : 'three';
    $last_name = ucwords(strtolower(format_last_name($fac_name)));
    $pronoun_obj = (stripos($sal, 'Mr') !== false) ? 'him' : 'her';

    $ratings_rows = $data['ratings'] ?? [];
    if (empty($ratings_rows) && !empty($notes_raw)) {
        // Parse legacy bullet lines "• SY 2022–2023: 4.32"
        if (preg_match_all('/•\s*SY\s*([^\:]+):\s*([0-9.]+)/i', $notes_raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $sc = (float)$m[2];
                $desc = ($sc >= 4.500) ? 'Outstanding' : (($sc >= 3.500) ? 'Very Satisfactory' : 'Satisfactory');
                $ratings_rows[] = ['sy' => trim($m[1]), 'score' => number_format($sc, 3), 'desc' => $desc];
            }
            $yrs_count = count($ratings_rows);
            $yrs_word = ($yrs_count === 2) ? 'two' : 'three';
        }
    }

    $table_rows_html = '';
    foreach ($ratings_rows as $rr) {
        $table_rows_html .= '
          <tr>
            <td style="border: 1px solid #0f172a; padding: 7px 14px; text-align: center;">' . htmlspecialchars($rr['sy']) . '</td>
            <td style="border: 1px solid #0f172a; padding: 7px 14px; text-align: center;">' . htmlspecialchars($rr['score']) . '</td>
            <td style="border: 1px solid #0f172a; padding: 7px 14px; text-align: center;">' . htmlspecialchars($rr['desc']) . '</td>
          </tr>
        ';
    }

    $auto_body_html = '
      <p style="text-align: right; margin: 0 0 22px 0; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt;">' . htmlspecialchars($issue_date_full) . '</p>
      <h2 style="text-align: center; font-family: \'Algerian\', \'Bookman Old Style\', Georgia, serif; font-size: 20pt; font-weight: 400; margin: 0 0 24px 0; letter-spacing: 5px;">CERTIFICATION</h2>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt; line-height: 1.8; margin: 0 0 18px 0;">
        This is to certify that to this date and upon verification with the records, <strong>' . htmlspecialchars($fac_name_upper) . '</strong> ' . htmlspecialchars($fac_pos) . ', has the following Performance Ratings for the last ' . htmlspecialchars($yrs_word) . ' school years.
      </p>
      <table style="width: 86%; margin: 0 auto 22px auto; border-collapse: collapse; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt;">
        <thead>
          <tr>
            <th style="border: 1px solid #0f172a; padding: 8px 12px; text-align: center; font-weight: 700;">School Year</th>
            <th style="border: 1px solid #0f172a; padding: 8px 12px; text-align: center; font-weight: 700;">Numerical Rating</th>
            <th style="border: 1px solid #0f172a; padding: 8px 12px; text-align: center; font-weight: 700;">Descriptive Rating</th>
          </tr>
        </thead>
        <tbody>
          ' . $table_rows_html . '
        </tbody>
      </table>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt; line-height: 1.8; margin: 0 0 14px 0;">
        This certification is issued upon the request of <strong>' . htmlspecialchars($sal . ' ' . $last_name) . '</strong> for whatever legal purpose that may serve ' . htmlspecialchars($pronoun_obj) . ' best.
      </p>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt; line-height: 1.8; margin: 0 0 46px 0;">
        Given this ' . htmlspecialchars($issue_day_ord) . ' day of ' . htmlspecialchars($issue_month_year) . '.
      </p>
      <div style="text-align: center; margin-top: 42px; font-family: \'Bookman Old Style\', Georgia, serif;">
        <div style="font-weight: 700; font-size: 11pt; text-transform: uppercase;">DONALD S. BRUNO</div>
        <div style="font-size: 11pt;">Principal II</div>
      </div>
    ';

} else {
    // Fallback structured certification for COE_ST / COG / SR / LC
    $stu_or_emp = strtoupper($req['full_name']);
    $doc_label = strtoupper($req['request_type_name'] ?? 'CERTIFICATION');
    $auto_body_html = '
      <p style="text-align: right; margin: 0 0 24px 0; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11pt;">' . htmlspecialchars($issue_date_full) . '</p>
      <h2 style="text-align: center; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 17pt; font-weight: 700; margin: 0 0 26px 0; letter-spacing: 3px;">CERTIFICATION</h2>
      <p style="text-align: justify; text-indent: 42px; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 11.5pt; line-height: 1.85; margin: 0 0 18px 0;">
        This is to certify that <strong>' . htmlspecialchars($stu_or_emp) . '</strong> has requested an official copy of <strong>' . htmlspecialchars($doc_label) . '</strong> (' . (int)$req['copies'] . ' copy/copies) for <strong>' . htmlspecialchars($req['purpose']) . '</strong>.
      </p>
      <div style="background: #f8fafc; border: 1px solid #cbd5e1; padding: 14px 18px; margin: 0 0 24px 0; font-family: \'Bookman Old Style\', Georgia, serif; font-size: 10.5pt; white-space: pre-line; line-height: 1.6;">' . htmlspecialchars($notes_raw) . '</div>
      <div style="text-align: center; margin-top: 52px; font-family: \'Bookman Old Style\', Georgia, serif;">
        <div style="font-weight: 700; font-size: 11.5pt; text-transform: uppercase;">OFFICE OF THE REGISTRAR / ADMINISTRATION</div>
        <div style="font-size: 11pt;">Taguig Science High School</div>
      </div>
    ';
}

$display_body_html = !empty($req['edited_document_html']) ? $req['edited_document_html'] : $auto_body_html;

// Handle Export as MS Word (.doc) for Staff Only
if ($is_staff && isset($_GET['export']) && $_GET['export'] === 'word') {
    $safe_ref = preg_replace('/[^A-Za-z0-9_-]/', '', $req['tracking_number']);
    header("Content-Type: application/vnd.ms-word; charset=utf-8");
    header("Content-Disposition: attachment; filename=TagSci_{$doc_code}_{$safe_ref}.doc");
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><style>body{font-family:'Bookman Old Style',Georgia,serif;}</style></head><body>";
    echo "<div style='text-align:center; border-bottom:1.5px solid #0f172a; padding-bottom:10px; margin-bottom:20px;'>";
    echo "<div style='font-size:10pt;'>Republic of the Philippines</div>";
    echo "<div style='font-size:15pt; font-weight:bold;'>Department of Education</div>";
    echo "<div style='font-size:9pt; font-weight:bold;'>NATIONAL CAPITAL REGION</div>";
    echo "<div style='font-size:9pt; font-weight:bold;'>SCHOOLS DIVISION OF TAGUIG CITY AND PATEROS</div>";
    echo "<div style='font-size:12pt; font-weight:bold;'>TAGUIG SCIENCE HIGH SCHOOL</div>";
    echo "</div>";
    echo $display_body_html;
    echo "<div style='margin-top:40px; border-top:1px solid #0f172a; padding-top:8px; font-size:9pt; text-align:center;'><em>&ldquo;Leading the Road to Excellence&rdquo;</em><br>M.L. Quezon Ave., Brgy. San Miguel, Taguig City &bull; (02) 8244-5346 &bull; tagscihs2004@deped.gov.ph</div>";
    echo "</body></html>";
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($req['request_type_name']) ?> Preview — <?= htmlspecialchars($req['tracking_number']) ?></title>
  <link rel="icon" type="image/png" href="assets/logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800&family=UnifrakturMaguntia&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px 16px 60px 16px;
      background: #e2e8f0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      color: #0f172a;
    }
    .toolbar {
      max-width: 816px;
      margin: 0 auto 16px auto;
      background: #ffffff;
      border-radius: 14px;
      padding: 14px 20px;
      box-shadow: 0 4px 16px rgba(0,0,0,0.08);
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 12px;
      border: 1px solid #cbd5e1;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 16px;
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      border: none;
      transition: all 0.15s ease;
    }
    .btn-back { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .btn-back:hover { background: #e2e8f0; }
    .btn-save { background: #16a34a; color: #ffffff; box-shadow: 0 2px 8px rgba(22,163,74,0.25); }
    .btn-save:hover { background: #15803d; }
    .btn-word { background: #2563eb; color: #ffffff; }
    .btn-word:hover { background: #1d4ed8; }
    .btn-reset { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    .btn-reset:hover { background: #ffedd5; }
    .btn-print { background: #0f172a; color: #ffffff; }

    .alert-box {
      max-width: 816px;
      margin: 0 auto 16px auto;
      padding: 12px 18px;
      border-radius: 10px;
      font-size: 0.88rem;
      line-height: 1.45;
    }
    .alert-success { background: #dcfce7; border: 1.5px solid #86efac; color: #166534; font-weight: 600; }
    .alert-warning { background: #fffbeb; border: 1.5px solid #fde68a; color: #92400e; }
    .alert-delimitation {
      background: #fef2f2;
      border: 2px solid #f87171;
      color: #991b1b;
      display: flex;
      align-items: flex-start;
      gap: 12px;
    }

    /* Official A4 Paper Dimensions (210mm x 297mm = 794px x 1123px @ 96dpi) */
    .paper-sheet {
      width: 100%;
      max-width: 794px;
      min-height: 1123px;
      box-sizing: border-box;
      margin: 0 auto;
      background: #ffffff;
      padding: 44px 60px 38px 60px;
      box-shadow: 0 12px 35px rgba(15, 23, 42, 0.16);
      position: relative;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      overflow: hidden;
    }

    /* Official DepEd & TagSci Header (Centered Top Logo Layout matching Original TagSci Word Templates) */
    .doc-header {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding-bottom: 10px;
      border-bottom: 1.8px solid #0f172a;
      margin-bottom: 24px;
    }
    .doc-header-logo-top {
      width: 68px;
      height: 68px;
      object-fit: contain;
      margin-bottom: 4px;
    }
    .doc-header-text {
      text-align: center;
      color: #0f172a;
      line-height: 1.22;
    }
    .hdr-republic { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 11.5pt; }
    .hdr-deped { font-family: 'UnifrakturMaguntia', 'Old English Text MT', Georgia, serif; font-size: 18pt; margin-top: 1px; }
    .hdr-ncr { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 9.5pt; font-weight: 800; letter-spacing: 0.6px; margin-top: 2px; }
    .hdr-div { font-family: Tahoma, Arial, sans-serif; font-size: 9.5pt; font-weight: 700; letter-spacing: 0.3px; }
    .hdr-school { font-family: 'Cinzel', 'Trajan Pro', Georgia, serif; font-size: 13pt; font-weight: 800; letter-spacing: 0.5px; margin-top: 1px; }

    /* Editable Document Body */
    .doc-body-area {
      flex-grow: 1;
      padding: 6px 4px;
      border-radius: 6px;
      transition: all 0.2s ease;
    }
    .doc-body-area[contenteditable="true"] {
      outline: 2px dashed #93c5fd;
      outline-offset: 8px;
      cursor: text;
    }
    .doc-body-area[contenteditable="true"]:focus {
      outline: 2px solid #2563eb;
      background: #fafcff;
    }

    /* Official Footer (Logos Left + Contact Beside Logos, matching Original TagSci Word Templates) */
    .doc-footer {
      margin-top: 32px;
      padding-top: 8px;
    }
    .footer-bar {
      border-top: 1.5px solid #0f172a;
      padding-top: 10px;
      display: flex;
      justify-content: flex-start;
      align-items: center;
      gap: 14px;
      flex-wrap: wrap;
    }
    .footer-logos {
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .footer-logos img.seal-bagong { height: 54px; object-fit: contain; }
    .footer-logos img.seal-tagsci { height: 54px; object-fit: contain; }
    .footer-contact {
      font-size: 8.5pt;
      color: #0f172a;
      line-height: 1.55;
    }
    .footer-contact-row {
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .footer-contact-row img {
      width: 13px;
      height: 13px;
      object-fit: contain;
    }

    /* Strict Anti-Print & Anti-Screenshot Delimitation for Non-Staff */
    <?php if (!$is_staff): ?>
    .no-select-zone {
      -webkit-user-select: none;
      -moz-user-select: none;
      -ms-user-select: none;
      user-select: none;
      -webkit-touch-callout: none;
    }
    .paper-sheet.privacy-blur {
      filter: blur(22px) brightness(0.6);
      transition: filter 0.1s ease;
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
      opacity: 0.18;
    }
    .watermark-line {
      transform: rotate(-32deg);
      font-size: 1.45rem;
      font-weight: 900;
      color: #b91c1c;
      letter-spacing: 3px;
      white-space: nowrap;
      text-transform: uppercase;
      border: 3px solid #b91c1c;
      padding: 6px 24px;
      border-radius: 10px;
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
        width: 100%;
        height: auto;
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
      }
      .toolbar, .alert-box { display: none !important; }
      .paper-sheet {
        width: 100% !important;
        max-width: 100% !important;
        height: 274mm !important;
        min-height: 274mm !important;
        max-height: 274mm !important;
        margin: 0 auto !important;
        padding: 6mm 8mm !important;
        box-shadow: none !important;
        box-sizing: border-box !important;
        overflow: hidden !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
        page-break-after: avoid;
        break-inside: avoid;
      }
      .doc-header { margin-bottom: 16px; }
      .doc-footer { margin-top: 16px; }
      .doc-body-area[contenteditable="true"] { outline: none !important; }
    }
    <?php endif; ?>

    @media (max-width: 640px) {
      .paper-sheet { padding: 24px 20px; min-height: auto; }
      .doc-header-logo-top { width: 58px; height: 58px; }
    }
  </style>
</head>
<body class="<?= !$is_staff ? 'no-select-zone' : '' ?>">

  <!-- Delimitation Print Blocker Message (Visible only if student attempts to print) -->
  <div class="print-blocked-msg">
    ⛔ PRINTING DISABLED BY SCHOOL POLICY<br><br>
    Official dry-sealed documents cannot be printed online.<br>
    Please claim your official hard copy at Taguig Science High School Office of the Registrar.
  </div>

  <!-- Action Toolbar -->
  <div class="toolbar">
    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
      <a href="<?= $is_staff ? 'request_details.php?id=' . (int)$req['id'] : 'my_requests.php' ?>" class="btn btn-back">
        &laquo; <?= $is_staff ? 'Back to Request Details' : 'Back to My Requests' ?>
      </a>
      <span style="font-size: 0.84rem; font-weight: 700; color: #475569;">
        <?= htmlspecialchars($req['tracking_number']) ?> &bull; <?= htmlspecialchars($req['request_type_name']) ?>
      </span>
    </div>

    <?php if ($is_staff): ?>
      <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
        <button type="button" class="btn btn-save" onclick="saveDraftChanges()">
          💾 Save Draft Changes
        </button>
        <a href="document_preview.php?ref=<?= urlencode($req['tracking_number']) ?>&export=word" class="btn btn-word" title="Download as Microsoft Word (.doc)">
          📥 Download Word (.doc)
        </a>
        <button type="button" class="btn btn-print" onclick="window.print()">
          🖨️ Print Office Copy
        </button>
        <?php if (!empty($req['edited_document_html'])): ?>
          <form method="POST" style="display: inline;" onsubmit="return confirm('I-reset ang draft pabalik sa orihinal na auto-generated template?');">
            <input type="hidden" name="ref" value="<?= htmlspecialchars($req['tracking_number']) ?>">
            <input type="hidden" name="doc_action" value="reset_draft">
            <button type="submit" class="btn btn-reset">🔄 Reset</button>
          </form>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <span style="background: #fee2e2; color: #991b1b; padding: 5px 12px; border-radius: 20px; font-size: 0.78rem; font-weight: 800; border: 1px solid #fca5a5;">
        🔒 View-Only Mode (No Print)
      </span>
    <?php endif; ?>
  </div>

  <?php if (!empty($save_alert)): ?>
    <div class="alert-box alert-success"><?= $save_alert ?></div>
  <?php endif; ?>

  <?php if ($is_staff): ?>
    <?php if ($with_comp_notice): ?>
      <div class="alert-box alert-warning">
        ⚠️ <strong>Note for Admin (With Compensation Requested):</strong> Pinili ng guro ang <em>With Compensation</em>. Dahil ang detalyadong compensation breakdown ay kinukuha mula sa HR records, maaaring i-click at i-edit direkta ang text sa ibaba upang ilagay ang opisyal na salary breakdown kapag nakuha na mula sa HR.
      </div>
    <?php endif; ?>
    <div class="alert-box" style="background: #eff6ff; border: 1.5px solid #93c5fd; color: #1e40af; font-size: 0.84rem;">
      ✏️ <strong>Staff In-Line Editor Active:</strong> Pwedeng i-click nang direkta ang kahit anong pangungusap, pangalan, petsa, o table sa papel sa ibaba para baguhin o itama kung may typo ang requester, pagkatapos ay pindutin ang <strong>"💾 Save Draft Changes"</strong>.
    </div>
  <?php else: ?>
    <div class="alert-box alert-delimitation">
      <span style="font-size: 1.6rem; line-height: 1;">🔒</span>
      <div style="font-size: 0.86rem; line-height: 1.5;">
        <strong>Digital Verification Preview Only (School Head Delimitation Policy):</strong><br>
        Pakisuri kung tama ang spelling ng inyong pangalan, seksyon/posisyon, at iba pang detalye. <strong>Ipinagbabawal ang pag-print o pag-download ng opisyal na dokumentong ito.</strong> Upang makuha ang opisyal na hard copy na may dry seal at basang pirma, mangyaring magtungo sa opisina.
      </div>
    </div>
  <?php endif; ?>

  <!-- Hidden Form for Saving Edits -->
  <?php if ($is_staff): ?>
    <form method="POST" id="save-draft-form" style="display: none;">
      <input type="hidden" name="ref" value="<?= htmlspecialchars($req['tracking_number']) ?>">
      <input type="hidden" name="doc_action" value="save_draft">
      <textarea name="edited_html" id="edited-html-input"></textarea>
    </form>
  <?php endif; ?>

  <!-- Privacy / Screenshot Shield Overlay (Non-Staff) -->
  <?php if (!$is_staff): ?>
    <div id="privacy-shield-banner" class="privacy-shield-banner">
      <div>
        <div style="font-size: 3rem; margin-bottom: 12px;">🔒</div>
        <h2 style="margin: 0 0 8px 0;">View Protected (Anti-Screenshot &amp; Anti-Print Mode)</h2>
        <p style="max-width: 480px; margin: 0 auto 18px auto; color: #cbd5e1; line-height: 1.5;">
          Naka-blur o nakatago ang dokumento habang wala sa aktibong window upang maiwasan ang screen capture. I-click pabalik ang pahinang ito upang makita ang inyong draft.
        </p>
      </div>
    </div>
  <?php endif; ?>

  <!-- Official Document Paper Sheet -->
  <div id="paper-sheet" class="paper-sheet">
    <?php if (!$is_staff): ?>
      <div class="watermark-overlay">
        <div class="watermark-line">VIEW ONLY &bull; NOT VALID WITHOUT DRY SEAL</div>
        <div class="watermark-line">CLAIM HARDCOPY AT TAGSCI OFFICE</div>
        <div class="watermark-line">VIEW ONLY &bull; NOT VALID WITHOUT DRY SEAL</div>
      </div>
    <?php endif; ?>

    <div>
      <!-- Official TagSci DepEd Header (DepEd Seal Centered ON TOP) -->
      <div class="doc-header">
        <img src="assets/templates/deped_seal.jpg" alt="DepEd Seal" class="doc-header-logo-top">
        <div class="doc-header-text">
          <div class="hdr-republic">Republic of the Philippines</div>
          <div class="hdr-deped">Department of Education</div>
          <div class="hdr-ncr">NATIONAL CAPITAL REGION</div>
          <div class="hdr-div">SCHOOLS DIVISION OF TAGUIG CITY AND PATEROS</div>
          <div class="hdr-school">TAGUIG SCIENCE HIGH SCHOOL</div>
        </div>
      </div>

      <!-- Editable Certificate Body -->
      <div id="doc-body-area" class="doc-body-area" <?= $is_staff ? 'contenteditable="true" spellcheck="false"' : '' ?>>
        <?= $display_body_html ?>
      </div>
    </div>

    <!-- Official TagSci Footer (Bagong Pilipinas + TagSci Seal on LEFT, Contacts right next to them) -->
    <div class="doc-footer">
      <div class="footer-bar">
        <div class="footer-logos">
          <img src="assets/templates/bagong_pilipinas.png" alt="Bagong Pilipinas" class="seal-bagong">
          <img src="assets/templates/tagsci_seal.png" alt="TagSci Seal" class="seal-tagsci">
        </div>
        <div class="footer-contact">
          <div class="footer-contact-row">
            <img src="assets/templates/icon_location.jpg" alt="Location">
            <span>M.L. Quezon Ave., Brgy. San Miguel, Taguig City</span>
          </div>
          <div class="footer-contact-row">
            <img src="assets/templates/icon_phone.png" alt="Phone">
            <span>(02) 8244-5346</span>
          </div>
          <div class="footer-contact-row">
            <img src="assets/templates/icon_email.png" alt="Email">
            <span>tagscihs2004@deped.gov.ph</span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
  <?php if ($is_staff): ?>
    function saveDraftChanges() {
      const bodyEl = document.getElementById('doc-body-area');
      const hiddenInput = document.getElementById('edited-html-input');
      const form = document.getElementById('save-draft-form');
      if (bodyEl && hiddenInput && form) {
        hiddenInput.value = bodyEl.innerHTML;
        form.submit();
      }
    }
  <?php else: ?>
    // Strict Anti-Print, Anti-Save & Anti-Screenshot Deterrence for Requesters
    const sheetEl = document.getElementById('paper-sheet');
    const shieldEl = document.getElementById('privacy-shield-banner');

    function activatePrivacyBlur() {
      if (sheetEl) sheetEl.classList.add('privacy-blur');
      if (shieldEl) shieldEl.style.display = 'flex';
    }
    function deactivatePrivacyBlur() {
      if (sheetEl) sheetEl.classList.remove('privacy-blur');
      if (shieldEl) shieldEl.style.display = 'none';
    }

    window.addEventListener('blur', activatePrivacyBlur);
    window.addEventListener('focus', deactivatePrivacyBlur);
    document.addEventListener('visibilitychange', function() {
      if (document.hidden) activatePrivacyBlur();
      else deactivatePrivacyBlur();
    });

    document.addEventListener('contextmenu', e => e.preventDefault());
    document.addEventListener('copy', e => { e.preventDefault(); });
    document.addEventListener('cut', e => { e.preventDefault(); });
    document.addEventListener('dragstart', e => { e.preventDefault(); });

    document.addEventListener('keyup', function(e) {
      if (e.key === 'PrintScreen' || e.keyCode === 44) {
        activatePrivacyBlur();
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText('Screenshot disabled per TagSci School Head Policy.').catch(() => {});
        }
        alert('Bawal ang pag-screenshot o pag-print ng dokumento base sa patakaran ng School Head. View-only lamang ito; kunin ang hard copy sa opisina.');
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
        alert('Bawal ang pag-print, pag-save, o pag-screenshot ng dokumentong ito base sa patakaran ng School Head. View-only lamang ito.');
        setTimeout(deactivatePrivacyBlur, 600);
      }
    });
  <?php endif; ?>
  </script>
</body>
</html>
