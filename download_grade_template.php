<?php
// Generates and downloads Taguig Science High School Term 1-2-3 CSV grading template
session_start();
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['teacher', 'registrar', 'admin'])) {
    http_response_code(403);
    die("Access denied");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="tagsci_grades_term_template.csv"');

$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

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

// Sample Rows based on TagSci Senior High School Core & Elective Subjects
fputcsv($output, [
    '40723170020',
    'Manahan, Rei Joyce Farrah E.',
    '16',
    'FEMALE',
    'Grade 11',
    'NOETHER',
    '2026-2027',
    'Core Subjects',
    'EFFCOMM-11',
    'Effective Communication',
    '94',
    '',
    '',
    '',
    '',
    'ROLDAN DUMALAGAN'
]);

fputcsv($output, [
    '40723170020',
    'Manahan, Rei Joyce Farrah E.',
    '16',
    'FEMALE',
    'Grade 11',
    'NOETHER',
    '2026-2027',
    'Core Subjects',
    'MABKOM-11',
    'Mabisang Komunikasyon',
    '92',
    '',
    '',
    '',
    '',
    'ROLDAN DUMALAGAN'
]);

fputcsv($output, [
    '40723170020',
    'Manahan, Rei Joyce Farrah E.',
    '16',
    'FEMALE',
    'Grade 11',
    'NOETHER',
    '2026-2027',
    'Core Subjects',
    'GENMATH-11',
    'General Mathematics',
    '91',
    '',
    '',
    '',
    '',
    'ROLDAN DUMALAGAN'
]);

fputcsv($output, [
    '40723170020',
    'Manahan, Rei Joyce Farrah E.',
    '16',
    'FEMALE',
    'Grade 11',
    'NOETHER',
    '2026-2027',
    'Elective Subjects',
    'GENCHEM1-11',
    'General Chemistry 1',
    '90',
    '',
    '',
    '',
    '',
    'ROLDAN DUMALAGAN'
]);

fputcsv($output, [
    '40723170020',
    'Manahan, Rei Joyce Farrah E.',
    '16',
    'FEMALE',
    'Grade 11',
    'NOETHER',
    '2026-2027',
    'Elective Subjects',
    'GENBIO1-11',
    'General Biology 1',
    '88',
    '',
    '',
    '',
    '',
    'ROLDAN DUMALAGAN'
]);

fclose($output);
exit;
