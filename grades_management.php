<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$session_role_preview = strtolower($_SESSION['role'] ?? '');
if (in_array($session_role_preview, ['teacher', 'registrar'], true)) {
    $page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; Academic Records</div><h1>Student Grade Management, Encoding &amp; Print</h1><p>Upload batch grading sheets via CSV, encode or edit student grades, and view or print official TagSci Term 1&ndash;3 records.</p>';
} else {
    $page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; Academic Records</div><h1>Student Grade Records (View &amp; Print)</h1><p>View and print official Taguig Science High School Learner\'s Performance Reports.</p>';
}
require_once __DIR__ . '/includes/header.php';

// Access Control: Administrator, Registrar, and Teacher only
if (!in_array($user_role, ['admin', 'registrar', 'teacher'])) {
    header("Location: dashboard.php");
    exit();
}

$can_edit_grades = in_array($user_role, ['teacher', 'registrar'], true);
$can_print_grades = in_array($user_role, ['teacher', 'registrar', 'admin'], true);
$success_msg = '';
$error_msg = '';

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

// Enforce Teacher & Registrar write/upload authorization (Admin is View & Print only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['upload_csv', 'save_student_report', 'delete_grade', 'delete_student_report'], true) && !$can_edit_grades) {
    $error_msg = "Access Denied: Only Teachers and the Registrar are authorized to upload, encode, edit, or delete student grades. Administrator accounts are View & Print only.";
    $action = '';
}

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
            $fallback_sy = trim($_POST['fallback_school_year'] ?? '2026-2027');
            $fallback_sem = trim($_POST['fallback_semester'] ?? 'Term 1-3 (SY)');
            $default_teacher = ($user_role === 'teacher') ? $user_name : 'ROLDAN DUMALAGAN';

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

                    log_audit_action($pdo, $user_name, $user_role, "Grades CSV Imported by {$user_name} (" . strtoupper($user_role) . "): {$file_name} — {$inserted_count} new, {$updated_count} updated, {$skipped_count} skipped.");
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
// 2. Handle All-Subjects Student Report Card Save (Add / Edit All Subjects in 1 Modal)
// -----------------------------------------------------------------------------
$parse_term_grade = function($val) {
    $v = trim((string)$val);
    return ($v !== '' && is_numeric($v) && (float)$v >= 50 && (float)$v <= 100) ? (float)$v : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_student_report') {
    $lrn = trim($_POST['lrn'] ?? '');
    $student_name = trim($_POST['student_name'] ?? '');
    $student_age = trim($_POST['student_age'] ?? '');
    $student_sex = trim(strtoupper($_POST['student_sex'] ?? ''));
    $grade_level = trim($_POST['grade_level'] ?? 'Grade 11');
    $section = trim($_POST['section'] ?? '');
    $school_year = trim($_POST['school_year'] ?? '2026-2027');
    $semester = trim($_POST['semester'] ?? 'Term 1-3 (SY)');
    $teacher_name = trim($_POST['teacher_name'] ?? ($user_role === 'teacher' ? $user_name : 'ROLDAN DUMALAGAN'));

    $deleted_ids_raw = trim($_POST['deleted_ids'] ?? '');
    $row_ids = $_POST['row_id'] ?? [];
    $categories = $_POST['subject_category'] ?? [];
    $codes = $_POST['subject_code'] ?? [];
    $subjects = $_POST['subject_name'] ?? [];
    $q1s = $_POST['q1'] ?? [];
    $q2s = $_POST['q2'] ?? [];
    $q3s = $_POST['q3'] ?? [];

    if (empty($lrn) || empty($student_name)) {
        $error_msg = "Student LRN and Full Name are required fields.";
    } else {
        $pdo->beginTransaction();
        try {
            // Snapshot existing grades for audit diff tracking (who edited what)
            $prev_stmt = $pdo->prepare("SELECT id, subject_name, q1, q2, q3, final_grade FROM student_grades WHERE lrn = ? AND school_year = ?");
            $prev_stmt->execute([$lrn, $school_year]);
            $prev_by_id = [];
            $prev_by_name = [];
            foreach ($prev_stmt->fetchAll() as $prow) {
                $prev_by_id[(int)$prow['id']] = $prow;
                $prev_by_name[strtolower(trim($prow['subject_name']))] = $prow;
            }
            $change_notes = [];

            $deleted_cnt = 0;
            if ($deleted_ids_raw !== '') {
                $del_arr = array_filter(array_map('intval', explode(',', $deleted_ids_raw)), function($x) { return $x > 0; });
                if (!empty($del_arr)) {
                    foreach ($del_arr as $did) {
                        if (isset($prev_by_id[$did])) {
                            $change_notes[] = "Removed {$prev_by_id[$did]['subject_name']}";
                        }
                    }
                    $ph = implode(',', array_fill(0, count($del_arr), '?'));
                    $del_stmt = $pdo->prepare("DELETE FROM student_grades WHERE id IN ({$ph})");
                    $del_stmt->execute(array_values($del_arr));
                    $deleted_cnt = $del_stmt->rowCount();
                }
            }

            $upd_stmt = $pdo->prepare("UPDATE student_grades SET
                lrn = ?, student_name = ?, student_age = ?, student_sex = ?, grade_level = ?, section = ?,
                school_year = ?, semester = ?, subject_category = ?, subject_code = ?, subject_name = ?,
                q1 = ?, q2 = ?, q3 = ?, final_grade = ?, remarks = ?, teacher_name = ?
                WHERE id = ?");

            $ins_stmt = $pdo->prepare("INSERT INTO student_grades
                (lrn, student_name, student_age, student_sex, grade_level, section, school_year, semester, subject_category, subject_code, subject_name, q1, q2, q3, q4, final_grade, remarks, teacher_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    student_name = VALUES(student_name),
                    student_age = VALUES(student_age),
                    student_sex = VALUES(student_sex),
                    grade_level = VALUES(grade_level),
                    section = VALUES(section),
                    subject_category = VALUES(subject_category),
                    subject_code = VALUES(subject_code),
                    q1 = VALUES(q1),
                    q2 = VALUES(q2),
                    q3 = VALUES(q3),
                    final_grade = VALUES(final_grade),
                    remarks = VALUES(remarks),
                    teacher_name = VALUES(teacher_name)");

            $saved_cnt = 0;
            $age_val = ($student_age !== '') ? $student_age : null;
            $sex_val = ($student_sex !== '') ? $student_sex : null;

            foreach ($subjects as $idx => $sub_raw) {
                $sub_name = trim((string)$sub_raw);
                if ($sub_name === '') continue;

                $rid = (int)($row_ids[$idx] ?? 0);
                $cat = trim((string)($categories[$idx] ?? 'Core Subjects'));
                $cat = (stripos($cat, 'elective') !== false) ? 'Elective Subjects' : 'Core Subjects';
                $code = trim((string)($codes[$idx] ?? ''));
                $q1 = $parse_term_grade($q1s[$idx] ?? '');
                $q2 = $parse_term_grade($q2s[$idx] ?? '');
                $q3 = $parse_term_grade($q3s[$idx] ?? '');

                if ($q1 !== null && $q2 !== null && $q3 !== null) {
                    $final_grade = round(($q1 + $q2 + $q3) / 3);
                    $remarks = ($final_grade >= 75) ? 'Passed' : 'Failed';
                } else {
                    $final_grade = null;
                    $remarks = '';
                }

                if ($rid > 0) {
                    try {
                        $upd_stmt->execute([
                            $lrn, $student_name, $age_val, $sex_val, $grade_level, $section,
                            $school_year, $semester, $cat, $code, $sub_name,
                            $q1, $q2, $q3, $final_grade, $remarks, $teacher_name, $rid
                        ]);
                    } catch (PDOException $dupEx) {
                        // Handle renamed row colliding with existing subject name in same SY/sem
                        $pdo->prepare("DELETE FROM student_grades WHERE id = ?")->execute([$rid]);
                        $ins_stmt->execute([
                            $lrn, $student_name, $age_val, $sex_val, $grade_level, $section,
                            $school_year, $semester, $cat, $code, $sub_name,
                            $q1, $q2, $q3, $final_grade, $remarks, $teacher_name
                        ]);
                    }
                } else {
                    $ins_stmt->execute([
                        $lrn, $student_name, $age_val, $sex_val, $grade_level, $section,
                        $school_year, $semester, $cat, $code, $sub_name,
                        $q1, $q2, $q3, $final_grade, $remarks, $teacher_name
                    ]);
                }
                $saved_cnt++;

                // Compare old vs new scores for detailed audit log
                $old_rec = ($rid > 0 && isset($prev_by_id[$rid])) ? $prev_by_id[$rid] : ($prev_by_name[strtolower($sub_name)] ?? null);
                $fmt_g = function($v) { return ($v === null || $v === '') ? '-' : (string)round((float)$v); };
                if ($old_rec) {
                    $diffs = [];
                    if ($fmt_g($old_rec['q1']) !== $fmt_g($q1)) $diffs[] = "T1: " . $fmt_g($old_rec['q1']) . "→" . $fmt_g($q1);
                    if ($fmt_g($old_rec['q2']) !== $fmt_g($q2)) $diffs[] = "T2: " . $fmt_g($old_rec['q2']) . "→" . $fmt_g($q2);
                    if ($fmt_g($old_rec['q3']) !== $fmt_g($q3)) $diffs[] = "T3: " . $fmt_g($old_rec['q3']) . "→" . $fmt_g($q3);
                    if (!empty($diffs)) {
                        $change_notes[] = "{$sub_name} (" . implode(', ', $diffs) . ")";
                    }
                } else {
                    if ($q1 !== null || $q2 !== null || $q3 !== null) {
                        $change_notes[] = "Added {$sub_name} (T1:" . $fmt_g($q1) . ", T2:" . $fmt_g($q2) . ", T3:" . $fmt_g($q3) . ")";
                    }
                }
            }

            $pdo->commit();
            $diff_summary = !empty($change_notes)
                ? ' | Changes: ' . implode('; ', array_slice($change_notes, 0, 6)) . (count($change_notes) > 6 ? ' (+' . (count($change_notes) - 6) . ' more)' : '')
                : ' (saved/updated profile & subjects)';
            log_audit_action(
                $pdo,
                $user_name,
                $user_role,
                "Grades Edited by {$user_name} (" . strtoupper($user_role) . ") for {$student_name} (LRN: {$lrn}, SY: {$school_year}) — {$saved_cnt} subjects saved, {$deleted_cnt} removed{$diff_summary}"
            );
            $success_msg = "Successfully saved <strong>{$saved_cnt} subjects</strong> for <strong>" . htmlspecialchars($student_name) . "</strong> (S.Y. " . htmlspecialchars($school_year) . ")!";
        } catch (Exception $ex) {
            $pdo->rollBack();
            $error_msg = "Error saving student report card: " . $ex->getMessage();
        }
    }
}

// -----------------------------------------------------------------------------
// 3. Handle Delete Grade (Single Subject or Full Student SY Report)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_grade') {
    $target_id = (int)($_POST['target_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM student_grades WHERE id = ?");
    $stmt->execute([$target_id]);
    $rec = $stmt->fetch();

    if ($rec) {
        $del = $pdo->prepare("DELETE FROM student_grades WHERE id = ?");
        $del->execute([$target_id]);
        log_audit_action($pdo, $user_name, $user_role, "Grade Record Deleted by {$user_name} (" . strtoupper($user_role) . ") — ID {$target_id}: {$rec['student_name']} ({$rec['subject_name']})");
        $success_msg = "Grade record for <strong>" . htmlspecialchars($rec['student_name']) . "</strong> ({$rec['subject_name']}) has been deleted.";
    } else {
        $error_msg = "Grade record not found.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_student_report') {
    $target_lrn = trim($_POST['target_lrn'] ?? '');
    $target_sy = trim($_POST['target_sy'] ?? '');
    $target_name = trim($_POST['target_name'] ?? '');

    if ($target_lrn !== '' && $target_sy !== '') {
        $del = $pdo->prepare("DELETE FROM student_grades WHERE lrn = ? AND school_year = ?");
        $del->execute([$target_lrn, $target_sy]);
        $cnt = $del->rowCount();
        log_audit_action($pdo, $user_name, $user_role, "Student Grade Report Deleted by {$user_name} (" . strtoupper($user_role) . "): {$cnt} grade rows deleted for {$target_name} (LRN: {$target_lrn}, SY: {$target_sy})");
        $success_msg = "Deleted <strong>{$cnt}</strong> subject grade records for <strong>" . htmlspecialchars($target_name) . "</strong> (S.Y. " . htmlspecialchars($target_sy) . ").";
    } else {
        $error_msg = "Missing LRN or School Year for delete request.";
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
$view_mode = (($_GET['view'] ?? 'students') === 'subjects') ? 'subjects' : 'students';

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

// Fetch Filter Dropdown Distinct Values (from both student_grades & registered student profiles)
$distinct_sy = $pdo->query("SELECT DISTINCT school_year FROM student_grades ORDER BY school_year DESC")->fetchAll(PDO::FETCH_COLUMN);
$distinct_grades = $pdo->query("SELECT DISTINCT grade_level FROM student_grades ORDER BY grade_level ASC")->fetchAll(PDO::FETCH_COLUMN);

$grade_tabs = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
$sections_by_grade = array_fill_keys($grade_tabs, []);
$section_counts = [];
$section_to_grade = [];

$resolve_grade_tab = function($sec_name, $yr_lvl = '') {
    if (preg_match('/^\s*(7|8|9|10|11|12)\b/', (string)$sec_name, $m)) {
        return 'Grade ' . $m[1];
    }
    if (preg_match('/\b(7|8|9|10|11|12)\b/', (string)$yr_lvl, $m)) {
        return 'Grade ' . $m[1];
    }
    return 'Other';
};

try {
    $sec_u_stmt = $pdo->query("SELECT TRIM(section) as sec_name, MAX(TRIM(year_level)) as yr_lvl, COUNT(*) as cnt FROM users WHERE role = 'student' AND status IN ('Active', 'Graduated') AND section IS NOT NULL AND TRIM(section) != '' GROUP BY TRIM(section) ORDER BY sec_name ASC");
    foreach ($sec_u_stmt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
        $sec_label = $sr['sec_name'];
        $cnt = (int)$sr['cnt'];
        $g_tab = $resolve_grade_tab($sec_label, $sr['yr_lvl'] ?? '');
        $section_counts[$sec_label] = $cnt;
        $section_to_grade[$sec_label] = $g_tab;
        if (!isset($sections_by_grade[$g_tab])) $sections_by_grade[$g_tab] = [];
        $sections_by_grade[$g_tab][$sec_label] = $cnt;
    }
} catch (Exception $e) {}
try {
    $sec_g_stmt = $pdo->query("SELECT DISTINCT TRIM(section) as sec_name, MAX(TRIM(grade_level)) as yr_lvl FROM student_grades WHERE section IS NOT NULL AND TRIM(section) != '' GROUP BY TRIM(section) ORDER BY sec_name ASC");
    foreach ($sec_g_stmt->fetchAll(PDO::FETCH_ASSOC) as $gs) {
        $gsec = $gs['sec_name'];
        if (!isset($section_counts[$gsec])) {
            $g_tab = $resolve_grade_tab($gsec, $gs['yr_lvl'] ?? '');
            $section_counts[$gsec] = 0;
            $section_to_grade[$gsec] = $g_tab;
            if (!isset($sections_by_grade[$g_tab])) $sections_by_grade[$g_tab] = [];
            $sections_by_grade[$g_tab][$gsec] = 0;
        }
    }
} catch (Exception $e) {}
ksort($section_counts, SORT_NATURAL | SORT_FLAG_CASE);
foreach ($sections_by_grade as $gk => &$glist) {
    ksort($glist, SORT_NATURAL | SORT_FLAG_CASE);
}
unset($glist);
$distinct_sections = array_keys($section_counts);

// Resolve active Grade Level tab (either chosen explicitly or inferred from selected section)
$active_grade_tab = ($grade_filter !== 'ALL' && $grade_filter !== '') ? $grade_filter : 'ALL';
if ($active_grade_tab === 'ALL' && $section_filter !== 'ALL' && $section_filter !== '') {
    foreach ($section_to_grade as $s_key => $g_val) {
        if (strcasecmp($s_key, $section_filter) === 0) {
            $active_grade_tab = $g_val;
            break;
        }
    }
}

// Canonical TagSci curriculum ordering
$default_tagsci_subjects = tagsci_default_subjects();
$canonical_names = array_column($default_tagsci_subjects, 'name');

// Fetch Main Grade Records
$list_stmt = $pdo->prepare("SELECT g.* FROM student_grades g WHERE {$where_clause} ORDER BY g.school_year DESC, g.student_name ASC, g.subject_category ASC, g.id ASC LIMIT 500");
$list_stmt->execute($params);
$grades_list = $list_stmt->fetchAll();

// Sort rows in canonical TagSci order per student & build student summaries
usort($grades_list, function($a, $b) use ($canonical_names) {
    $cmp = strcmp($b['school_year'], $a['school_year']);
    if ($cmp !== 0) return $cmp;
    $cmp = strcasecmp($a['student_name'], $b['student_name']);
    if ($cmp !== 0) return $cmp;
    $catA = (stripos($a['subject_category'] ?? 'Core Subjects', 'Elective') !== false) ? 1 : 0;
    $catB = (stripos($b['subject_category'] ?? 'Core Subjects', 'Elective') !== false) ? 1 : 0;
    if ($catA !== $catB) return $catA <=> $catB;
    $idxA = array_search($a['subject_name'], $canonical_names);
    $idxB = array_search($b['subject_name'], $canonical_names);
    $idxA = ($idxA === false) ? 999 : $idxA;
    $idxB = ($idxB === false) ? 999 : $idxB;
    if ($idxA !== $idxB) return $idxA <=> $idxB;
    return strcasecmp($a['subject_name'], $b['subject_name']);
});

$student_summaries = [];
foreach ($grades_list as $row) {
    $key = $row['lrn'] . '||' . $row['school_year'];
    if (!isset($student_summaries[$key])) {
        $student_summaries[$key] = [
            'lrn' => $row['lrn'],
            'student_name' => $row['student_name'],
            'student_age' => $row['student_age'] ?? '',
            'student_sex' => $row['student_sex'] ?? '',
            'grade_level' => $row['grade_level'],
            'section' => $row['section'] ?? '',
            'school_year' => $row['school_year'],
            'semester' => $row['semester'] ?? 'Term 1-3 (SY)',
            'teacher_name' => (!empty($row['teacher_name']) && $row['teacher_name'] !== 'Faculty Staff') ? $row['teacher_name'] : 'ROLDAN DUMALAGAN',
            'core_count' => 0,
            'elective_count' => 0,
            't1_done' => 0,
            't2_done' => 0,
            't3_done' => 0,
            'complete_cnt' => 0,
            'total_subjects' => 0,
            'final_sum' => 0,
        ];
    }
    $s =& $student_summaries[$key];
    if (empty($s['student_age']) && !empty($row['student_age'])) $s['student_age'] = $row['student_age'];
    if (empty($s['student_sex']) && !empty($row['student_sex'])) $s['student_sex'] = $row['student_sex'];
    $s['total_subjects']++;
    if (stripos($row['subject_category'] ?? 'Core Subjects', 'Elective') !== false) $s['elective_count']++;
    else $s['core_count']++;
    if ($row['q1'] !== null) $s['t1_done']++;
    if ($row['q2'] !== null) $s['t2_done']++;
    if ($row['q3'] !== null) $s['t3_done']++;
    if ($row['q1'] !== null && $row['q2'] !== null && $row['q3'] !== null) {
        $s['complete_cnt']++;
        $s['final_sum'] += round(((float)$row['q1'] + (float)$row['q2'] + (float)$row['q3']) / 3);
    }
}
unset($s);

// Pre-fetch Registered Students for Auto-fill & Section Roster
$reg_students = $pdo->query("SELECT id_number, full_name, year_level, section FROM users WHERE role = 'student' AND status IN ('Active', 'Graduated') AND id_number IS NOT NULL AND TRIM(id_number) != '' ORDER BY section ASC, full_name ASC")->fetchAll();

// When a specific Section is selected in 'students' view, include students in that section who have no grades yet
$ungraded_section_students = [];
$roster_sy = ($sy_filter !== 'ALL' && $sy_filter !== '') ? $sy_filter : '2026-2027';
if ($view_mode === 'students' && $section_filter !== 'ALL' && $section_filter !== '') {
    $encoded_lrns = [];
    foreach ($student_summaries as $stu_sum) {
        $encoded_lrns[trim((string)$stu_sum['lrn'])] = true;
    }
    foreach ($reg_students as $rst) {
        if (strcasecmp(trim((string)($rst['section'] ?? '')), trim($section_filter)) === 0) {
            if ($search !== '' && stripos($rst['full_name'], $search) === false && stripos($rst['id_number'], $search) === false) {
                continue;
            }
            if (!isset($encoded_lrns[trim((string)$rst['id_number'])])) {
                $ungraded_section_students[] = $rst;
            }
        }
    }
}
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
      <div style="font-size: 0.78rem; color: #0284c7; margin-top: 4px;">Term 1&ndash;3 rating entries</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Overall Passing Rate</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #16a34a; margin-top: 6px;"><?= $kpi_rate ?>%</div>
      <div style="font-size: 0.78rem; color: #16a34a; margin-top: 4px;"><?= number_format($kpi_passed) ?> completed final ratings</div>
    </div>

    <div style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
      <div style="font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">Active Subjects</div>
      <div style="font-size: 1.85rem; font-weight: 800; color: #8b5cf6; margin-top: 6px;"><?= number_format($kpi_subjects) ?></div>
      <div style="font-size: 0.78rem; color: #8b5cf6; margin-top: 4px;">Core &amp; Elective TagSci subjects</div>
    </div>

  </div>

  <!-- Action Bar & Filter Controls -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 18px;">
    
    <!-- Action Buttons -->
    <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
      <?php if ($can_edit_grades): ?>
        <button type="button" class="btn-primary-cta" onclick="openUploadModal()" style="display: inline-flex; align-items: center; gap: 6px; background: #0284c7; padding: 10px 18px; font-size: 0.88rem;">
          <span>📂 Upload CSV / Excel</span>
        </button>

        <button type="button" class="btn-primary-cta" onclick="openNewStudentReportModal()" style="display: inline-flex; align-items: center; gap: 6px; background: #16a34a; padding: 10px 18px; font-size: 0.88rem;">
          <span>➕ Encode Student Grades (All Subjects)</span>
        </button>

        <a href="download_grade_template.php" class="btn-primary-cta" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; text-decoration: none; padding: 10px 16px; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px;">
          <span>📥 Download CSV Template</span>
        </a>
      <?php else: ?>
        <div style="background: #eff6ff; border: 1.5px solid #bfdbfe; color: #1e40af; padding: 9px 16px; border-radius: 10px; font-size: 0.84rem; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
          <span>🖨️</span>
          <span>View &amp; Print Mode Only &mdash; Only Teachers and the Registrar can upload or edit student grades</span>
        </div>
      <?php endif; ?>
    </div>

    <!-- Search & Filter Form -->
    <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
      <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
      <input type="hidden" name="grade" value="<?= htmlspecialchars($active_grade_tab) ?>">
      <input 
        type="text" 
        name="search" 
        class="form-control" 
        placeholder="Search LRN, name, subject..." 
        value="<?= htmlspecialchars($search) ?>"
        style="width: 210px;"
      />

      <select name="section" class="form-control" style="width: auto;" onchange="this.form.submit()">
        <option value="ALL"><?= $active_grade_tab !== 'ALL' ? "All {$active_grade_tab} Sections" : 'All Sections' ?></option>
        <?php
          $dropdown_sections = ($active_grade_tab !== 'ALL' && isset($sections_by_grade[$active_grade_tab]))
            ? $sections_by_grade[$active_grade_tab]
            : $section_counts;
          foreach ($dropdown_sections as $sec_name => $sec_cnt):
        ?>
          <option value="<?= htmlspecialchars($sec_name) ?>" <?= strcasecmp($section_filter, $sec_name) === 0 ? 'selected' : '' ?>>
            <?= htmlspecialchars($sec_name) ?><?= $sec_cnt > 0 ? " ({$sec_cnt})" : '' ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="sy" class="form-control" style="width: auto;" onchange="this.form.submit()">
        <option value="ALL">All School Years</option>
        <?php foreach ($distinct_sy as $sy_opt): ?>
          <option value="<?= htmlspecialchars($sy_opt) ?>" <?= $sy_filter === $sy_opt ? 'selected' : '' ?>><?= htmlspecialchars($sy_opt) ?></option>
        <?php endforeach; ?>
        <?php if (!in_array('2026-2027', $distinct_sy)): ?>
          <option value="2026-2027" <?= $sy_filter === '2026-2027' ? 'selected' : '' ?>>2026-2027</option>
        <?php endif; ?>
      </select>

      <button type="submit" class="btn-primary-cta" style="padding: 10px 16px; font-size: 0.85rem;">Filter</button>
      
      <?php if ($search !== '' || $sy_filter !== 'ALL' || $sem_filter !== 'ALL' || $active_grade_tab !== 'ALL' || $section_filter !== 'ALL'): ?>
        <a href="grades_management.php?view=<?= htmlspecialchars($view_mode) ?>" class="btn-primary-cta" style="background: #e2e8f0; color: #475569; padding: 10px 14px; font-size: 0.85rem; text-decoration: none;">Reset</a>
      <?php endif; ?>
    </form>

  </div>

  <!-- Clean 2-Step Selector: Row 1 Grade Level (7-12), Row 2 Sections for Selected Grade -->
  <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 16px; margin-bottom: 14px;">
    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
      <span style="font-size: 0.8rem; font-weight: 800; color: #334155; margin-right: 4px;">🎓 Select Grade Level:</span>
      <?php
        $qs_all_grades = http_build_query(['view' => $view_mode, 'sy' => $sy_filter, 'search' => $search, 'grade' => 'ALL', 'section' => 'ALL']);
      ?>
      <a href="grades_management.php?<?= htmlspecialchars($qs_all_grades) ?>" style="padding: 6px 14px; border-radius: 20px; font-size: 0.8rem; font-weight: 700; text-decoration: none; border: 1px solid <?= $active_grade_tab === 'ALL' ? '#0f172a' : '#cbd5e1' ?>; background: <?= $active_grade_tab === 'ALL' ? '#0f172a' : '#ffffff' ?>; color: <?= $active_grade_tab === 'ALL' ? '#ffffff' : '#475569' ?>;">
        All Grades
      </a>
      <?php foreach ($grade_tabs as $g_tab):
        $g_secs = $sections_by_grade[$g_tab] ?? [];
        if (empty($g_secs) && $active_grade_tab !== $g_tab) continue;
        $is_g_active = ($active_grade_tab === $g_tab);
        $qs_g = http_build_query(['view' => $view_mode, 'sy' => $sy_filter, 'search' => $search, 'grade' => $g_tab, 'section' => 'ALL']);
      ?>
        <a href="grades_management.php?<?= htmlspecialchars($qs_g) ?>" style="padding: 6px 14px; border-radius: 20px; font-size: 0.8rem; font-weight: 700; text-decoration: none; border: 1px solid <?= $is_g_active ? '#0f172a' : '#cbd5e1' ?>; background: <?= $is_g_active ? '#0f172a' : '#ffffff' ?>; color: <?= $is_g_active ? '#ffffff' : '#334155' ?>;">
          <?= htmlspecialchars($g_tab) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($active_grade_tab !== 'ALL' && !empty($sections_by_grade[$active_grade_tab])): ?>
      <div style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed #cbd5e1; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
        <span style="font-size: 0.78rem; font-weight: 800; color: #0284c7; margin-right: 4px;">📂 <?= htmlspecialchars($active_grade_tab) ?> Sections:</span>
        <?php
          $qs_g_all_sec = http_build_query(['view' => $view_mode, 'sy' => $sy_filter, 'search' => $search, 'grade' => $active_grade_tab, 'section' => 'ALL']);
          $is_g_all_sec = ($section_filter === 'ALL' || $section_filter === '');
        ?>
        <a href="grades_management.php?<?= htmlspecialchars($qs_g_all_sec) ?>" style="padding: 5px 12px; border-radius: 20px; font-size: 0.77rem; font-weight: 700; text-decoration: none; border: 1px solid <?= $is_g_all_sec ? '#0284c7' : '#cbd5e1' ?>; background: <?= $is_g_all_sec ? '#0284c7' : '#ffffff' ?>; color: <?= $is_g_all_sec ? '#ffffff' : '#475569' ?>;">
          All <?= htmlspecialchars($active_grade_tab) ?>
        </a>
        <?php foreach ($sections_by_grade[$active_grade_tab] as $sec_name => $sec_cnt):
          $is_sec_active = (strcasecmp($section_filter, $sec_name) === 0);
          $sec_qs = http_build_query(['view' => $view_mode, 'sy' => $sy_filter, 'search' => $search, 'grade' => $active_grade_tab, 'section' => $sec_name]);
        ?>
          <a href="grades_management.php?<?= htmlspecialchars($sec_qs) ?>" style="padding: 5px 12px; border-radius: 20px; font-size: 0.77rem; font-weight: 700; text-decoration: none; border: 1px solid <?= $is_sec_active ? '#0284c7' : '#cbd5e1' ?>; background: <?= $is_sec_active ? '#0284c7' : '#ffffff' ?>; color: <?= $is_sec_active ? '#ffffff' : '#334155' ?>;">
            <?= htmlspecialchars($sec_name) ?><?= $sec_cnt > 0 ? " ({$sec_cnt})" : '' ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php elseif ($active_grade_tab === 'ALL'): ?>
      <div style="margin-top: 6px; font-size: 0.76rem; color: #64748b;">
        💡 Tip: Click a Grade Level (<strong>Grade 7</strong> &ndash; <strong>Grade 12</strong>) above to pick your section and view all students ready for encoding.
      </div>
    <?php endif; ?>
  </div>

  <!-- Quick View Switcher (By Student Fast Edit vs Individual Subject Rows) -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; background: #f8fafc; padding: 10px 14px; border-radius: 10px; border: 1px solid #e2e8f0;">
    <div style="font-size: 0.83rem; color: #475569;">
      <?php if ($can_edit_grades): ?>
        💡 <strong>Quick Edit &amp; Print:</strong> Click <strong>✏️ Edit All Grades</strong> next to a student to edit all subjects and Term 1&ndash;3 grades on one screen, or click <strong>📜 View &amp; Print Report</strong> to print their official A4 <em>Learner's Performance Report</em>.
      <?php else: ?>
        🖨️ <strong>View &amp; Print Records:</strong> Click <strong>📜 View &amp; Print Report</strong> next to a student to view and print their official A4 <em>Learner's Performance Report</em>.
      <?php endif; ?>
    </div>
    <div style="display: inline-flex; gap: 6px; background: #e2e8f0; padding: 3px; border-radius: 8px;">
      <?php
        $qs_base = ['search' => $search, 'sy' => $sy_filter, 'sem' => $sem_filter, 'grade' => $grade_filter, 'section' => $section_filter];
        $url_students = 'grades_management.php?' . http_build_query(array_merge($qs_base, ['view' => 'students']));
        $url_subjects = 'grades_management.php?' . http_build_query(array_merge($qs_base, ['view' => 'subjects']));
      ?>
      <a href="<?= htmlspecialchars($url_students) ?>" style="padding: 6px 12px; border-radius: 6px; font-size: 0.8rem; font-weight: 700; text-decoration: none; <?= $view_mode === 'students' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.1);' : 'color: #475569;' ?>">
        👤 By Student (Fast Edit)
      </a>
      <a href="<?= htmlspecialchars($url_subjects) ?>" style="padding: 6px 12px; border-radius: 6px; font-size: 0.8rem; font-weight: 700; text-decoration: none; <?= $view_mode === 'subjects' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.1);' : 'color: #475569;' ?>">
        📋 All Subject Rows
      </a>
    </div>
  </div>

  <!-- Grades Table -->
  <div class="table-container">
    <?php if ($view_mode === 'students'): ?>
      <table class="custom-table">
        <thead>
          <tr>
            <th>Student LRN &amp; Name</th>
            <th>Grade, Section &amp; Profile</th>
            <th>School Year &amp; Adviser</th>
            <th>Subjects Loaded</th>
            <th style="text-align: center;">Term Progress</th>
            <th style="text-align: center;">General Avg</th>
            <th style="text-align: center; min-width: 220px;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($student_summaries) && empty($ungraded_section_students)): ?>
            <tr>
              <td colspan="7" style="text-align: center; color: #94a3b8; padding: 48px 20px;">
                <div style="font-size: 2.2rem; margin-bottom: 8px;">📊</div>
                <div style="font-weight: 700; color: #475569; font-size: 1rem;">
                  <?= ($active_grade_tab !== 'ALL' && ($section_filter === 'ALL' || $section_filter === '')) ? "Select a Section in {$active_grade_tab} Above" : 'No grade records found' ?>
                </div>
                <div style="font-size: 0.85rem; color: #94a3b8; margin-top: 4px;">
                  <?= ($active_grade_tab !== 'ALL' && ($section_filter === 'ALL' || $section_filter === ''))
                      ? "Click your section under <strong>📂 {$active_grade_tab} Sections</strong> above to view all students in that class and encode grades."
                      : ($can_edit_grades ? 'Click <strong>"Encode Student Grades (All Subjects)"</strong> or <strong>"Upload CSV / Excel"</strong> to add records.' : 'No grade records have been uploaded yet.') ?>
                </div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($ungraded_section_students as $ust): ?>
              <tr style="background: #fffbeb;">
                <td>
                  <div style="font-weight: 700; color: #0f172a; text-transform: uppercase;"><?= htmlspecialchars($ust['full_name']) ?></div>
                  <div style="font-size: 0.76rem; color: #64748b; font-family: monospace;">LRN: <?= htmlspecialchars($ust['id_number']) ?></div>
                </td>
                <td>
                  <div style="font-weight: 600; color: #334155;"><?= htmlspecialchars($ust['year_level'] ?: 'Grade 11') ?> &bull; <?= htmlspecialchars($ust['section'] ?: $section_filter) ?></div>
                  <div style="font-size: 0.75rem; color: #b45309; font-weight: 600;">Registered in section</div>
                </td>
                <td>
                  <div style="font-weight: 600; color: #334155;">S.Y. <?= htmlspecialchars($roster_sy) ?></div>
                  <div style="font-size: 0.76rem; color: #94a3b8;">Pending grade encoding</div>
                </td>
                <td>
                  <span style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700;">Not Encoded Yet</span>
                </td>
                <td style="text-align: center;">
                  <span style="color: #94a3b8; font-size: 0.76rem;">0/8 Subjects</span>
                </td>
                <td style="text-align: center;">
                  <span style="color: #94a3b8; font-size: 0.76rem;">&mdash;</span>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                  <?php if ($can_edit_grades): ?>
                    <button type="button"
                      class="btn-primary-cta"
                      style="padding: 6px 14px; font-size: 0.78rem; background: #16a34a; color: white; border: none;"
                      onclick='openEncodeStudentFor(<?= json_encode($ust['id_number']) ?>, <?= json_encode($ust['full_name']) ?>, <?= json_encode($ust['year_level'] ?: "Grade 11") ?>, <?= json_encode($ust['section'] ?: $section_filter) ?>)'>
                      ➕ Encode Grades
                    </button>
                  <?php else: ?>
                    <span style="color: #94a3b8; font-size: 0.76rem;">Awaiting teacher encoding</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php foreach ($student_summaries as $stu):
              $all_done = ($stu['total_subjects'] > 0 && $stu['complete_cnt'] === $stu['total_subjects']);
              $gwa = $all_done ? round($stu['final_sum'] / $stu['total_subjects']) : null;
            ?>
              <tr>
                <td>
                  <div style="font-weight: 700; color: #0f172a; text-transform: uppercase;"><?= htmlspecialchars($stu['student_name']) ?></div>
                  <div style="font-size: 0.76rem; color: #64748b; font-family: monospace;">LRN: <?= htmlspecialchars($stu['lrn']) ?></div>
                </td>
                <td>
                  <div style="font-weight: 600; color: #334155;"><?= htmlspecialchars($stu['grade_level']) ?> &bull; <?= htmlspecialchars($stu['section'] ?: 'No section') ?></div>
                  <div style="font-size: 0.76rem; color: #64748b;">
                    Age: <?= htmlspecialchars($stu['student_age'] ?: '—') ?> &bull; Sex: <?= htmlspecialchars($stu['student_sex'] ?: '—') ?>
                  </div>
                </td>
                <td>
                  <div style="font-weight: 600; color: #334155;">S.Y. <?= htmlspecialchars($stu['school_year']) ?></div>
                  <div style="font-size: 0.76rem; color: #64748b;">Adviser: <?= htmlspecialchars($stu['teacher_name']) ?></div>
                </td>
                <td>
                  <div style="font-weight: 700; color: #0f172a;"><?= $stu['total_subjects'] ?> Subjects</div>
                  <div style="display: flex; gap: 4px; margin-top: 3px; flex-wrap: wrap;">
                    <span style="font-size: 0.7rem; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 6px; border-radius: 4px;"><?= $stu['core_count'] ?> Core</span>
                    <span style="font-size: 0.7rem; font-weight: 700; background: #ede9fe; color: #6d28d9; padding: 1px 6px; border-radius: 4px;"><?= $stu['elective_count'] ?> Elective</span>
                  </div>
                </td>
                <td style="text-align: center;">
                  <div style="display: inline-flex; gap: 4px; font-size: 0.72rem; font-weight: 700;">
                    <span style="padding: 2px 6px; border-radius: 4px; background: <?= $stu['t1_done'] > 0 ? '#dcfce7' : '#f1f5f9' ?>; color: <?= $stu['t1_done'] > 0 ? '#166534' : '#64748b' ?>;">T1: <?= $stu['t1_done'] ?>/<?= $stu['total_subjects'] ?></span>
                    <span style="padding: 2px 6px; border-radius: 4px; background: <?= $stu['t2_done'] > 0 ? '#dcfce7' : '#f1f5f9' ?>; color: <?= $stu['t2_done'] > 0 ? '#166534' : '#64748b' ?>;">T2: <?= $stu['t2_done'] ?>/<?= $stu['total_subjects'] ?></span>
                    <span style="padding: 2px 6px; border-radius: 4px; background: <?= $stu['t3_done'] > 0 ? '#dcfce7' : '#f1f5f9' ?>; color: <?= $stu['t3_done'] > 0 ? '#166534' : '#64748b' ?>;">T3: <?= $stu['t3_done'] ?>/<?= $stu['total_subjects'] ?></span>
                  </div>
                </td>
                <td style="text-align: center; font-weight: 800;">
                  <?php if ($gwa !== null): ?>
                    <span style="color: <?= $gwa >= 75 ? '#15803d' : '#b91c1c' ?>; font-size: 1rem;"><?= $gwa ?></span>
                  <?php else: ?>
                    <span style="color: #94a3b8; font-size: 0.75rem; font-weight: 600;">In Progress</span>
                  <?php endif; ?>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                  <?php if ($can_edit_grades): ?>
                    <button type="button"
                      class="btn-primary-cta"
                      style="padding: 6px 12px; font-size: 0.78rem; background: #16a34a; color: white; border: none;"
                      onclick='openEditStudentReport(<?= json_encode($stu['lrn']) ?>, <?= json_encode($stu['school_year']) ?>)'
                      title="Edit All Subjects & Grades">
                      ✏️ Edit All Grades
                    </button>
                  <?php endif; ?>
                  <button type="button"
                    class="btn-primary-cta"
                    style="padding: 6px 12px; font-size: 0.78rem; background: #0284c7; color: #ffffff; border: none; box-shadow: none;"
                    onclick='viewStudentCard(<?= json_encode($stu['lrn']) ?>, <?= json_encode($stu['student_name']) ?>, <?= json_encode($stu['school_year']) ?>, <?= json_encode($stu['semester']) ?>)'
                    title="View &amp; Print Learner's Performance Report">
                    📜 View &amp; Print Report
                  </button>
                  <?php if ($can_edit_grades): ?>
                    <button type="button"
                      class="btn-primary-cta"
                      style="padding: 6px 9px; font-size: 0.78rem; background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; box-shadow: none;"
                      onclick='deleteStudentReport(<?= json_encode($stu['lrn']) ?>, <?= json_encode($stu['school_year']) ?>, <?= json_encode($stu['student_name']) ?>)'
                      title="Delete All Grades for this School Year">
                      🗑️
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    <?php else: ?>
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
            <th style="text-align: center; min-width: 145px;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($grades_list)): ?>
            <tr>
              <td colspan="10" style="text-align: center; color: #94a3b8; padding: 48px 20px;">
                <div style="font-size: 2.2rem; margin-bottom: 8px;">📊</div>
                <div style="font-weight: 700; color: #475569; font-size: 1rem;">No grade records found</div>
                <div style="font-size: 0.85rem; color: #94a3b8; margin-top: 4px;"><?= $can_edit_grades ? 'Click <strong>"Upload CSV / Excel"</strong> or <strong>"Encode Student Grades (All Subjects)"</strong> to add records.' : 'No grade records have been uploaded yet.' ?></div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($grades_list as $row):
              $has_3 = ($row['q1'] !== null && $row['q2'] !== null && $row['q3'] !== null);
              $fin_display = $has_3 ? round(((float)$row['q1'] + (float)$row['q2'] + (float)$row['q3']) / 3) : null;
              $rem_display = ($fin_display !== null) ? ($fin_display >= 75 ? 'Passed' : 'Failed') : '';
              $is_passed = ($rem_display === 'Passed');
              $rem_bg = ($rem_display === '') ? '#f8fafc' : ($is_passed ? '#ecfdf5' : '#fef2f2');
              $rem_color = ($rem_display === '') ? '#64748b' : ($is_passed ? '#047857' : '#b91c1c');
              $rem_border = ($rem_display === '') ? '#e2e8f0' : ($is_passed ? '#a7f3d0' : '#fecaca');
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
                <td style="text-align: center; font-weight: 800; font-size: 0.95rem; color: <?= ($fin_display !== null && $fin_display >= 75) ? '#15803d' : ($fin_display !== null ? '#b91c1c' : '#64748b') ?>;">
                  <?= ($fin_display !== null) ? number_format($fin_display, 0) : '&ndash;' ?>
                </td>
                <td style="text-align: center;">
                  <?php if ($rem_display !== ''): ?>
                    <span style="background: <?= $rem_bg ?>; color: <?= $rem_color ?>; border: 1px solid <?= $rem_border ?>; padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 800;">
                      <?= htmlspecialchars($rem_display) ?>
                    </span>
                  <?php else: ?>
                    <span style="color: #94a3b8; font-size: 0.75rem;">In Progress</span>
                  <?php endif; ?>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                  <button type="button"
                    class="btn-primary-cta"
                    style="padding: 6px 10px; font-size: 0.78rem; background: #0284c7; color: #ffffff; border: none; box-shadow: none;"
                    onclick='viewStudentCard(<?= json_encode($row['lrn']) ?>, <?= json_encode($row['student_name']) ?>, <?= json_encode($row['school_year']) ?>, <?= json_encode($row['semester']) ?>)'
                    title="View &amp; Print Learner's Performance Report">
                    📜 View &amp; Print
                  </button>
                  <?php if ($can_edit_grades): ?>
                    <button type="button"
                      class="btn-primary-cta"
                      style="padding: 6px 10px; font-size: 0.78rem; background: #dcfce7; color: #166534; border: 1px solid #86efac; box-shadow: none;"
                      onclick='openEditStudentReport(<?= json_encode($row['lrn']) ?>, <?= json_encode($row['school_year']) ?>)'
                      title="Edit All Subjects & Grades for this Student">
                      ✏️
                    </button>
                    <button type="button"
                      class="btn-primary-cta"
                      style="padding: 6px 10px; font-size: 0.78rem; background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3; box-shadow: none;"
                      onclick="deleteGrade(<?= $row['id'] ?>, '<?= htmlspecialchars(addslashes($row['student_name'])) ?>', '<?= htmlspecialchars(addslashes($row['subject_name'])) ?>')"
                      title="Delete Subject Row">
                      🗑️
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<?php if ($can_edit_grades): ?>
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
        💡 Need a fresh TagSci Term 1&ndash;3 CSV template?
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
          <small style="color: #64748b; font-size: 0.74rem;">Used if the CSV file has no School Year column</small>
        </div>
        <div>
          <label style="display: block; font-weight: 700; font-size: 0.85rem; margin-bottom: 6px; color: #334155;">Default Academic Period</label>
          <select name="fallback_semester" class="form-control">
            <option value="Term 1-3 (SY)" selected>Term 1&ndash;3 (Full School Year)</option>
            <option value="1st Semester">1st Semester</option>
            <option value="2nd Semester">2nd Semester</option>
          </select>
          <small style="color: #64748b; font-size: 0.74rem;">Used if the CSV file has no Semester/Term column</small>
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
<!-- Modal 2: All-Subjects Student Report Card Editor (Fast Spreadsheet Edit)   -->
<!-- ========================================================================= -->
<div id="studentReportModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.72); z-index: 9999; align-items: center; justify-content: center; padding: 16px;">
  <div style="background: white; border-radius: 16px; max-width: 960px; width: 100%; padding: 24px 26px; box-shadow: 0 24px 50px rgba(0,0,0,0.3); max-height: 92vh; overflow-y: auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; border-bottom: 1.5px solid #e2e8f0; padding-bottom: 12px;">
      <div>
        <h2 id="editorModalTitle" style="margin: 0; font-size: 1.25rem; color: #0f172a;">Encode / Edit Student Grades (All Subjects)</h2>
        <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Edit all subjects, Core/Elective categories, and Term 1&ndash;3 grades together on one screen.</div>
      </div>
      <button type="button" onclick="closeStudentReportModal()" style="background: none; border: none; font-size: 1.6rem; color: #64748b; cursor: pointer;">&times;</button>
    </div>

    <!-- Quick Student Lookup Auto-fill (with Section Filter) -->
    <div id="quickStudentPickerRow" style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 10px 14px; margin-bottom: 14px;">
      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 6px;">
        <label style="font-weight: 700; font-size: 0.8rem; color: #166534; margin: 0;">⚡ Quick Auto-Fill from Registered Students:</label>
        <select id="pickerSectionFilter" class="form-control" style="width: auto; padding: 4px 10px; font-size: 0.78rem; background: white;" onchange="filterStudentPickerBySection(this.value)">
          <option value="ALL">All Sections</option>
          <?php foreach ($section_counts as $sec_name => $sec_cnt): ?>
            <option value="<?= htmlspecialchars($sec_name) ?>" <?= strcasecmp($section_filter, $sec_name) === 0 ? 'selected' : '' ?>>
              Section: <?= htmlspecialchars($sec_name) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <select id="studentPicker" class="form-control" style="background: white;" onchange="autoFillStudent(this)">
        <option value="">-- Select a student to auto-fill --</option>
        <?php foreach ($reg_students as $st): ?>
          <option value="<?= htmlspecialchars($st['id_number']) ?>"
                  data-name="<?= htmlspecialchars($st['full_name']) ?>"
                  data-grade="<?= htmlspecialchars($st['year_level'] ?: 'Grade 11') ?>"
                  data-sec="<?= htmlspecialchars($st['section'] ?: '') ?>">
            <?= !empty($st['section']) ? '[' . htmlspecialchars($st['section']) . '] ' : '' ?><?= htmlspecialchars($st['full_name']) ?> (LRN: <?= htmlspecialchars($st['id_number']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <form method="POST" id="studentReportForm">
      <input type="hidden" name="action" value="save_student_report">
      <input type="hidden" name="deleted_ids" id="editor_deleted_ids" value="">

      <!-- Student Metadata Fields -->
      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 16px;">
        <div style="display: grid; grid-template-columns: 1.1fr 1.9fr 0.6fr 0.8fr; gap: 10px; margin-bottom: 10px;">
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">LRN (12 Digits) *</label>
            <input type="text" name="lrn" id="ed_lrn" required class="form-control" placeholder="40723170020" maxlength="12">
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Student Full Name *</label>
            <input type="text" name="student_name" id="ed_student_name" required class="form-control" placeholder="MANAHAN, REI JOYCE FARRAH E.">
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Age</label>
            <input type="text" name="student_age" id="ed_age" class="form-control" placeholder="16" maxlength="3">
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Sex</label>
            <select name="student_sex" id="ed_sex" class="form-control">
              <option value="">--</option>
              <option value="FEMALE">FEMALE</option>
              <option value="MALE">MALE</option>
            </select>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: 0.9fr 1fr 0.9fr 1fr 1.3fr; gap: 10px;">
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Grade Level *</label>
            <select name="grade_level" id="ed_grade" class="form-control">
              <option value="Grade 11">Grade 11</option>
              <option value="Grade 12">Grade 12</option>
              <option value="Grade 10">Grade 10</option>
              <option value="Grade 9">Grade 9</option>
              <option value="Grade 8">Grade 8</option>
              <option value="Grade 7">Grade 7</option>
            </select>
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Section</label>
            <input type="text" name="section" id="ed_section" class="form-control" placeholder="NOETHER">
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">School Year *</label>
            <input type="text" name="school_year" id="ed_sy" required value="2026-2027" class="form-control" placeholder="2026-2027">
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Period</label>
            <select name="semester" id="ed_sem" class="form-control">
              <option value="Term 1-3 (SY)" selected>Term 1-3 (SY)</option>
              <option value="1st Semester">1st Semester</option>
              <option value="2nd Semester">2nd Semester</option>
            </select>
          </div>
          <div>
            <label style="display: block; font-weight: 700; font-size: 0.78rem; margin-bottom: 4px; color: #334155;">Adviser Name</label>
            <input type="text" name="teacher_name" id="ed_adviser" class="form-control" placeholder="ROLDAN DUMALAGAN">
          </div>
        </div>
      </div>

      <!-- Subject List Quick Toolbar -->
      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
        <div style="font-weight: 800; font-size: 0.9rem; color: #0f172a;">
          📚 Learning Areas &amp; Term 1&ndash;3 Grades (<span id="editorRowCount">0</span> subjects)
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
          <button type="button" onclick="addEditorSubjectRow()" class="btn-primary-cta" style="background: #0284c7; padding: 6px 12px; font-size: 0.78rem;">
            + Add Subject
          </button>
          <button type="button" onclick="fillMissingTagSciSubjects()" class="btn-primary-cta" style="background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; padding: 6px 12px; font-size: 0.78rem; box-shadow: none;">
            ✨ Add Missing TagSci Subjects
          </button>
          <button type="button" onclick="resetToOfficialSubjects()" class="btn-primary-cta" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 6px 12px; font-size: 0.78rem; box-shadow: none;">
            🔄 Load Official 8 TagSci Subjects
          </button>
        </div>
      </div>

      <!-- Editable Subjects Spreadsheet Table -->
      <div style="overflow-x: auto; border: 1.5px solid #cbd5e1; border-radius: 10px; margin-bottom: 18px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.84rem;">
          <thead>
            <tr style="background: #f1f5f9; border-bottom: 1.5px solid #cbd5e1; color: #334155;">
              <th style="padding: 8px 10px; text-align: left; width: 155px;">Category</th>
              <th style="padding: 8px 10px; text-align: left;">Learning Area / Subject Title (Editable) *</th>
              <th style="padding: 8px 6px; text-align: center; width: 78px;">Term 1</th>
              <th style="padding: 8px 6px; text-align: center; width: 78px;">Term 2</th>
              <th style="padding: 8px 6px; text-align: center; width: 78px;">Term 3</th>
              <th style="padding: 8px 8px; text-align: center; width: 92px;">Final</th>
              <th style="padding: 8px 6px; text-align: center; width: 44px;">Del</th>
            </tr>
          </thead>
          <tbody id="editorSubjectsBody">
            <!-- Dynamically populated by JS -->
          </tbody>
        </table>
      </div>

      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div style="font-size: 0.76rem; color: #64748b;">
          ℹ️ <strong>Final Grade</strong> and <strong>Remarks</strong> are automatically calculated once Term 1, 2, and 3 are all filled.
        </div>
        <div style="display: flex; gap: 10px;">
          <button type="button" onclick="closeStudentReportModal()" class="btn-primary-cta" style="background: #e2e8f0; color: #475569;">Cancel</button>
          <button type="submit" class="btn-primary-cta" style="background: #16a34a; padding: 10px 24px; font-weight: 800;">💾 Save All Subjects &amp; Grades</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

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
        <?php if ($can_print_grades): ?>
          <button onclick="printSF9()" class="btn-primary-cta" style="background: #0284c7; padding: 6px 14px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 4px;">
            🖨️ Print Report
          </button>
        <?php else: ?>
          <span style="background: #fee2e2; color: #991b1b; padding: 4px 10px; border-radius: 12px; font-size: 0.74rem; font-weight: 800;">🔒 View-Only</span>
        <?php endif; ?>
        <button onclick="closeSF9Modal()" style="background: none; border: none; font-size: 1.6rem; color: #64748b; cursor: pointer;">&times;</button>
      </div>
    </div>

    <!-- TagSci Performance Report Card Area matching Original Form -->
    <div id="sf9PrintArea" style="font-family: Arial, Helvetica, sans-serif; color: #0f172a;">
      <!-- Official Dual-Logo Header -->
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

      <!-- Learner Meta Grid matching Original Form -->
      <div style="display: grid; grid-template-columns: 1.8fr 0.7fr 1fr; gap: 8px 16px; margin-bottom: 14px; font-size: 0.88rem;">
        <div><strong>Name:</strong> <span id="sf9StudentName" style="display: inline-block; min-width: 170px; border-bottom: 1px solid #0f172a; padding: 0 6px; text-transform: uppercase;">&nbsp;</span></div>
        <div><strong>Age:</strong> <span id="sf9Age" style="display: inline-block; min-width: 60px; border-bottom: 1px solid #0f172a; padding: 0 8px; text-align: center;">&nbsp;</span></div>
        <div><strong>Sex:</strong> <span id="sf9Sex" style="display: inline-block; min-width: 80px; border-bottom: 1px solid #0f172a; padding: 0 8px; text-transform: uppercase;">&nbsp;</span></div>
        <div><strong>LRN:</strong> <span id="sf9LRN" style="display: inline-block; min-width: 135px; border-bottom: 1px solid #0f172a; padding: 0 6px;">&nbsp;</span></div>
        <div><strong>Grade:</strong> <span id="sf9Grade" style="display: inline-block; min-width: 50px; border-bottom: 1px solid #0f172a; padding: 0 8px; text-align: center;">&nbsp;</span></div>
        <div><strong>Section:</strong> <span id="sf9Section" style="display: inline-block; min-width: 85px; border-bottom: 1px solid #0f172a; padding: 0 8px; text-transform: uppercase;">&nbsp;</span></div>
      </div>

      <div style="text-align: center; font-weight: 900; font-size: 0.92rem; margin: 14px 0 8px 0; text-transform: uppercase;">
        LEARNING PROGRESS AND ACHIEVEMENT
      </div>

      <!-- Subjects & Grades Table with TERM 1, 2, 3 (Pure White Paper Style) -->
      <div style="margin-bottom: 24px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.86rem; border: 1.5px solid #0f172a; background: #ffffff;">
          <thead>
            <tr>
              <th rowspan="2" style="padding: 8px 12px; text-align: center; border: 1px solid #0f172a; font-weight: 800; background: #ffffff;">Learning Areas</th>
              <th colspan="3" style="padding: 6px; text-align: center; border: 1px solid #0f172a; font-weight: 800; background: #ffffff;">TERM</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 85px; font-weight: 800; background: #ffffff;">Final<br>Grade</th>
              <th rowspan="2" style="padding: 8px 10px; text-align: center; border: 1px solid #0f172a; width: 105px; font-weight: 800; background: #ffffff;">Remarks</th>
            </tr>
            <tr>
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800; background: #ffffff;">1</th>
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800; background: #ffffff;">2</th>
              <th style="padding: 5px; text-align: center; border: 1px solid #0f172a; width: 52px; font-weight: 800; background: #ffffff;">3</th>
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
              <td id="sf9GWA" style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center; font-size: 0.95rem;"></td>
              <td id="sf9FinalRemarks" style="padding: 8px 10px; border: 1px solid #0f172a; text-align: center;"></td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- Official Signatures Footer staggered matching Original Form -->
      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 36px; margin-top: 22px; align-items: start;">
        <div>
          <div style="font-size: 0.86rem; margin-bottom: 20px;">Adviser:</div>
          <div id="sf9Adviser" style="font-weight: 800; font-size: 0.9rem; text-transform: uppercase;">ROLDAN DUMALAGAN</div>
        </div>
        <div style="text-align: center; padding-top: 28px;">
          <div style="font-size: 0.86rem; margin-bottom: 20px;">School Principal</div>
          <div style="font-weight: 800; font-size: 0.9rem; text-transform: uppercase;">DONALD S. BRUNO</div>
        </div>
      </div>
    </div>

  </div>
</div>

<?php if ($can_edit_grades): ?>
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
      <input type="hidden" name="action" id="deleteActionType" value="delete_grade">
      <input type="hidden" name="target_id" id="deleteTargetId" value="0">
      <input type="hidden" name="target_lrn" id="deleteTargetLrn" value="">
      <input type="hidden" name="target_sy" id="deleteTargetSy" value="">
      <input type="hidden" name="target_name" id="deleteTargetName" value="">
      <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
        <button type="button" onclick="closeDeleteModal()" class="btn-primary-cta" style="background: #e2e8f0; color: #475569;">Cancel</button>
        <button type="submit" class="btn-primary-cta" style="background: #dc2626; color: white;">Yes, Delete Record</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<style>
@page {
  size: A4 portrait;
  margin: 10mm 12mm;
}
</style>

<!-- JavaScript for All-Subjects Report Editor & Report Preview -->
<script>
const defaultTagSciSubjects = <?= json_encode($default_tagsci_subjects) ?>;
const allGrades = <?= json_encode($grades_list) ?>;
let deletedRowIds = [];

function escHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function updateRowCountAndPreview(tr) {
  const tbody = document.getElementById('editorSubjectsBody');
  document.getElementById('editorRowCount').innerText = tbody.querySelectorAll('tr').length;
  if (!tr) return;
  const q1 = parseFloat(tr.querySelector('.inp-q1').value);
  const q2 = parseFloat(tr.querySelector('.inp-q2').value);
  const q3 = parseFloat(tr.querySelector('.inp-q3').value);
  const finCell = tr.querySelector('.cell-final');
  if (!isNaN(q1) && !isNaN(q2) && !isNaN(q3)) {
    const avg = Math.round((q1 + q2 + q3) / 3);
    const col = avg >= 75 ? '#15803d' : '#b91c1c';
    finCell.innerHTML = `<span style="font-weight:800; color:${col};">${avg}</span> <span style="font-size:0.7rem; color:${col};">(${avg >= 75 ? 'Passed' : 'Failed'})</span>`;
  } else {
    finCell.innerHTML = '<span style="color:#94a3b8; font-size:0.74rem;">In Progress</span>';
  }
}

function addEditorSubjectRow(rowData = {}) {
  const tbody = document.getElementById('editorSubjectsBody');
  const rid = rowData.id || 0;
  const cat = (rowData.subject_category || rowData.category || 'Core Subjects').toLowerCase().indexOf('elective') !== -1
    ? 'Elective Subjects'
    : 'Core Subjects';
  const code = rowData.subject_code || rowData.code || '';
  const name = rowData.subject_name || rowData.name || '';
  const q1 = (rowData.q1 !== undefined && rowData.q1 !== null && rowData.q1 !== '') ? Math.round(rowData.q1) : '';
  const q2 = (rowData.q2 !== undefined && rowData.q2 !== null && rowData.q2 !== '') ? Math.round(rowData.q2) : '';
  const q3 = (rowData.q3 !== undefined && rowData.q3 !== null && rowData.q3 !== '') ? Math.round(rowData.q3) : '';

  const tr = document.createElement('tr');
  tr.style.borderBottom = '1px solid #e2e8f0';
  tr.innerHTML = `
    <td style="padding: 6px 8px;">
      <input type="hidden" name="row_id[]" class="inp-row-id" value="${escHtml(rid)}">
      <input type="hidden" name="subject_code[]" value="${escHtml(code)}">
      <select name="subject_category[]" class="form-control" style="padding: 6px 8px; font-size: 0.8rem;">
        <option value="Core Subjects" ${cat === 'Core Subjects' ? 'selected' : ''}>Core Subjects</option>
        <option value="Elective Subjects" ${cat === 'Elective Subjects' ? 'selected' : ''}>Elective Subjects</option>
      </select>
    </td>
    <td style="padding: 6px 8px;">
      <input type="text" name="subject_name[]" class="form-control inp-subject-name" value="${escHtml(name)}" placeholder="Enter Learning Area / Subject Title" required style="padding: 6px 10px; font-size: 0.84rem;">
    </td>
    <td style="padding: 6px 4px;">
      <input type="number" step="1" min="50" max="100" name="q1[]" class="form-control inp-q1" value="${escHtml(q1)}" placeholder="T1" style="padding: 6px; text-align: center; font-size: 0.84rem;" oninput="updateRowCountAndPreview(this.closest('tr'))">
    </td>
    <td style="padding: 6px 4px;">
      <input type="number" step="1" min="50" max="100" name="q2[]" class="form-control inp-q2" value="${escHtml(q2)}" placeholder="T2" style="padding: 6px; text-align: center; font-size: 0.84rem;" oninput="updateRowCountAndPreview(this.closest('tr'))">
    </td>
    <td style="padding: 6px 4px;">
      <input type="number" step="1" min="50" max="100" name="q3[]" class="form-control inp-q3" value="${escHtml(q3)}" placeholder="T3" style="padding: 6px; text-align: center; font-size: 0.84rem;" oninput="updateRowCountAndPreview(this.closest('tr'))">
    </td>
    <td class="cell-final" style="padding: 6px 8px; text-align: center;"></td>
    <td style="padding: 6px; text-align: center;">
      <button type="button" onclick="removeEditorRow(this)" title="Remove Subject Row" style="background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; border-radius: 6px; width: 28px; height: 28px; cursor: pointer; font-weight: 800;">&times;</button>
    </td>
  `;
  tbody.appendChild(tr);
  updateRowCountAndPreview(tr);
}

function removeEditorRow(btn) {
  const tr = btn.closest('tr');
  const rid = parseInt(tr.querySelector('.inp-row-id').value || '0', 10);
  if (rid > 0) {
    deletedRowIds.push(rid);
    document.getElementById('editor_deleted_ids').value = deletedRowIds.join(',');
  }
  tr.remove();
  document.getElementById('editorRowCount').innerText = document.getElementById('editorSubjectsBody').querySelectorAll('tr').length;
}

function fillMissingTagSciSubjects() {
  const existing = Array.from(document.querySelectorAll('#editorSubjectsBody .inp-subject-name')).map(el => el.value.trim().toLowerCase());
  let added = 0;
  defaultTagSciSubjects.forEach(sub => {
    if (!existing.includes(sub.name.toLowerCase())) {
      addEditorSubjectRow({
        id: 0,
        subject_category: sub.category,
        subject_code: sub.code,
        subject_name: sub.name
      });
      added++;
    }
  });
  if (added === 0) {
    alert('All 8 official TagSci subjects are already in the list.');
  }
}

function resetToOfficialSubjects() {
  const tbody = document.getElementById('editorSubjectsBody');
  const existingRows = tbody.querySelectorAll('tr');
  if (existingRows.length > 0 && !confirm('Replace the current subjects with the official 8 TagSci Core & Elective subjects? (Matching subject grades will be kept.)')) {
    return;
  }
  const byName = {};
  existingRows.forEach(tr => {
    const rid = parseInt(tr.querySelector('.inp-row-id').value || '0', 10);
    const sname = (tr.querySelector('.inp-subject-name').value || '').trim().toLowerCase();
    const q1 = tr.querySelector('.inp-q1').value;
    const q2 = tr.querySelector('.inp-q2').value;
    const q3 = tr.querySelector('.inp-q3').value;
    if (sname) byName[sname] = { rid, q1, q2, q3 };
  });

  const matchedIds = new Set();
  tbody.innerHTML = '';
  defaultTagSciSubjects.forEach(sub => {
    const prev = byName[sub.name.toLowerCase()];
    if (prev && prev.rid > 0) matchedIds.add(prev.rid);
    addEditorSubjectRow({
      id: prev ? prev.rid : 0,
      subject_category: sub.category,
      subject_code: sub.code,
      subject_name: sub.name,
      q1: prev ? prev.q1 : '',
      q2: prev ? prev.q2 : '',
      q3: prev ? prev.q3 : ''
    });
  });

  Object.values(byName).forEach(p => {
    if (p.rid > 0 && !matchedIds.has(p.rid)) deletedRowIds.push(p.rid);
  });
  document.getElementById('editor_deleted_ids').value = deletedRowIds.join(',');
}

function filterStudentPickerBySection(secVal) {
  const picker = document.getElementById('studentPicker');
  if (!picker) return;
  const target = (secVal || 'ALL').trim().toLowerCase();
  Array.from(picker.options).forEach((opt, idx) => {
    if (idx === 0) { opt.hidden = false; return; }
    const optSec = (opt.getAttribute('data-sec') || '').trim().toLowerCase();
    opt.hidden = (target !== 'all' && optSec !== target);
  });
  picker.value = '';
}

function openEncodeStudentFor(lrn, fullName, gradeLevel, section) {
  openNewStudentReportModal();
  document.getElementById('ed_lrn').value = lrn || '';
  document.getElementById('ed_student_name').value = fullName || '';
  document.getElementById('ed_grade').value = gradeLevel || 'Grade 11';
  document.getElementById('ed_section').value = section || '';
  const sySel = document.querySelector('select[name="sy"]');
  if (sySel && sySel.value && sySel.value !== 'ALL') {
    document.getElementById('ed_sy').value = sySel.value;
  }
}

function autoFillStudent(selectElem) {
  const opt = selectElem.options[selectElem.selectedIndex];
  if (!opt || !opt.value) return;
  const lrn = opt.value;
  const sy = document.getElementById('ed_sy').value || '2026-2027';
  const existing = allGrades.filter(g => g.lrn === lrn && g.school_year === sy);
  if (existing.length > 0) {
    openEditStudentReport(lrn, sy);
    return;
  }
  document.getElementById('ed_lrn').value = lrn;
  document.getElementById('ed_student_name').value = opt.getAttribute('data-name') || '';
  document.getElementById('ed_grade').value = opt.getAttribute('data-grade') || 'Grade 11';
  document.getElementById('ed_section').value = opt.getAttribute('data-sec') || 'NOETHER';
}

function openNewStudentReportModal() {
  deletedRowIds = [];
  document.getElementById('editor_deleted_ids').value = '';
  document.getElementById('editorModalTitle').innerText = 'Encode Student Grades (All TagSci Subjects Pre-Loaded)';
  document.getElementById('studentReportForm').reset();
  document.getElementById('ed_sy').value = '2026-2027';
  document.getElementById('ed_sem').value = 'Term 1-3 (SY)';
  document.getElementById('ed_adviser').value = 'ROLDAN DUMALAGAN';
  document.getElementById('ed_sex').value = '';
  document.getElementById('quickStudentPickerRow').style.display = 'block';
  const secFilterEl = document.getElementById('pickerSectionFilter');
  if (secFilterEl) {
    filterStudentPickerBySection(secFilterEl.value);
  }

  const tbody = document.getElementById('editorSubjectsBody');
  tbody.innerHTML = '';
  defaultTagSciSubjects.forEach(sub => {
    addEditorSubjectRow({
      id: 0,
      subject_category: sub.category,
      subject_code: sub.code,
      subject_name: sub.name
    });
  });

  document.getElementById('studentReportModal').style.display = 'flex';
}

function openEditStudentReport(lrn, sy) {
  deletedRowIds = [];
  document.getElementById('editor_deleted_ids').value = '';
  const studentRows = allGrades.filter(g => g.lrn === lrn && g.school_year === sy);
  const first = studentRows[0] || {};

  document.getElementById('editorModalTitle').innerText = 'Edit All Subjects & Grades — ' + (first.student_name || lrn);
  document.getElementById('quickStudentPickerRow').style.display = 'none';

  document.getElementById('ed_lrn').value = first.lrn || lrn;
  document.getElementById('ed_student_name').value = first.student_name || '';
  document.getElementById('ed_age').value = first.student_age || '';
  document.getElementById('ed_sex').value = (first.student_sex || '').toUpperCase();
  document.getElementById('ed_grade').value = first.grade_level || 'Grade 11';
  document.getElementById('ed_section').value = first.section || '';
  document.getElementById('ed_sy').value = first.school_year || sy;
  document.getElementById('ed_sem').value = first.semester || 'Term 1-3 (SY)';
  document.getElementById('ed_adviser').value = (first.teacher_name && first.teacher_name !== 'Faculty Staff') ? first.teacher_name : 'ROLDAN DUMALAGAN';

  const tbody = document.getElementById('editorSubjectsBody');
  tbody.innerHTML = '';
  if (studentRows.length === 0) {
    defaultTagSciSubjects.forEach(sub => addEditorSubjectRow({ id: 0, subject_category: sub.category, subject_code: sub.code, subject_name: sub.name }));
  } else {
    studentRows.forEach(row => addEditorSubjectRow(row));
  }

  document.getElementById('studentReportModal').style.display = 'flex';
}

function closeStudentReportModal() {
  document.getElementById('studentReportModal').style.display = 'none';
}

// Upload Modal
function openUploadModal() {
  document.getElementById('uploadModal').style.display = 'flex';
}
function closeUploadModal() {
  document.getElementById('uploadModal').style.display = 'none';
}

// Delete Modal (Single Subject Row OR Full Student SY Report)
function deleteGrade(id, studentName, subjectName) {
  document.getElementById('deleteActionType').value = 'delete_grade';
  document.getElementById('deleteTargetId').value = id;
  document.getElementById('deleteConfirmText').innerHTML = `Are you sure you want to permanently delete the grade record for <strong>${escHtml(studentName)}</strong> (${escHtml(subjectName)})?`;
  document.getElementById('deleteModal').style.display = 'flex';
}
function deleteStudentReport(lrn, sy, studentName) {
  document.getElementById('deleteActionType').value = 'delete_student_report';
  document.getElementById('deleteTargetLrn').value = lrn;
  document.getElementById('deleteTargetSy').value = sy;
  document.getElementById('deleteTargetName').value = studentName;
  document.getElementById('deleteConfirmText').innerHTML = `Are you sure you want to permanently delete <strong>ALL subject grades</strong> of <strong>${escHtml(studentName)}</strong> for School Year <strong>${escHtml(sy)}</strong>?`;
  document.getElementById('deleteModal').style.display = 'flex';
}
function closeDeleteModal() {
  document.getElementById('deleteModal').style.display = 'none';
}

// Learner's Performance Report Viewer (Exact TagSci Original Form)
function viewStudentCard(lrn, studentName, sy, sem) {
  const studentGrades = allGrades.filter(g => g.lrn === lrn && g.school_year === sy);
  const firstRec = studentGrades[0] || {};

  document.getElementById('sf9StudentName').innerText = studentName;
  document.getElementById('sf9LRN').innerText = lrn;
  document.getElementById('sf9SY').innerText = sy;
  document.getElementById('sf9Age').innerHTML = firstRec.student_age ? escHtml(firstRec.student_age) : '&nbsp;';
  document.getElementById('sf9Sex').innerHTML = firstRec.student_sex ? escHtml(firstRec.student_sex) : '&nbsp;';
  document.getElementById('sf9Grade').innerText = (firstRec.grade_level || '').replace(/grade\s*/i, '') || '11';
  document.getElementById('sf9Section').innerHTML = firstRec.section ? escHtml(firstRec.section) : '&nbsp;';
  const adv = (firstRec.teacher_name && firstRec.teacher_name !== 'Faculty Staff' && firstRec.teacher_name !== 'Faculty Adviser') ? firstRec.teacher_name : 'ROLDAN DUMALAGAN';
  document.getElementById('sf9Adviser').innerText = adv;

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

    const renderGroup = (title, rows, blankPadRows) => {
      const hdrTr = document.createElement('tr');
      hdrTr.innerHTML = `<td style="padding: 6px 12px; border: 1px solid #0f172a; font-weight: 800; text-align: center; background: #ffffff;">${title}:</td>
        <td style="border: 1px solid #0f172a; background: #ffffff;"></td>
        <td style="border: 1px solid #0f172a; background: #ffffff;"></td>
        <td style="border: 1px solid #0f172a; background: #ffffff;"></td>
        <td style="border: 1px solid #0f172a; background: #ffffff;"></td>
        <td style="border: 1px solid #0f172a; background: #ffffff;"></td>`;
      tbody.appendChild(hdrTr);

      rows.forEach(row => {
        const has3Terms = (row.q1 !== null && row.q2 !== null && row.q3 !== null);
        const t1 = row.q1 !== null ? Math.round(row.q1) : '';
        const t2 = row.q2 !== null ? Math.round(row.q2) : '';
        const t3 = row.q3 !== null ? Math.round(row.q3) : '';
        const fin = has3Terms ? Math.round((parseFloat(row.q1) + parseFloat(row.q2) + parseFloat(row.q3)) / 3) : '';
        const rem = (fin !== '') ? (fin >= 75 ? 'Passed' : 'Failed') : '';

        if (fin !== '') {
          totalPoints += fin;
          subjectCount++;
        }

        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td style="padding: 6px 12px; border: 1px solid #0f172a;">${escHtml(row.subject_name)}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t1}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t2}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${t3}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center; font-weight: 700;">${fin}</td>
          <td style="padding: 6px; border: 1px solid #0f172a; text-align: center;">${rem}</td>
        `;
        tbody.appendChild(tr);
      });

      for (let i = 0; i < blankPadRows; i++) {
        const bTr = document.createElement('tr');
        bTr.innerHTML = `<td style="padding: 12px; border: 1px solid #0f172a;">&nbsp;</td>
          <td style="border: 1px solid #0f172a;"></td>
          <td style="border: 1px solid #0f172a;"></td>
          <td style="border: 1px solid #0f172a;"></td>
          <td style="border: 1px solid #0f172a;"></td>
          <td style="border: 1px solid #0f172a;"></td>`;
        tbody.appendChild(bTr);
      }
    };

    renderGroup('Core Subjects', coreList, 0);
    renderGroup('Elective Subjects', elecList, 2);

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
  document.body.innerHTML = '<div style="width: 100%; max-width: 100%; box-sizing: border-box; padding: 4mm 6mm; font-family: Arial, sans-serif; background: #ffffff;">' + printContents + '</div>';
  window.print();
  document.body.innerHTML = originalContents;
  window.location.reload();
}

// Close modals when clicking outside
window.onclick = function(e) {
  if (e.target === document.getElementById('uploadModal')) closeUploadModal();
  if (e.target === document.getElementById('studentReportModal')) closeStudentReportModal();
  if (e.target === document.getElementById('sf9Modal')) closeSF9Modal();
  if (e.target === document.getElementById('deleteModal')) closeDeleteModal();
};
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
