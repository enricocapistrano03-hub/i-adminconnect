<?php
$page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; Academic Progress</div><h1>My Grades &amp; Learner\'s Performance Report</h1><p>View your official Term 1, 2, and 3 ratings in the Taguig Science High School format.</p>';
require_once __DIR__ . '/includes/header.php';

$student_user_id = $_SESSION['user_id'] ?? 0;
$is_staff_printer = in_array($user_role, ['admin', 'registrar']);

// Fetch current user details
$user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->execute([$student_user_id]);
$current_student = $user_stmt->fetch();

if (!$current_student) {
    echo "<div class='content-card'><h2>Account Not Found</h2></div>";
    include __DIR__ . '/includes/footer.php';
    exit();
}

$student_lrn = trim($current_student['id_number'] ?? '');
$student_name = trim($current_student['full_name'] ?? '');
$student_grade_level = trim($current_student['year_level'] ?? 'Grade 11');
$student_section = trim($current_student['section'] ?? '');
$student_strand = trim($current_student['course'] ?? 'Science, Technology, Engineering, and Mathematics (STEM)');

// Find distinct school years for this student
$sy_stmt = $pdo->prepare("SELECT DISTINCT school_year 
    FROM student_grades 
    WHERE lrn = ? OR student_name = ? OR student_name LIKE ?
    ORDER BY school_year DESC");
$sy_stmt->execute([$student_lrn, $student_name, "%{$student_name}%"]);
$sy_options = $sy_stmt->fetchAll(PDO::FETCH_COLUMN);

$sel_sy = $_GET['sy'] ?? ($sy_options[0] ?? '2026-2027');

// Fetch all grades for this student in the selected School Year
$grades_stmt = $pdo->prepare("SELECT * FROM student_grades 
    WHERE (lrn = ? OR student_name = ? OR student_name LIKE ?) 
      AND school_year = ?
    ORDER BY subject_category ASC, id ASC");
$grades_stmt->execute([$student_lrn, $student_name, "%{$student_name}%", $sel_sy]);
$my_grades = $grades_stmt->fetchAll();

// Group by Core Subjects vs Elective Subjects
$core_grades = [];
$elective_grades = [];
$student_age = '';
$student_sex = '';
$adviser_name = 'ROLDAN DUMALAGAN';

$total_points = 0;
$graded_subjects_count = 0;
$passed_subjects = 0;
$failed_subjects = 0;
$term1_sum = 0;
$term1_cnt = 0;

// Sort grades in official TagSci curriculum order
$canonical_names = array_column(tagsci_default_subjects(), 'name');
usort($my_grades, function($a, $b) use ($canonical_names) {
    $catA = (stripos($a['subject_category'] ?? 'Core Subjects', 'Elective') !== false) ? 1 : 0;
    $catB = (stripos($b['subject_category'] ?? 'Core Subjects', 'Elective') !== false) ? 1 : 0;
    if ($catA !== $catB) return $catA <=> $catB;
    $idxA = array_search($a['subject_name'], $canonical_names);
    $idxB = array_search($b['subject_name'], $canonical_names);
    $idxA = ($idxA === false) ? 999 : $idxA;
    $idxB = ($idxB === false) ? 999 : $idxB;
    if ($idxA !== $idxB) return $idxA <=> $idxB;
    return strcmp($a['subject_name'], $b['subject_name']);
});

foreach ($my_grades as $g) {
    if (!empty($g['student_age'])) $student_age = $g['student_age'];
    if (!empty($g['student_sex'])) $student_sex = $g['student_sex'];
    if (!empty($g['teacher_name']) && $g['teacher_name'] !== 'Faculty Staff' && $g['teacher_name'] !== 'Faculty Adviser') $adviser_name = $g['teacher_name'];
    if (!empty($g['grade_level'])) $student_grade_level = $g['grade_level'];
    if (!empty($g['section'])) $student_section = $g['section'];

    if (stripos($g['subject_category'] ?? 'Core Subjects', 'Elective') !== false) {
        $elective_grades[] = $g;
    } else {
        $core_grades[] = $g;
    }

    if ($g['q1'] !== null) {
        $term1_sum += (float)$g['q1'];
        $term1_cnt++;
    }

    $has_all_3_terms = ($g['q1'] !== null && $g['q2'] !== null && $g['q3'] !== null);
    if ($has_all_3_terms) {
        $computed_fin = round(((float)$g['q1'] + (float)$g['q2'] + (float)$g['q3']) / 3);
        $total_points += $computed_fin;
        $graded_subjects_count++;
        if ($computed_fin >= 75) $passed_subjects++;
        else $failed_subjects++;
    }
}

$all_complete = (count($my_grades) > 0 && $graded_subjects_count === count($my_grades));
$gwa = ($all_complete && $graded_subjects_count > 0) ? round($total_points / $graded_subjects_count, 2) : null;
$term1_avg = ($term1_cnt > 0) ? round($term1_sum / $term1_cnt, 2) : null;

$honors_text = '';
$honors_badge_color = '#16a34a';
$standing_val = $gwa ?? $term1_avg;
if ($standing_val !== null) {
    if ($standing_val >= 98 && $failed_subjects === 0) {
        $honors_text = 'With Highest Honors 🏆';
        $honors_badge_color = '#b45309';
    } elseif ($standing_val >= 95 && $failed_subjects === 0) {
        $honors_text = 'With High Honors 🥇';
        $honors_badge_color = '#b45309';
    } elseif ($standing_val >= 90 && $failed_subjects === 0) {
        $honors_text = 'With Honors 🎖️';
        $honors_badge_color = '#0284c7';
    } elseif ($standing_val >= 75 && $failed_subjects === 0) {
        $honors_text = 'Good Standing';
        $honors_badge_color = '#16a34a';
    } else {
        $honors_text = 'Needs Academic Intervention';
        $honors_badge_color = '#dc2626';
    }
}

$clean_grade_num = trim(str_ireplace('Grade', '', $student_grade_level));
?>

<?php if (!$is_staff_printer): ?>
  <div id="privacy-shield-banner" style="display: none; position: fixed; inset: 0; z-index: 999999; background: rgba(15, 23, 42, 0.94); color: #ffffff; align-items: center; justify-content: center; text-align: center; padding: 24px;">
    <div>
      <div style="font-size: 3rem; margin-bottom: 12px;">🔒</div>
      <h2 style="margin: 0 0 8px 0;">View Protected (Anti-Screenshot &amp; Anti-Print Mode)</h2>
      <p style="max-width: 480px; margin: 0 auto; color: #cbd5e1; line-height: 1.5;">
        Naka-blur ang Learner's Performance Report habang wala sa aktibong window upang maprotektahan laban sa screen capture.
      </p>
    </div>
  </div>
  <div class="print-blocked-msg" style="display: none;">
    ⛔ PRINTING DISABLED BY SCHOOL POLICY<br><br>
    Official report cards cannot be printed online by students.<br>
    Please request an official dry-sealed hard copy at Taguig Science High School Office of the Registrar.
  </div>
<?php endif; ?>

<div class="content-card <?= !$is_staff_printer ? 'no-select-zone' : '' ?>">

  <!-- Delimitation Notice for Students & Teachers -->
  <?php if (!$is_staff_printer): ?>
    <div style="background: #fef2f2; border: 1.5px solid #fca5a5; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.85rem; line-height: 1.45; display: flex; align-items: flex-start; gap: 10px;">
      <span style="font-size: 1.3rem;">🔒</span>
      <div>
        <strong>View-Only Mode (School Head Delimitation Policy):</strong> Puro pagtingin lamang ito para masuri ang inyong mga grado. <strong>Ipinagbabawal ang pag-print o pag-screenshot.</strong> Kung kailangan ng opisyal na printed copy, mag-request o magsadya sa Office of the Registrar.
      </div>
    </div>
  <?php endif; ?>

  <!-- Period Selector & Print Header -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 24px;">
    
    <form method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
      <div style="font-weight: 700; font-size: 0.88rem; color: #334155;">School Year:</div>
      <select name="sy" class="form-control" style="width: auto;" onchange="this.form.submit()">
        <?php if (empty($sy_options)): ?>
          <option value="2026-2027">S.Y. 2026-2027</option>
        <?php else: foreach ($sy_options as $sy_opt): ?>
          <option value="<?= htmlspecialchars($sy_opt) ?>" <?= $sel_sy === $sy_opt ? 'selected' : '' ?>>
            S.Y. <?= htmlspecialchars($sy_opt) ?>
          </option>
        <?php endforeach; endif; ?>
      </select>
    </form>

    <div>
      <?php if ($is_staff_printer): ?>
        <button type="button" onclick="printReportCard()" class="btn-primary-cta" style="background: #0284c7; padding: 10px 20px; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(2, 132, 199, 0.25);">
          <span>🖨️ Print Official Performance Report</span>
        </button>
      <?php else: ?>
        <span style="background: #fee2e2; color: #991b1b; padding: 6px 14px; border-radius: 20px; font-size: 0.78rem; font-weight: 800; border: 1px solid #fca5a5;">
          🔒 View-Only (No Print / No Screenshot)
        </span>
      <?php endif; ?>
    </div>

  </div>

  <!-- Academic Summary KPI Cards -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 28px;">
    
    <div style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 1.5px solid #86efac; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.78rem; font-weight: 800; color: #166534; text-transform: uppercase; letter-spacing: 0.5px;">
        <?= ($gwa !== null) ? 'General Average' : 'Term 1 Running Avg' ?>
      </div>
      <div style="font-size: 2.3rem; font-weight: 900; color: #14532d; margin-top: 6px;">
        <?= ($gwa !== null) ? number_format($gwa, 2) : (($term1_avg !== null) ? number_format($term1_avg, 2) : '--') ?>
      </div>
      <div style="font-size: 0.78rem; font-weight: 700; color: #166534; margin-top: 4px;">
        <?= $honors_text ?: 'Awaiting complete term grades' ?>
      </div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.78rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Academic Standing</div>
      <div style="margin-top: 8px;">
        <span style="background: <?= ($standing_val && $standing_val >= 75) ? '#ecfdf5' : '#f8fafc' ?>; color: <?= $honors_badge_color ?>; border: 1.5px solid <?= ($standing_val && $standing_val >= 75) ? '#a7f3d0' : '#cbd5e1' ?>; padding: 6px 14px; border-radius: 20px; font-size: 0.88rem; font-weight: 800; display: inline-block;">
          <?= $honors_text ?: 'Pending Assessment' ?>
        </span>
      </div>
      <div style="font-size: 0.76rem; color: #64748b; margin-top: 10px;">Taguig Science High School Term 1&ndash;3</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.78rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Learning Areas</div>
      <div style="font-size: 2rem; font-weight: 800; color: #0f172a; margin-top: 6px;">
        <?= count($my_grades) ?>
      </div>
      <div style="font-size: 0.76rem; color: #64748b; margin-top: 4px;">
        <?= count($core_grades) ?> Core &bull; <?= count($elective_grades) ?> Elective
      </div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.78rem; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Learner Profile</div>
      <div style="font-weight: 700; color: #0f172a; margin-top: 6px; font-size: 0.95rem;"><?= htmlspecialchars($student_name) ?></div>
      <div style="font-size: 0.76rem; color: #64748b; margin-top: 2px;">LRN: <span style="font-family: monospace; font-weight: 700; color: #0284c7;"><?= htmlspecialchars($student_lrn ?: 'Unassigned') ?></span></div>
      <div style="font-size: 0.76rem; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($student_grade_level) ?> &bull; <?= htmlspecialchars($student_section ?: 'NOETHER') ?></div>
    </div>

  </div>

  <!-- Exact TagSci LEARNER'S PERFORMANCE REPORT Sheet -->
  <div id="printableReportCard" style="background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 12px; padding: 34px 38px; box-shadow: 0 4px 16px rgba(0,0,0,0.05); position: relative; overflow: hidden; font-family: Arial, Helvetica, sans-serif; color: #0f172a;">
    <?php if (!$is_staff_printer): ?>
      <div class="grade-watermark-overlay">
        <div class="grade-watermark-line">VIEW ONLY &bull; NOT VALID FOR PRINTING</div>
        <div class="grade-watermark-line">TAGUIG SCIENCE HIGH SCHOOL &bull; DO NOT SCREENSHOT</div>
        <div class="grade-watermark-line">VIEW ONLY &bull; NOT VALID FOR PRINTING</div>
      </div>
    <?php endif; ?>

    <!-- Official Dual-Logo Header matching TagSci Original Form -->
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 18px;">
      <img src="assets/templates/deped_seal.jpg" alt="DepEd Seal" style="width: 78px; height: 78px; object-fit: contain;">
      <div style="text-align: center; line-height: 1.28;">
        <div style="font-size: 0.9rem;">Republic of the Philippines</div>
        <div style="font-size: 0.92rem;">Department of Education</div>
        <div style="font-size: 0.88rem;">Schools Division Office of Taguig and Pateros</div>
        <div style="font-size: 0.88rem;">Taguig City</div>
        <div style="font-size: 1.12rem; font-weight: 900; margin-top: 2px;">TAGUIG SCIENCE HIGH SCHOOL</div>
        <div style="font-size: 1.04rem; font-weight: 900;">LEARNER'S PERFORMANCE REPORT</div>
        <div style="font-size: 0.9rem; font-weight: 600;">School Year <?= htmlspecialchars($sel_sy) ?></div>
      </div>
      <img src="assets/templates/tagsci_seal.png" alt="TagSci Seal" style="width: 78px; height: 78px; object-fit: contain;">
    </div>

    <!-- Learner Details Grid matching TagSci Original Form -->
    <div style="display: grid; grid-template-columns: 1.8fr 0.7fr 1fr; gap: 8px 18px; margin-bottom: 18px; font-size: 0.92rem;">
      <div><strong>Name:</strong> <span style="display: inline-block; min-width: 180px; border-bottom: 1px solid #0f172a; padding: 0 6px 1px 6px; text-transform: uppercase;"><?= htmlspecialchars($student_name) ?></span></div>
      <div><strong>Age:</strong> <span style="display: inline-block; min-width: 65px; border-bottom: 1px solid #0f172a; padding: 0 8px 1px 8px; text-align: center;"><?= $student_age !== '' ? htmlspecialchars($student_age) : '&nbsp;' ?></span></div>
      <div><strong>Sex:</strong> <span style="display: inline-block; min-width: 85px; border-bottom: 1px solid #0f172a; padding: 0 8px 1px 8px; text-transform: uppercase;"><?= $student_sex !== '' ? htmlspecialchars($student_sex) : '&nbsp;' ?></span></div>
      <div><strong>LRN:</strong> <span style="display: inline-block; min-width: 140px; border-bottom: 1px solid #0f172a; padding: 0 6px 1px 6px;"><?= htmlspecialchars($student_lrn ?: '') ?>&nbsp;</span></div>
      <div><strong>Grade:</strong> <span style="display: inline-block; min-width: 55px; border-bottom: 1px solid #0f172a; padding: 0 8px 1px 8px; text-align: center;"><?= htmlspecialchars($clean_grade_num) ?></span></div>
      <div><strong>Section:</strong> <span style="display: inline-block; min-width: 90px; border-bottom: 1px solid #0f172a; padding: 0 8px 1px 8px; text-transform: uppercase;"><?= htmlspecialchars($student_section ?: 'NOETHER') ?></span></div>
    </div>

    <div style="text-align: center; font-weight: 900; font-size: 0.96rem; margin: 14px 0 10px 0; letter-spacing: 0.4px; text-transform: uppercase;">
      LEARNING PROGRESS AND ACHIEVEMENT
    </div>

    <!-- Official Performance Report Table (Term 1, 2, 3) -->
    <?php if (empty($my_grades)): ?>
      <div style="text-align: center; padding: 48px 20px; background: #f8fafc; border-radius: 8px; border: 1.5px dashed #cbd5e1;">
        <div style="font-size: 2.2rem; margin-bottom: 8px;">📑</div>
        <div style="font-weight: 700; color: #334155; font-size: 1.05rem;">No Grade Records Encoded Yet</div>
        <div style="font-size: 0.85rem; color: #64748b; max-width: 460px; margin: 6px auto 0 auto; line-height: 1.5;">
          Your Term 1&ndash;3 ratings for <strong>S.Y. <?= htmlspecialchars($sel_sy) ?></strong> have not yet been posted by your subject teachers or adviser.
        </div>
      </div>
    <?php else: ?>
      <?php
      $render_group_rows = function(string $group_title, array $rows, int $pad_blank_rows = 0) {
          echo '<tr>';
          echo '<td style="padding: 6px 14px; border: 1px solid #0f172a; font-weight: 800; text-align: center;">' . htmlspecialchars($group_title) . ':</td>';
          echo '<td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td>';
          echo '</tr>';
          foreach ($rows as $row) {
              $has_3 = ($row['q1'] !== null && $row['q2'] !== null && $row['q3'] !== null);
              $fin_val = $has_3 ? round(((float)$row['q1'] + (float)$row['q2'] + (float)$row['q3']) / 3) : null;
              $rem_val = ($fin_val !== null) ? ($fin_val >= 75 ? 'Passed' : 'Failed') : '';
              echo '<tr>';
              echo '<td style="padding: 6px 14px; border: 1px solid #0f172a;">' . htmlspecialchars($row['subject_name']) . '</td>';
              echo '<td style="padding: 6px; text-align: center; border: 1px solid #0f172a;">' . ($row['q1'] !== null ? number_format($row['q1'], 0) : '') . '</td>';
              echo '<td style="padding: 6px; text-align: center; border: 1px solid #0f172a;">' . ($row['q2'] !== null ? number_format($row['q2'], 0) : '') . '</td>';
              echo '<td style="padding: 6px; text-align: center; border: 1px solid #0f172a;">' . ($row['q3'] !== null ? number_format($row['q3'], 0) : '') . '</td>';
              echo '<td style="padding: 6px; text-align: center; border: 1px solid #0f172a; font-weight: 700;">' . ($fin_val !== null ? number_format($fin_val, 0) : '') . '</td>';
              echo '<td style="padding: 6px; text-align: center; border: 1px solid #0f172a;">' . htmlspecialchars($rem_val) . '</td>';
              echo '</tr>';
          }
          for ($b = 0; $b < $pad_blank_rows; $b++) {
              echo '<tr><td style="padding: 13px 14px; border: 1px solid #0f172a;">&nbsp;</td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td><td style="border: 1px solid #0f172a;"></td></tr>';
          }
      };
      ?>
      <div style="overflow-x: auto; margin-bottom: 24px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem; border: 1.5px solid #0f172a; background: #ffffff;">
          <thead>
            <tr>
              <th rowspan="2" style="padding: 10px 14px; text-align: center; border: 1px solid #0f172a; font-weight: 800; background: #ffffff;">Learning Areas</th>
              <th colspan="3" style="padding: 7px; text-align: center; border: 1px solid #0f172a; font-weight: 800; background: #ffffff;">TERM</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 92px; font-weight: 800; background: #ffffff;">Final<br>Grade</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 110px; font-weight: 800; background: #ffffff;">Remarks</th>
            </tr>
            <tr>
              <th style="padding: 6px; text-align: center; border: 1px solid #0f172a; width: 62px; font-weight: 800; background: #ffffff;">1</th>
              <th style="padding: 6px; text-align: center; border: 1px solid #0f172a; width: 62px; font-weight: 800; background: #ffffff;">2</th>
              <th style="padding: 6px; text-align: center; border: 1px solid #0f172a; width: 62px; font-weight: 800; background: #ffffff;">3</th>
            </tr>
          </thead>
          <tbody>
            <?php
              $render_group_rows('Core Subjects', $core_grades, 0);
              $render_group_rows('Elective Subjects', $elective_grades, 2);
            ?>
          </tbody>
          <tfoot>
            <tr style="font-weight: 800;">
              <td colspan="4" style="padding: 8px 14px; border: 1px solid #0f172a; text-align: center; font-size: 0.94rem;">
                General Average
              </td>
              <td style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center; font-size: 0.98rem;">
                <?= ($gwa !== null) ? number_format($gwa, 0) : '' ?>
              </td>
              <td style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center; font-weight: 800;">
                <?= ($gwa !== null) ? (($gwa >= 75) ? 'Passed' : 'Failed') : '' ?>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- Official Signatures Block staggered like TagSci Original Form -->
      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 24px; align-items: start;">
        <div>
          <div style="font-size: 0.92rem; margin-bottom: 24px;">Adviser:</div>
          <div style="font-weight: 800; font-size: 0.95rem; text-transform: uppercase;"><?= htmlspecialchars($adviser_name) ?></div>
        </div>
        <div style="text-align: center; padding-top: 30px;">
          <div style="font-size: 0.92rem; margin-bottom: 24px;">School Principal</div>
          <div style="font-weight: 800; font-size: 0.95rem; text-transform: uppercase;">DONALD S. BRUNO</div>
        </div>
      </div>
    <?php endif; ?>

  </div>

</div>

<style>
<?php if (!$is_staff_printer): ?>
.no-select-zone {
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  -webkit-touch-callout: none;
}
#printableReportCard.privacy-blur {
  filter: blur(22px) brightness(0.6);
}
.grade-watermark-overlay {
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
.grade-watermark-line {
  transform: rotate(-28deg);
  font-size: 1.35rem;
  font-weight: 900;
  color: #b91c1c;
  letter-spacing: 3px;
  white-space: nowrap;
  text-transform: uppercase;
  border: 2.5px solid #b91c1c;
  padding: 5px 20px;
  border-radius: 8px;
}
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
@page {
  size: A4 portrait;
  margin: 10mm 12mm;
}
@media print {
  body * { visibility: hidden; }
  #printableReportCard, #printableReportCard * { visibility: visible; }
  #printableReportCard {
    position: absolute; left: 0; top: 0; width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box !important;
    margin: 0 !important; padding: 4mm 6mm !important; border: none !important; box-shadow: none !important;
    break-inside: avoid;
  }
  .sidebar, header, .breadcrumb-nav, button { display: none !important; }
}
<?php endif; ?>
</style>

<script>
<?php if ($is_staff_printer): ?>
function printReportCard() {
  window.print();
}
<?php else: ?>
const cardEl = document.getElementById('printableReportCard');
const shieldEl = document.getElementById('privacy-shield-banner');

function activateGradePrivacyBlur() {
  if (cardEl) cardEl.classList.add('privacy-blur');
  if (shieldEl) shieldEl.style.display = 'flex';
}
function deactivateGradePrivacyBlur() {
  if (cardEl) cardEl.classList.remove('privacy-blur');
  if (shieldEl) shieldEl.style.display = 'none';
}

window.addEventListener('blur', activateGradePrivacyBlur);
window.addEventListener('focus', deactivateGradePrivacyBlur);
document.addEventListener('visibilitychange', function() {
  if (document.hidden) activateGradePrivacyBlur();
  else deactivateGradePrivacyBlur();
});

document.addEventListener('contextmenu', e => e.preventDefault());
document.addEventListener('copy', e => e.preventDefault());
document.addEventListener('cut', e => e.preventDefault());
document.addEventListener('dragstart', e => e.preventDefault());

document.addEventListener('keyup', function(e) {
  if (e.key === 'PrintScreen' || e.keyCode === 44) {
    activateGradePrivacyBlur();
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText('Screenshot disabled per TagSci School Head Policy.').catch(() => {});
    }
    alert('Bawal ang pag-screenshot o pag-print base sa patakaran ng School Head. View-only lamang ito.');
    deactivateGradePrivacyBlur();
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
    activateGradePrivacyBlur();
    alert('Bawal ang pag-print, pag-save, o pag-screenshot base sa patakaran ng School Head. View-only lamang ito.');
    setTimeout(deactivateGradePrivacyBlur, 600);
  }
});
<?php endif; ?>
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
