<?php
$page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; Academic Records</div><h1>Student Grade Management &amp; Encoding</h1><p>Upload batch grading sheets via CSV, encode individual student grades, and generate official SF9 report cards.</p>';
require_once __DIR__ . '/includes/header.php';

// Access Control: Administrator, Registrar, and Teacher only
if (!in_array($user_role, ['admin', 'registrar', 'teacher'])) {
    header("Location: dashboard.php");
    exit();
}

$success_msg = '';
$error_msg = '';

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

// -----------------------------------------------------------------------------
// 1. Handle Batch CSV Upload
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'upload_csv') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $error_msg = "Please select a valid CSV file to upload.";
    } else {
        $tmp_file = $_FILES['csv_file']['tmp_name'];
        $file_name = $_FILES['csv_file']['name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if ($ext !== 'csv') {
            $error_msg = "Invalid file type. Only standard .csv files are supported. You can export your Excel spreadsheet as CSV (Comma delimited).";
        } else {
            $fallback_sy = trim($_POST['fallback_school_year'] ?? '2025-2026');
            $fallback_sem = trim($_POST['fallback_semester'] ?? '1st Semester');
            $default_teacher = ($user_role === 'teacher') ? $user_name : 'Faculty Staff';

            $handle = fopen($tmp_file, 'r');
            if ($handle === false) {
                $error_msg = "Could not open the uploaded CSV file.";
            } else {
                // Detect and skip UTF-8 BOM if present
                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($handle);
                }

                // Read header row
                $first_line = fgets($handle);
                $delimiter = (strpos($first_line, ';') !== false) ? ';' : ',';
                $headers = str_getcsv($first_line, $delimiter);

                // Normalize header mapping
                $header_map = [];
                foreach ($headers as $idx => $hdr) {
                    $cleaned = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $hdr)));
                    $header_map[$cleaned] = $idx;
                }

                $inserted_count = 0;
                $updated_count = 0;
                $skipped_count = 0;
                $row_index = 1;

                $upsert_stmt = $pdo->prepare("INSERT INTO student_grades 
                    (lrn, student_name, student_age, student_sex, grade_level, section, school_year, semester, subject_category, subject_code, subject_name, q1, q2, q3, q4, final_grade, remarks, teacher_name)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        student_name = VALUES(student_name),
                        student_age = COALESCE(VALUES(student_age), student_age),
                        student_sex = COALESCE(VALUES(student_sex), student_sex),
                        grade_level = VALUES(grade_level),
                        section = VALUES(section),
                        subject_category = VALUES(subject_category),
                        subject_code = VALUES(subject_code),
                        q1 = VALUES(q1),
                        q2 = VALUES(q2),
                        q3 = VALUES(q3),
                        q4 = VALUES(q4),
                        final_grade = VALUES(final_grade),
                        remarks = VALUES(remarks),
                        teacher_name = VALUES(teacher_name)");

                $pdo->beginTransaction();

                try {
                    while (($row = fgetcsv($handle, 4096, $delimiter)) !== false) {
                        $row_index++;
                        if (empty(array_filter($row))) continue; // skip blank rows

                        $get_col = function($keys, $fallback_idx = null) use ($row, $header_map) {
                            foreach ($keys as $k) {
                                if (isset($header_map[$k]) && isset($row[$header_map[$k]])) {
                                    return trim($row[$header_map[$k]]);
                                }
                            }
                            if ($fallback_idx !== null && isset($row[$fallback_idx])) {
                                return trim($row[$fallback_idx]);
                            }
                            return '';
                        };

                        $lrn = $get_col(['lrn']);
                        $name = $get_col(['studentname', 'name']);
                        $stu_age = $get_col(['age', 'studentage']);
                        $stu_sex = strtoupper($get_col(['sex', 'studentsex', 'gender']));
                        $grade = $get_col(['gradelevel', 'grade']) ?: 'Grade 11';
                        $section = $get_col(['section', 'sectionstrand']);
                        $sy = $get_col(['schoolyear', 'sy']) ?: $fallback_sy;
                        $sem = $get_col(['semester', 'sem']) ?: $fallback_sem;
                        $cat_raw = $get_col(['subjectcategory', 'category', 'subjecttype']);
                        $subject_cat = (stripos($cat_raw, 'elective') !== false) ? 'Elective Subjects' : 'Core Subjects';
                        $code = $get_col(['subjectcode', 'code']);
                        $subject = $get_col(['subjectname', 'subject', 'learningareas']);

                        $t1_raw = $get_col(['term1', 'q1', '1']);
                        $t2_raw = $get_col(['term2', 'q2', '2']);
                        $t3_raw = $get_col(['term3', 'q3', '3']);
                        $t4_raw = $get_col(['term4', 'q4', '4']);
                        $final_raw = $get_col(['finalgrade', 'final', 'finalrating']);
                        $remarks_raw = $get_col(['remarks']);
                        $teacher = $get_col(['advisername', 'adviser', 'teachername', 'teacher']) ?: $default_teacher;

                        if (empty($lrn) || empty($name) || empty($subject)) {
                            $skipped_count++;
                            continue;
                        }

                        // Sanitize term grades
                        $q1 = (is_numeric($t1_raw) && $t1_raw >= 50 && $t1_raw <= 100) ? (float)$t1_raw : null;
                        $q2 = (is_numeric($t2_raw) && $t2_raw >= 50 && $t2_raw <= 100) ? (float)$t2_raw : null;
                        $q3 = (is_numeric($t3_raw) && $t3_raw >= 50 && $t3_raw <= 100) ? (float)$t3_raw : null;
                        $q4 = (is_numeric($t4_raw) && $t4_raw >= 50 && $t4_raw <= 100) ? (float)$t4_raw : null;

                        // Calculate Final Grade only if explicitly provided OR all 3 Terms are complete
                        if (is_numeric($final_raw) && $final_raw >= 50 && $final_raw <= 100) {
                            $final_grade = (float)$final_raw;
                        } elseif ($q1 !== null && $q2 !== null && $q3 !== null) {
                            $final_grade = round(($q1 + $q2 + $q3) / 3);
                        } else {
                            $final_grade = null;
                        }

                        if (!empty($remarks_raw)) {
                            $remarks = $remarks_raw;
                        } elseif ($final_grade !== null) {
                            $remarks = ($final_grade >= 75) ? 'Passed' : 'Failed';
                        } else {
                            $remarks = '';
                        }

                        $check_exist = $pdo->prepare("SELECT id FROM student_grades WHERE lrn = ? AND school_year = ? AND semester = ? AND subject_name = ?");
                        $check_exist->execute([$lrn, $sy, $sem, $subject]);
                        $exists = (bool)$check_exist->fetch();

                        $upsert_stmt->execute([
                            $lrn, $name, ($stu_age !== '' ? $stu_age : null), ($stu_sex !== '' ? $stu_sex : null),
                            $grade, $section, $sy, $sem, $subject_cat, $code, $subject,
                            $q1, $q2, $q3, $q4, $final_grade, $remarks, $teacher
                        ]);

                        if ($exists) {
                            $updated_count++;
                        } else {
                            $inserted_count++;
                        }
                    }

                    $pdo->commit();
                    fclose($handle);

                    log_audit_action($pdo, $user_name, $user_role, "Imported Grades CSV ($file_name): $inserted_count new, $updated_count updated, $skipped_count skipped.");
                    $success_msg = "Successfully uploaded and processed <strong>" . ($inserted_count + $updated_count) . "</strong> grade records! (<strong>{$inserted_count}</strong> newly added, <strong>{$updated_count}</strong> updated, <strong>{$skipped_count}</strong> skipped/blank).";
                } catch (Exception $ex) {
                    $pdo->rollBack();
                    fclose($handle);
                    $error_msg = "Database error while importing CSV: " . $ex->getMessage();
                }
            }
        }
    }
}

