<?php
// Generates and downloads Taguig Science High School Term 1-2-3 CSV grading template (All 8 Official Subjects)
require_once __DIR__ . '/config/db_conn.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    http_response_code(403);
    die("Access denied. Only Teachers can download the grade upload template.");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="tagsci_grades_term_template.csv"');

$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Column Headers matching TagSci Learner's Performance Report (Term 1, 2, 3)
fputcsv($output, [
    'LRN',
    'Student Name',
    'Age',
    'Sex',
    'Grade Level',
    'Section',
    'School Year',
    'Subject Category',
    'Subject Code',
    'Subject Name',
    'Term 1',
    'Term 2',
    'Term 3',
    'Final Grade',
    'Remarks',
    'Adviser Name'
]);

// All 8 Official TagSci Subjects (6 Core + 2 Elective)
foreach (tagsci_default_subjects() as $sub) {
    fputcsv($output, [
        '40723170020',
        'Manahan, Rei Joyce Farrah E.',
        '16',
        'FEMALE',
        'Grade 11',
        'NOETHER',
        '2026-2027',
        $sub['category'],
        $sub['code'],
        $sub['name'],
        (string)$sub['sample_q1'],
        '',
        '',
        '',
        '',
        'ROLDAN DUMALAGAN'
    ]);
}

fclose($output);
exit;