// -----------------------------------------------------------------------------
// 2. Handle Single Grade Add / Edit
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_grade') {
    $edit_id = (int)($_POST['edit_id'] ?? 0);
    $lrn = trim($_POST['lrn'] ?? '');
    $student_name = trim($_POST['student_name'] ?? '');
    $student_age = trim($_POST['student_age'] ?? '');
    $student_sex = trim(strtoupper($_POST['student_sex'] ?? ''));
    $grade_level = trim($_POST['grade_level'] ?? 'Grade 11');
    $section = trim($_POST['section'] ?? '');
    $school_year = trim($_POST['school_year'] ?? '2026-2027');
    $semester = trim($_POST['semester'] ?? 'Term 1-3 (SY)');
    $subject_category = trim($_POST['subject_category'] ?? 'Core Subjects');
    $subject_code = trim($_POST['subject_code'] ?? '');
    $subject_name = trim($_POST['subject_name'] ?? '');
    $q1_in = trim($_POST['q1'] ?? '');
    $q2_in = trim($_POST['q2'] ?? '');
    $q3_in = trim($_POST['q3'] ?? '');
    $q4_in = trim($_POST['q4'] ?? '');
    $teacher_name = trim($_POST['teacher_name'] ?? ($user_role === 'teacher' ? $user_name : 'Faculty Adviser'));

    if (empty($lrn) || empty($student_name) || empty($subject_name)) {
        $error_msg = "LRN, Student Name, and Subject Name are required fields.";
    } else {
        $q1 = (is_numeric($q1_in) && $q1_in >= 50 && $q1_in <= 100) ? (float)$q1_in : null;
        $q2 = (is_numeric($q2_in) && $q2_in >= 50 && $q2_in <= 100) ? (float)$q2_in : null;
        $q3 = (is_numeric($q3_in) && $q3_in >= 50 && $q3_in <= 100) ? (float)$q3_in : null;
        $q4 = (is_numeric($q4_in) && $q4_in >= 50 && $q4_in <= 100) ? (float)$q4_in : null;

        if ($q1 !== null && $q2 !== null && $q3 !== null) {
            $final_grade = round(($q1 + $q2 + $q3) / 3);
            $remarks = ($final_grade >= 75) ? 'Passed' : 'Failed';
        } else {
            $final_grade = null;
            $remarks = '';
        }

        if ($edit_id > 0) {
            $stmt = $pdo->prepare("UPDATE student_grades SET 
                lrn = ?, student_name = ?, student_age = ?, student_sex = ?, grade_level = ?, section = ?, school_year = ?, semester = ?, 
                subject_category = ?, subject_code = ?, subject_name = ?, q1 = ?, q2 = ?, q3 = ?, q4 = ?, final_grade = ?, remarks = ?, teacher_name = ?
                WHERE id = ?");
            $stmt->execute([
                $lrn, $student_name, ($student_age !== '' ? $student_age : null), ($student_sex !== '' ? $student_sex : null),
                $grade_level, $section, $school_year, $semester,
                $subject_category, $subject_code, $subject_name, $q1, $q2, $q3, $q4, $final_grade, $remarks, $teacher_name, $edit_id
            ]);
            log_audit_action($pdo, $user_name, $user_role, "Updated Grade ID {$edit_id}: {$student_name} - {$subject_name}");
            $success_msg = "Grade record for <strong>" . htmlspecialchars($student_name) . "</strong> ({$subject_name}) has been successfully updated!";
        } else {
            $stmt = $pdo->prepare("INSERT INTO student_grades 
                (lrn, student_name, student_age, student_sex, grade_level, section, school_year, semester, subject_category, subject_code, subject_name, q1, q2, q3, q4, final_grade, remarks, teacher_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    student_name = VALUES(student_name),
                    student_age = COALESCE(VALUES(student_age), student_age),
                    student_sex = COALESCE(VALUES(student_sex), student_sex),
                    grade_level = VALUES(grade_level),
                    section = VALUES(section),
                    subject_category = VALUES(subject_category),
                    subject_code = VALUES(subject_code),
                    q1 = VALUES(q1),
                    q2 = VALUES(q2),
                    q3 = VALUES(q3),
                    q4 = VALUES(q4),
                    final_grade = VALUES(final_grade),
                    remarks = VALUES(remarks),
                    teacher_name = VALUES(teacher_name)");
            $stmt->execute([
                $lrn, $student_name, ($student_age !== '' ? $student_age : null), ($student_sex !== '' ? $student_sex : null),
                $grade_level, $section, $school_year, $semester,
                $subject_category, $subject_code, $subject_name, $q1, $q2, $q3, $q4, $final_grade, $remarks, $teacher_name
            ]);
            log_audit_action($pdo, $user_name, $user_role, "Encoded New Grade: {$student_name} (LRN: {$lrn}) - {$subject_name}");
            $success_msg = "Grade record for <strong>" . htmlspecialchars($student_name) . "</strong> ({$subject_name}) successfully encoded!";
        }
    }
}

// -----------------------------------------------------------------------------
// 3. Handle Delete Grade
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_grade') {
    $target_id = (int)($_POST['target_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM student_grades WHERE id = ?");
    $stmt->execute([$target_id]);
    $rec = $stmt->fetch();

    if ($rec) {
        $del = $pdo->prepare("DELETE FROM student_grades WHERE id = ?");
        $del->execute([$target_id]);
        log_audit_action($pdo, $user_name, $user_role, "Deleted Grade Record ID {$target_id}: {$rec['student_name']} - {$rec['subject_name']}");
        $success_msg = "Grade record for <strong>" . htmlspecialchars($rec['student_name']) . "</strong> ({$rec['subject_name']}) has been deleted.";
    } else {
        $error_msg = "Grade record not found.";
    }
}

// -----------------------------------------------------------------------------
// 4. Query Filters & Data
// -----------------------------------------------------------------------------
$search = trim($_GET['search'] ?? '');
$sy_filter = trim($_GET['sy'] ?? 'ALL');
$sem_filter = trim($_GET['sem'] ?? 'ALL');
$grade_filter = trim($_GET['grade'] ?? 'ALL');
$section_filter = trim($_GET['section'] ?? 'ALL');

$where = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(g.lrn LIKE ? OR g.student_name LIKE ? OR g.subject_name LIKE ?)";
    $term = "%{$search}%";
    $params = array_merge($params, [$term, $term, $term]);
}

if ($sy_filter !== 'ALL' && $sy_filter !== '') {
    $where[] = "g.school_year = ?";
    $params[] = $sy_filter;
}

if ($sem_filter !== 'ALL' && $sem_filter !== '') {
    $where[] = "g.semester = ?";
    $params[] = $sem_filter;
}

if ($grade_filter !== 'ALL' && $grade_filter !== '') {
    $where[] = "g.grade_level = ?";
    $params[] = $grade_filter;
}

if ($section_filter !== 'ALL' && $section_filter !== '') {
    $where[] = "g.section = ?";
    $params[] = $section_filter;
}

$where_clause = implode(' AND ', $where);

// KPI Aggregates
$kpi_students = (int)$pdo->query("SELECT COUNT(DISTINCT lrn) FROM student_grades")->fetchColumn();
$kpi_records = (int)$pdo->query("SELECT COUNT(*) FROM student_grades")->fetchColumn();
$kpi_passed = (int)$pdo->query("SELECT COUNT(*) FROM student_grades WHERE remarks = 'Passed'")->fetchColumn();
$kpi_rate = ($kpi_records > 0) ? round(($kpi_passed / $kpi_records) * 100, 1) : 0;
$kpi_subjects = (int)$pdo->query("SELECT COUNT(DISTINCT subject_name) FROM student_grades")->fetchColumn();

// Fetch Filter Dropdown Distinct Values
$distinct_sy = $pdo->query("SELECT DISTINCT school_year FROM student_grades ORDER BY school_year DESC")->fetchAll(PDO::FETCH_COLUMN);
$distinct_grades = $pdo->query("SELECT DISTINCT grade_level FROM student_grades ORDER BY grade_level ASC")->fetchAll(PDO::FETCH_COLUMN);
$distinct_sections = $pdo->query("SELECT DISTINCT section FROM student_grades WHERE section IS NOT NULL AND section != '' ORDER BY section ASC")->fetchAll(PDO::FETCH_COLUMN);

// Fetch Main Grade Records
$list_stmt = $pdo->prepare("SELECT g.* FROM student_grades g WHERE {$where_clause} ORDER BY g.school_year DESC, g.semester ASC, g.student_name ASC, g.subject_name ASC LIMIT 250");
$list_stmt->execute($params);
$grades_list = $list_stmt->fetchAll();

// Pre-fetch Registered Students for Auto-fill in Add Modal
$reg_students = $pdo->query("SELECT id_number, full_name, year_level, section FROM users WHERE role = 'student' AND id_number IS NOT NULL AND id_number != '' ORDER BY full_name ASC LIMIT 100")->fetchAll();
?>

<div class="content-card">

  <!-- Alert Notifications -->
  <?php if (!empty($success_msg)): ?>
    <div style="background: #ecfdf5; border-left: 4px solid #10b981; padding: 14px 18px; border-radius: 8px; margin-bottom: 22px; color: #065f46; display: flex; align-items: center; justify-content: space-between;">
      <div><?= $success_msg ?></div>
      <button onclick="this.parentElement.remove()" style="background: none; border: none; font-size: 1.2rem; cursor: pointer; color: #065f46;">&times;</button>
    </div>
  <?php endif; ?>

  <?php if (!empty($error_msg)): ?>
    <div style="background: #fef2f2; border-left: 4px solid #ef4444; padding: 14px 18px; border-radius: 8px; margin-bottom: 22px; color: #991b1b; display: flex; align-items: center; justify-content: space-between;">
      <div><?= htmlspecialchars($error_msg) ?></div>
      <button onclick="this.parentElement.remove()" style="background: none; border: none; font-size: 1.2rem; cursor: pointer; color: #991b1b;">&times;</button>
    </div>
  <?php endif; ?>

  <!-- KPI Stat Counters -->
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 26px;">
    
    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Graded Students</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #0f172a; margin-top: 6px;"><?= number_format($kpi_students) ?></div>
      <div style="font-size: 0.78rem; color: #64748b; margin-top: 4px;">Registered learners with encoded grades</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Total Subject Grades</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #0284c7; margin-top: 6px;"><?= number_format($kpi_records) ?></div>
      <div style="font-size: 0.78rem; color: #0284c7; margin-top: 4px;">Quarterly &amp; final rating entries</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Overall Passing Rate</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #16a34a; margin-top: 6px;"><?= $kpi_rate ?>%</div>
      <div style="font-size: 0.78rem; color: #16a34a; margin-top: 4px;"><?= number_format($kpi_passed) ?> passed subject ratings</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Active Subjects</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #8b5cf6; margin-top: 6px;"><?= number_format($kpi_subjects) ?></div>
      <div style="font-size: 0.78rem; color: #8b5cf6; margin-top: 4px;">Core, applied &amp; specialized curriculum</div>
    </div>

  </div>

  <!-- Action Bar & Filter Controls -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 22px;">
    
    <!-- Action Buttons -->
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
      <button type="button" class="btn-primary-cta" onclick="openUploadModal()" style="display: inline-flex; align-items: center; gap: 6px; background: #0284c7; padding: 10px 18px; font-size: 0.88rem;">
        <span>📂 Upload CSV / Excel</span>
      </button>

      <button type="button" class="btn-primary-cta" onclick="openAddGradeModal()" style="display: inline-flex; align-items: center; gap: 6px; background: #16a34a; padding: 10px 18px; font-size: 0.88rem;">
        <span>➕ Encode Single Grade</span>
      </button>

      <a href="download_grade_template.php" class="btn-primary-cta" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; text-decoration: none; padding: 10px 16px; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px;">
        <span>📥 Download CSV Template</span>
      </a>
    </div>

    <!-- Search & Filter Form -->
    <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
      <input 
        type="text" 
        name="search" 
        class="form-control" 
        placeholder="Search LRN, name, subject..." 
        value="<?= htmlspecialchars($search) ?>"
        style="width: 220px;"
      />

      <select name="sy" class="form-control" style="width: auto;" onchange="this.form.submit()">
        <option value="ALL">All School Years</option>
        <?php foreach ($distinct_sy as $sy_opt): ?>
          <option value="<?= htmlspecialchars($sy_opt) ?>" <?= $sy_filter === $sy_opt ? 'selected' : '' ?>><?= htmlspecialchars($sy_opt) ?></option>
        <?php endforeach; ?>
        <?php if (!in_array('2025-2026', $distinct_sy)): ?>
          <option value="2025-2026" <?= $sy_filter === '2025-2026' ? 'selected' : '' ?>>2025-2026</option>
        <?php endif; ?>
      </select>

      <select name="sem" class="form-control" style="width: auto;" onchange="this.form.submit()">
        <option value="ALL">All Semesters</option>
        <option value="1st Semester" <?= $sem_filter === '1st Semester' ? 'selected' : '' ?>>1st Sem</option>
        <option value="2nd Semester" <?= $sem_filter === '2nd Semester' ? 'selected' : '' ?>>2nd Sem</option>
      </select>

      <button type="submit" class="btn-primary-cta" style="padding: 10px 16px; font-size: 0.85rem;">Filter</button>
      
      <?php if ($search !== '' || $sy_filter !== 'ALL' || $sem_filter !== 'ALL' || $grade_filter !== 'ALL' || $section_filter !== 'ALL'): ?>
        <a href="grades_management.php" class="btn-primary-cta" style="background: #e2e8f0; color: #475569; padding: 10px 14px; font-size: 0.85rem; text-decoration: none;">Reset</a>
      <?php endif; ?>
    </form>

  </div>

  <!-- Grades Table -->
  <div class="table-container">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Student LRN &amp; Name</th>
          <th>Grade &amp; Section</th>
          <th>School Year</th>
          <th>Subject &amp; Category</th>
          <th style="text-align: center;">Term 1</th>
          <th style="text-align: center;">Term 2</th>
          <th style="text-align: center;">Term 3</th>
          <th style="text-align: center;">Final Grade</th>
          <th style="text-align: center;">Remarks</th>
          <th style="text-align: center; min-width: 130px;">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($grades_list)): ?>
          <tr>
            <td colspan="10" style="text-align: center; color: #94a3b8; padding: 48px 20px;">
              <div style="font-size: 2.2rem; margin-bottom: 8px;">📊</div>
              <div style="font-weight: 700; color: #475569; font-size: 1rem;">No grade records found</div>
              <div style="font-size: 0.85rem; color: #94a3b8; margin-top: 4px;">Click <strong>"Upload CSV / Excel"</strong> or <strong>"Encode Single Grade"</strong> to add records.</div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($grades_list as $row): 
            $is_passed = (strtolower($row['remarks'] ?? '') === 'passed');
            $has_rem = !empty(trim((string)($row['remarks'] ?? '')));
            $rem_bg = !$has_rem ? '#f8fafc' : ($is_passed ? '#ecfdf5' : '#fef2f2');
            $rem_color = !$has_rem ? '#64748b' : ($is_passed ? '#047857' : '#b91c1c');
            $rem_border = !$has_rem ? '#e2e8f0' : ($is_passed ? '#a7f3d0' : '#fecaca');
            $cat_label = $row['subject_category'] ?? 'Core Subjects';
            $cat_bg = (stripos($cat_label, 'Elective') !== false) ? '#ede9fe' : '#e0f2fe';
            $cat_col = (stripos($cat_label, 'Elective') !== false) ? '#6d28d9' : '#0369a1';
          ?>
            <tr>
              <td>
                <div style="font-weight: 700; color: #0f172a;"><?= htmlspecialchars($row['student_name']) ?></div>
                <div style="font-size: 0.76rem; color: #64748b; font-family: monospace;">LRN: <?= htmlspecialchars($row['lrn']) ?></div>
              </td>
              <td>
                <div><?= htmlspecialchars($row['grade_level']) ?></div>
                <div style="font-size: 0.78rem; color: #64748b;"><?= htmlspecialchars($row['section'] ?: 'No section') ?></div>
              </td>
              <td>
                <div style="font-weight: 600; color: #334155;"><?= htmlspecialchars($row['school_year']) ?></div>
                <div style="font-size: 0.76rem; color: #64748b;"><?= htmlspecialchars($row['semester']) ?></div>
              </td>
              <td>
                <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($row['subject_name']) ?></div>
                <div style="display: flex; gap: 4px; flex-wrap: wrap; margin-top: 3px;">
                  <span style="font-size: 0.7rem; font-weight: 700; background: <?= $cat_bg ?>; color: <?= $cat_col ?>; padding: 1px 6px; border-radius: 4px;"><?= htmlspecialchars($cat_label) ?></span>
                  <?php if (!empty($row['subject_code'])): ?>
                    <span style="font-size: 0.7rem; background: #f1f5f9; color: #475569; padding: 1px 6px; border-radius: 4px;"><?= htmlspecialchars($row['subject_code']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td style="text-align: center; font-weight: 600; color: #334155;">
                <?= ($row['q1'] !== null) ? number_format($row['q1'], 0) : '&ndash;' ?>
              </td>
              <td style="text-align: center; font-weight: 600; color: #334155;">
                <?= ($row['q2'] !== null) ? number_format($row['q2'], 0) : '&ndash;' ?>
              </td>
              <td style="text-align: center; font-weight: 600; color: #334155;">
                <?= ($row['q3'] !== null) ? number_format($row['q3'], 0) : '&ndash;' ?>
              </td>
              <td style="text-align: center; font-weight: 800; font-size: 0.95rem; color: <?= ($row['final_grade'] !== null && $row['final_grade'] >= 75) ? '#15803d' : ($row['final_grade'] !== null ? '#b91c1c' : '#64748b') ?>;">
                <?= ($row['final_grade'] !== null) ? number_format($row['final_grade'], 0) : '&ndash;' ?>
              </td>
              <td style="text-align: center;">
                <?php if ($has_rem): ?>
                  <span style="background: <?= $rem_bg ?>; color: <?= $rem_color ?>; border: 1px solid <?= $rem_border ?>; padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 800;">
                    <?= htmlspecialchars($row['remarks']) ?>
                  </span>
                <?php else: ?>
                  <span style="color: #94a3b8; font-size: 0.75rem;">In Progress</span>
                <?php endif; ?>
              </td>
              <td style="text-align: center; white-space: nowrap;">
                <button type="button" 
                  class="btn-primary-cta" 
                  style="padding: 6px 10px; font-size: 0.78rem; background: #f8fafc; color: #0284c7; border: 1px solid #bae6fd; box-shadow: none;"
                  onclick='viewStudentCard(<?= json_encode($row['lrn']) ?>, <?= json_encode($row['student_name']) ?>, <?= json_encode($row['school_year']) ?>, <?= json_encode($row['semester']) ?>)'
                  title="View Learner's Performance Report">
                  📜 Report
                </button>
                <button type="button" 
                  class="btn-primary-cta" 
                  style="padding: 6px 10px; font-size: 0.78rem; background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; box-shadow: none;"
                  onclick='editGrade(<?= json_encode($row) ?>)'
                  title="Edit Grade">
                  ✏️
                </button>
                <button type="button" 
                  class="btn-primary-cta" 
                  style="padding: 6px 10px; font-size: 0.78rem; background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; box-shadow: none;"
                  onclick="deleteGrade(<?= $row['id'] ?>, '<?= htmlspecialchars(addslashes($row['student_name'])) ?>', '<?= htmlspecialchars(addslashes($row['subject_name'])) ?>')"
                  title="Delete Record">
                  🗑️
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 1: Batch Upload CSV                                                 -->
<!-- ========================================================================= -->
<div id="uploadModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
  <div style="background: white; border-radius: 16px; max-width: 580px; width: 100%; padding: 28px; box-shadow: 0 20px 40px rgba(0,0,0,0.25); max-height: 90vh; overflow-y: auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
      <h2 style="margin: 0; font-size: 1.25rem; color: #0f172a; display: flex; align-items: center; gap: 8px;">
        <span>📂</span> Batch Upload Student Grades (CSV)
      </h2>
      <button onclick="closeUploadModal()" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer;">&times;</button>
    </div>

    <p style="font-size: 0.88rem; color: #64748b; margin-top: 0; line-height: 1.5;">
      Upload an official TagSci Term 1&ndash;3 grading sheet in CSV format. If your file is in Excel (.xlsx), click <strong>File &gt; Save As &gt; CSV (Comma delimited)</strong>.
    </p>

    <div style="background: #f8fafc; border: 1.5px dashed #cbd5e1; border-radius: 12px; padding: 18px; margin-bottom: 20px; text-align: center;">
      <div style="font-size: 0.84rem; color: #475569; margin-bottom: 10px;">
        💡 Kailangan ng bagong TagSci Term 1&ndash;3 CSV template?
      </div>
      <a href="download_grade_template.php" style="display: inline-flex; align-items: center; gap: 6px; background: #ffffff; color: #0284c7; border: 1.5px solid #0284c7; padding: 8px 16px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; text-decoration: none;">
        📥 Download Official CSV Template (.csv)
      </a>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action" value="upload_csv">

      <div style="margin-bottom: 16px;">
        <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Select CSV File *</label>
        <input type="file" name="csv_file" accept=".csv" required class="form-control" style="padding: 10px;">
        <small style="color: #64748b; font-size: 0.76rem;">Accepted format: .csv (UTF-8 or standard Comma-delimited)</small>
      </div>

      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 20px;">
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Default School Year</label>
          <input type="text" name="fallback_school_year" value="2026-2027" class="form-control" placeholder="2026-2027">
          <small style="color: #64748b; font-size: 0.74rem;">Gagamitin kung walang SY column sa CSV</small>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Default Academic Period</label>
          <select name="fallback_semester" class="form-control">
            <option value="Term 1-3 (SY)" selected>Term 1&ndash;3 (Full School Year)</option>
            <option value="1st Semester">1st Semester</option>
            <option value="2nd Semester">2nd Semester</option>
          </select>
          <small style="color: #64748b; font-size: 0.74rem;">Gagamitin kung walang Sem/Term column sa CSV</small>
        </div>
      </div>

      <div style="display: flex; justify-content: flex-end; gap: 10px;">
        <button type="button" onclick="closeUploadModal()" class="btn-primary-cta" style="background: #e2e8f0; color: #475569;">Cancel</button>
        <button type="submit" class="btn-primary-cta" style="background: #0284c7; padding: 10px 22px;">Upload &amp; Import Grades</button>
      </div>
    </form>
  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 2: Add / Edit Single Grade Record                                   -->
<!-- ========================================================================= -->
<div id="gradeModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
  <div style="background: white; border-radius: 16px; max-width: 650px; width: 100%; padding: 28px; box-shadow: 0 20px 40px rgba(0,0,0,0.25); max-height: 90vh; overflow-y: auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
      <h2 id="modalTitle" style="margin: 0; font-size: 1.25rem; color: #0f172a;">Encode Student Grade</h2>
      <button onclick="closeGradeModal()" style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer;">&times;</button>
    </div>

    <!-- Quick Student Lookup Auto-fill -->
    <div id="quickStudentPickerRow" style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px;">
      <label style="display: block; font-weight: 700; font-size: 0.8rem; color: #166534; margin-bottom: 6px;">⚡ Quick Auto-Fill mula sa Registered Students:</label>
      <select id="studentPicker" class="form-control" style="background: white;" onchange="autoFillStudent(this)">
        <option value="">-- Piliin ang estudyante para mag-auto fill --</option>
        <?php foreach ($reg_students as $st): ?>
          <option value="<?= htmlspecialchars($st['id_number']) ?>" 
                  data-name="<?= htmlspecialchars($st['full_name']) ?>"
                  data-grade="<?= htmlspecialchars($st['year_level'] ?: 'Grade 11') ?>"
                  data-sec="<?= htmlspecialchars($st['section'] ?: '') ?>">
            <?= htmlspecialchars($st['full_name']) ?> (LRN: <?= htmlspecialchars($st['id_number']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <form method="POST" id="gradeForm">
      <input type="hidden" name="action" value="save_grade">
      <input type="hidden" name="edit_id" id="form_edit_id" value="0">

      <div style="display: grid; grid-template-columns: 1.2fr 1.8fr; gap: 14px; margin-bottom: 14px;">
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Student LRN (12 Digits) *</label>
          <input type="text" name="lrn" id="form_lrn" required class="form-control" placeholder="40723170020" maxlength="12">
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Student Full Name *</label>
          <input type="text" name="student_name" id="form_student_name" required class="form-control" placeholder="MANAHAN, REI JOYCE FARRAH E.">
        </div>
      </div>

      <div style="display: grid; grid-template-columns: 0.7fr 0.8fr 1fr 1.3fr; gap: 10px; margin-bottom: 14px;">
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Age</label>
          <input type="text" name="student_age" id="form_student_age" class="form-control" placeholder="16">
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Sex</label>
          <select name="student_sex" id="form_student_sex" class="form-control">
            <option value="FEMALE">FEMALE</option>
            <option value="MALE">MALE</option>
          </select>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Grade Level *</label>
          <select name="grade_level" id="form_grade_level" class="form-control">
            <option value="Grade 11">Grade 11</option>
            <option value="Grade 12">Grade 12</option>
            <option value="Grade 10">Grade 10</option>
            <option value="Grade 9">Grade 9</option>
            <option value="Grade 8">Grade 8</option>
            <option value="Grade 7">Grade 7</option>
          </select>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Section</label>
          <input type="text" name="section" id="form_section" class="form-control" placeholder="NOETHER">
        </div>
      </div>

      <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 14px;">
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">School Year *</label>
          <input type="text" name="school_year" id="form_school_year" required value="2026-2027" class="form-control" placeholder="2026-2027">
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Period</label>
          <select name="semester" id="form_semester" class="form-control">
            <option value="Term 1-3 (SY)" selected>Term 1-3 (Full SY)</option>
            <option value="1st Semester">1st Semester</option>
            <option value="2nd Semester">2nd Semester</option>
          </select>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Adviser Name</label>
          <input type="text" name="teacher_name" id="form_teacher_name" class="form-control" placeholder="ROLDAN DUMALAGAN">
        </div>
      </div>

      <div style="display: grid; grid-template-columns: 1.1fr 0.9fr 1.8fr; gap: 12px; margin-bottom: 14px;">
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Subject Category *</label>
          <select name="subject_category" id="form_subject_category" class="form-control">
            <option value="Core Subjects">Core Subjects</option>
            <option value="Elective Subjects">Elective Subjects</option>
          </select>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Subject Code</label>
          <input type="text" name="subject_code" id="form_subject_code" class="form-control" placeholder="GENMATH-11">
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.82rem; margin-bottom: 5px; color: #334155;">Learning Area / Subject Title *</label>
          <input type="text" name="subject_name" id="form_subject_name" required class="form-control" placeholder="General Mathematics">
        </div>
      </div>

      <!-- Term 1, 2, 3 Grades & Live Average -->
      <div style="background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 16px; margin-bottom: 20px;">
        <label style="display: block; font-weight: 700; font-size: 0.85rem; color: #1e293b; margin-bottom: 10px;">Term Ratings (Numeric 60 - 100):</label>
        
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1.2fr; gap: 10px; align-items: center;">
          <div>
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #64748b; margin-bottom: 4px;">Term 1</label>
            <input type="number" step="1" min="50" max="100" name="q1" id="form_q1" class="form-control" placeholder="e.g. 94" oninput="computeLiveAverage()">
          </div>
          <div>
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #64748b; margin-bottom: 4px;">Term 2</label>
            <input type="number" step="1" min="50" max="100" name="q2" id="form_q2" class="form-control" placeholder="e.g. 92" oninput="computeLiveAverage()">
          </div>
          <div>
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: #64748b; margin-bottom: 4px;">Term 3</label>
            <input type="number" step="1" min="50" max="100" name="q3" id="form_q3" class="form-control" placeholder="e.g. 95" oninput="computeLiveAverage()">
          </div>
          <div style="background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; text-align: center;">
            <div style="font-size: 0.7rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Final Grade</div>
            <div id="liveFinalRating" style="font-size: 1.25rem; font-weight: 800; color: #16a34a; margin-top: 2px;">--</div>
            <div id="liveRemarks" style="font-size: 0.7rem; font-weight: 800; color: #64748b;">In Progress</div>
          </div>
        </div>
      </div>

      <div style="display: flex; justify-content: flex-end; gap: 10px;">
        <button type="button" onclick="closeGradeModal()" class="btn-primary-cta" style="background: #e2e8f0; color: #475569;">Cancel</button>
        <button type="submit" id="btnSubmitGrade" class="btn-primary-cta" style="background: #16a34a; padding: 10px 24px;">Save Grade Record</button>
      </div>
    </form>
  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 3: TagSci Official Learner's Performance Report Modal               -->
<!-- ========================================================================= -->
<div id="sf9Modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.75); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
  <div style="background: white; border-radius: 16px; max-width: 820px; width: 100%; padding: 32px; box-shadow: 0 20px 45px rgba(0,0,0,0.3); max-height: 92vh; overflow-y: auto;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1.5px solid #e2e8f0; padding-bottom: 12px;">
      <div style="display: flex; align-items: center; gap: 10px;">
        <span style="font-size: 1.6rem;">📜</span>
        <div>
          <h2 style="margin: 0; font-size: 1.15rem; color: #0f172a;">Taguig Science High School &mdash; Learner's Performance Report</h2>
          <div style="font-size: 0.78rem; color: #64748b;">Term 1, 2 &amp; 3 Official Progress Report</div>
        </div>
      </div>
      <div style="display: flex; gap: 8px; align-items: center;">
        <?php if (in_array($user_role, ['admin', 'registrar'])): ?>
          <button onclick="printSF9()" class="btn-primary-cta" style="background: #0284c7; padding: 6px 14px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 4px;">
            🖨️ Print Report
          </button>
        <?php else: ?>
          <span style="background: #fee2e2; color: #991b1b; padding: 4px 10px; border-radius: 12px; font-size: 0.74rem; font-weight: 800;">🔒 View-Only</span>
        <?php endif; ?>
        <button onclick="closeSF9Modal()" style="background: none; border: none; font-size: 1.6rem; color: #64748b; cursor: pointer;">&times;</button>
      </div>
    </div>

    <!-- TagSci Performance Report Card Area -->
    <div id="sf9PrintArea" style="font-family: Arial, Helvetica, sans-serif; color: #0f172a;">
      <!-- Official Dual-Logo Header matching Photo 7 -->
      <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px;">
        <img src="assets/templates/deped_seal.jpg" alt="DepEd Seal" style="width: 72px; height: 72px; object-fit: contain;">
        <div style="text-align: center; line-height: 1.25;">
          <div style="font-size: 0.86rem;">Republic of the Philippines</div>
          <div style="font-size: 0.88rem;">Department of Education</div>
          <div style="font-size: 0.84rem;">Schools Division Office of Taguig and Pateros</div>
          <div style="font-size: 0.84rem;">Taguig City</div>
          <div style="font-size: 1.05rem; font-weight: 900; margin-top: 2px;">TAGUIG SCIENCE HIGH SCHOOL</div>
          <div style="font-size: 0.98rem; font-weight: 900;">LEARNER'S PERFORMANCE REPORT</div>
          <div style="font-size: 0.86rem; font-weight: 600;">School Year <span id="sf9SY">2026-2027</span></div>
        </div>
        <img src="assets/templates/tagsci_seal.png" alt="TagSci Seal" style="width: 72px; height: 72px; object-fit: contain;">
      </div>

      <!-- Learner Meta Grid matching Photo 7 -->
      <div style="display: grid; grid-template-columns: 1.6fr 0.7fr 1fr; gap: 8px 16px; margin-bottom: 14px; font-size: 0.88rem;">
        <div><strong>Name:</strong> <span id="sf9StudentName" style="border-bottom: 1px solid #0f172a; padding: 0 6px;">--</span></div>
        <div><strong>Age:</strong> <span id="sf9Age" style="border-bottom: 1px solid #0f172a; padding: 0 12px;">--</span></div>
        <div><strong>Sex:</strong> <span id="sf9Sex" style="border-bottom: 1px solid #0f172a; padding: 0 12px;">--</span></div>
        <div><strong>LRN:</strong> <span id="sf9LRN" style="border-bottom: 1px solid #0f172a; padding: 0 6px; font-family: monospace; font-weight: 700;">--</span></div>
        <div><strong>Grade:</strong> <span id="sf9Grade" style="border-bottom: 1px solid #0f172a; padding: 0 10px;">--</span></div>
        <div><strong>Section:</strong> <span id="sf9Section" style="border-bottom: 1px solid #0f172a; padding: 0 8px;">--</span></div>
      </div>

      <div style="text-align: center; font-weight: 900; font-size: 0.92rem; margin: 14px 0 8px 0; text-transform: uppercase;">
        LEARNING PROGRESS AND ACHIEVEMENT
      </div>

      <!-- Subjects & Grades Table with TERM 1, 2, 3 -->
      <div style="margin-bottom: 24px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.86rem; border: 1.5px solid #0f172a;">
          <thead>
            <tr style="background: #f8fafc;">
              <th rowspan="2" style="padding: 8px 12px; text-align: center; border: 1px solid #0f172a; font-weight: 800;">Learning Areas</th>
              <th colspan="3" style="padding: 6px; text-align: center; border: 1px solid #0f172a; font-weight: 800;">TERM</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 85px; font-weight: 800;">Final<br>Grade</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 105px; font-weight: 800;">Remarks</th>
            </tr>
            <tr style="background: #f8fafc;">
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800;">1</th>
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800;">2</th>
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800;">3</th>
            </tr>
          </thead>
          <tbody id="sf9TableBody">
            <!-- Dynamically populated via JavaScript -->
          </tbody>
          <tfoot>
            <tr style="font-weight: 800;">
              <td colspan="4" style="padding: 8px 12px; border: 1px solid #0f172a; text-align: center; font-size: 0.9rem;">
                General Average
              </td>
              <td id="sf9GWA" style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center; font-size: 0.95rem;">--</td>
              <td id="sf9FinalRemarks" style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center;">--</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- Official Signatures Footer matching Photo 7 -->
      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 36px; margin-top: 24px;">
        <div>
          <div style="font-size: 0.86rem; margin-bottom: 18px;">Adviser:</div>
          <div id="sf9Adviser" style="font-weight: 800; font-size: 0.9rem; text-transform: uppercase;">ROLDAN DUMALAGAN</div>
        </div>
        <div style="text-align: center;">
          <div style="font-size: 0.86rem; margin-bottom: 18px;">School Principal</div>
          <div style="font-weight: 800; font-size: 0.9rem; text-transform: uppercase;">DONALD S. BRUNO</div>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 4: Delete Confirmation                                              -->
<!-- ========================================================================= -->
<div id="deleteModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
  <div style="background: white; border-radius: 16px; max-width: 440px; width: 100%; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.25);">
    <h3 style="margin-top: 0; color: #991b1b; display: flex; align-items: center; gap: 8px;">
      <span>⚠️</span> Delete Grade Record
    </h3>
    <p style="font-size: 0.88rem; color: #475569; line-height: 1.5;" id="deleteConfirmText">
      Are you sure you want to delete this grade record?
    </p>
    <form method="POST">
      <input type="hidden" name="action" value="delete_grade">
      <input type="hidden" name="target_id" id="deleteTargetId" value="0">
      <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
        <button type="button" onclick="closeDeleteModal()" class="btn-primary-cta" style="background: #e2e8f0; color: #475569;">Cancel</button>
        <button type="submit" class="btn-primary-cta" style="background: #dc2626; color: white;">Yes, Delete Record</button>
      </div>
    </form>
  </div>
</div>

<!-- JavaScript for Modals & Auto-calculation -->
<script>
// Auto-fill student details
function autoFillStudent(selectElem) {
  const opt = selectElem.options[selectElem.selectedIndex];
  if (!opt || !opt.value) return;
  document.getElementById('form_lrn').value = opt.value;
  document.getElementById('form_student_name').value = opt.getAttribute('data-name') || '';
  document.getElementById('form_grade_level').value = opt.getAttribute('data-grade') || 'Grade 11';
  document.getElementById('form_section').value = opt.getAttribute('data-sec') || '';
}

// Live calculation of Final Grade (only completes when all 3 Terms are entered)
function computeLiveAverage() {
  const t1 = parseFloat(document.getElementById('form_q1').value);
  const t2 = parseFloat(document.getElementById('form_q2').value);
  const t3 = parseFloat(document.getElementById('form_q3').value);
  const ratingElem = document.getElementById('liveFinalRating');
  const remarksElem = document.getElementById('liveRemarks');

  if (!isNaN(t1) && !isNaN(t2) && !isNaN(t3)) {
    const avg = Math.round((t1 + t2 + t3) / 3);
    ratingElem.innerText = avg;
    if (avg >= 75) {
      ratingElem.style.color = '#16a34a';
      remarksElem.innerText = 'PASSED';
      remarksElem.style.color = '#16a34a';
    } else {
      ratingElem.style.color = '#dc2626';
      remarksElem.innerText = 'FAILED';
      remarksElem.style.color = '#dc2626';
    }
  } else {
    ratingElem.innerText = '--';
    ratingElem.style.color = '#64748b';
    remarksElem.innerText = (!isNaN(t1) || !isNaN(t2)) ? 'Term In Progress' : 'Pending';
    remarksElem.style.color = '#64748b';
  }
}

// Upload Modal
function openUploadModal() {
  document.getElementById('uploadModal').style.display = 'flex';
}
function closeUploadModal() {
  document.getElementById('uploadModal').style.display = 'none';
}

// Add/Edit Grade Modal
function openAddGradeModal() {
  document.getElementById('modalTitle').innerText = 'Encode Student Grade';
  document.getElementById('form_edit_id').value = '0';
  document.getElementById('gradeForm').reset();
  document.getElementById('quickStudentPickerRow').style.display = 'block';
  document.getElementById('btnSubmitGrade').innerText = 'Save Grade Record';
  computeLiveAverage();
  document.getElementById('gradeModal').style.display = 'flex';
}

function editGrade(row) {
  document.getElementById('modalTitle').innerText = 'Edit Student Grade';
  document.getElementById('form_edit_id').value = row.id;
  document.getElementById('form_lrn').value = row.lrn;
  document.getElementById('form_student_name').value = row.student_name;
  document.getElementById('form_student_age').value = row.student_age || '';
  document.getElementById('form_student_sex').value = row.student_sex || 'FEMALE';
  document.getElementById('form_grade_level').value = row.grade_level;
  document.getElementById('form_section').value = row.section || '';
  document.getElementById('form_school_year').value = row.school_year;
  document.getElementById('form_semester').value = row.semester || 'Term 1-3 (SY)';
  document.getElementById('form_teacher_name').value = row.teacher_name || '';
  document.getElementById('form_subject_category').value = row.subject_category || 'Core Subjects';
  document.getElementById('form_subject_code').value = row.subject_code || '';
  document.getElementById('form_subject_name').value = row.subject_name;
  document.getElementById('form_q1').value = row.q1 !== null ? row.q1 : '';
  document.getElementById('form_q2').value = row.q2 !== null ? row.q2 : '';
  document.getElementById('form_q3').value = row.q3 !== null ? row.q3 : '';
  document.getElementById('quickStudentPickerRow').style.display = 'none';
  document.getElementById('btnSubmitGrade').innerText = 'Update Grade Record';
  computeLiveAverage();
  document.getElementById('gradeModal').style.display = 'flex';
}

function closeGradeModal() {
  document.getElementById('gradeModal').style.display = 'none';
}

// Delete Modal
function deleteGrade(id, studentName, subjectName) {
  document.getElementById('deleteTargetId').value = id;
  document.getElementById('deleteConfirmText').innerHTML = `Are you sure you want to permanently delete the grade record for <strong>${studentName}</strong> (${subjectName})?`;
  document.getElementById('deleteModal').style.display = 'flex';
}
function closeDeleteModal() {
  document.getElementById('deleteModal').style.display = 'none';
}

// Learner's Performance Report Viewer (Grouped Core Subjects + Elective Subjects, Term 1-2-3)
const allGrades = <?= json_encode($grades_list) ?>;

function viewStudentCard(lrn, studentName, sy, sem) {
  const studentGrades = allGrades.filter(g => g.lrn === lrn && g.school_year === sy);
  const firstRec = studentGrades[0] || {};

  document.getElementById('sf9StudentName').innerText = studentName;
  document.getElementById('sf9LRN').innerText = lrn;
  document.getElementById('sf9SY').innerText = sy;
  document.getElementById('sf9Age').innerText = firstRec.student_age || '—';
  document.getElementById('sf9Sex').innerText = firstRec.student_sex || '—';
  document.getElementById('sf9Grade').innerText = (firstRec.grade_level || '').replace('Grade ', '') || '11';
  document.getElementById('sf9Section').innerText = firstRec.section || '—';
  document.getElementById('sf9Adviser').innerText = firstRec.teacher_name || 'FACULTY ADVISER';

  const tbody = document.getElementById('sf9TableBody');
  tbody.innerHTML = '';

  let totalPoints = 0;
  let subjectCount = 0;

  if (studentGrades.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 20px; color: #94a3b8;">No records found for this school year.</td></tr>';
    document.getElementById('sf9GWA').innerText = '';
    document.getElementById('sf9FinalRemarks').innerText = '';
  } else {
    const coreList = studentGrades.filter(r => (r.subject_category || 'Core Subjects').toLowerCase().indexOf('elective') === -1);
    const elecList = studentGrades.filter(r => (r.subject_category || '').toLowerCase().indexOf('elective') !== -1);

    const renderGroup = (title, rows) => {
      if (rows.length === 0) return;
      const hdrTr = document.createElement('tr');
      hdrTr.innerHTML = `<td style="padding: 6px 12px; border: 1px solid #0f172a; font-weight: 800; text-align: center; background: #f8fafc;">${title}:</td>
        <td style="border: 1px solid #0f172a; background: #f8fafc;"></td>
        <td style="border: 1px solid #0f172a; background: #f8fafc;"></td>
        <td style="border: 1px solid #0f172a; background: #f8fafc;"></td>
        <td style="border: 1px solid #0f172a; background: #f8fafc;"></td>
        <td style="border: 1px solid #0f172a; background: #f8fafc;"></td>`;
      tbody.appendChild(hdrTr);

      rows.forEach(row => {
        const t1 = row.q1 !== null ? Math.round(row.q1) : '';
        const t2 = row.q2 !== null ? Math.round(row.q2) : '';
        const t3 = row.q3 !== null ? Math.round(row.q3) : '';
        const fin = row.final_grade !== null ? Math.round(row.final_grade) : '';
        const rem = (row.final_grade !== null && row.remarks) ? row.remarks : '';

        if (row.final_grade !== null) {
          totalPoints += parseFloat(row.final_grade);
          subjectCount++;
        }

        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td style="padding: 6px 12px; border: 1px solid #0f172a;">${row.subject_name}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t1}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t2}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t3}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center; font-weight: 700;">${fin}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${rem}</td>
        `;
        tbody.appendChild(tr);
      });
    };

    renderGroup('Core Subjects', coreList);
    renderGroup('Elective Subjects', elecList);

    if (subjectCount > 0 && subjectCount === studentGrades.length) {
      const gwa = Math.round(totalPoints / subjectCount);
      document.getElementById('sf9GWA').innerText = gwa;
      document.getElementById('sf9FinalRemarks').innerText = (gwa >= 75) ? 'Passed' : 'Failed';
    } else {
      document.getElementById('sf9GWA').innerText = '';
      document.getElementById('sf9FinalRemarks').innerText = '';
    }
  }

  document.getElementById('sf9Modal').style.display = 'flex';
}

function closeSF9Modal() {
  document.getElementById('sf9Modal').style.display = 'none';
}

function printSF9() {
  const printContents = document.getElementById('sf9PrintArea').innerHTML;
  const originalContents = document.body.innerHTML;
  document.body.innerHTML = '<div style="padding: 30px; font-family: Arial, sans-serif;">' + printContents + '</div>';
  window.print();
  document.body.innerHTML = originalContents;
  window.location.reload();
}

// Close modals when clicking outside
window.onclick = function(e) {
  if (e.target === document.getElementById('uploadModal')) closeUploadModal();
  if (e.target === document.getElementById('gradeModal')) closeGradeModal();
  if (e.target === document.getElementById('sf9Modal')) closeSF9Modal();
  if (e.target === document.getElementById('deleteModal')) closeDeleteModal();
};
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
