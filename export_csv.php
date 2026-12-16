<?php
require_once __DIR__ . '/config/db_conn.php';
require_once __DIR__ . '/includes/report_summary_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$user_role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || !in_array($user_role, ['admin', 'registrar'])) {
    die("Access denied.");
}

$scope = $_GET['scope'] ?? '';
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$doc_filter = trim($_GET['doc'] ?? 'ALL');

// Registrar is strictly limited to student requests
if ($user_role === 'registrar') {
    $role_filter = 'student';
    $scope_title = 'Student';
} elseif ($scope === 'faculty' || $scope === 'teacher') {
    $role_filter = 'teacher';
    $scope_title = 'Faculty';
} elseif ($scope === 'student') {
    $role_filter = 'student';
    $scope_title = 'Student';
} else {
    // Admin default / reports: all requests
    $role_filter = null;
    $scope_title = 'All';
}

$query = "SELECT r.tracking_number, u.full_name, u.role, u.section, u.year_level, rt.code as doc_code, rt.name as request_type, r.copies, r.status, r.purpose, r.structured_data, r.created_at, r.stage4_time
          FROM requests r
          JOIN users u ON r.user_id = u.id
          JOIN request_types rt ON r.request_type_id = rt.id
          WHERE 1=1";
$params = [];

if ($role_filter !== null) {
    $query .= " AND u.role = ?";
    $params[] = $role_filter;
}

if ($search !== '') {
    $query .= " AND (r.tracking_number LIKE ? OR u.full_name LIKE ? OR rt.name LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($status_filter !== '' && $status_filter !== 'ALL') {
    $query .= " AND r.status = ?";
    $params[] = $status_filter;
}

if ($doc_filter !== '' && $doc_filter !== 'ALL') {
    $query .= " AND (rt.code = ? OR rt.id = ?)";
    $params[] = $doc_filter;
    $params[] = $doc_filter;
}

$query .= " ORDER BY r.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$analytics = build_request_analytics_summary($rows);
$st_sum = $analytics['status'];

$filename = "i-AdminConnect_{$scope_title}_Summary_Report_" . date('Y-m-d') . ".csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');
// Add UTF-8 BOM so Excel on Windows displays characters properly
fputs($output, "\xEF\xBB\xBF");

// SECTION 0: REPORT HEADER
fputcsv($output, ['i-ADMINCONNECT EXECUTIVE SUMMARY & DETAILED REPORT']);
fputcsv($output, ['Generated On', date('F j, Y g:i A')]);
fputcsv($output, ['Report Scope', $scope_title . ' Requests']);
fputcsv($output, []);

// SECTION 1: OVERALL STATUS SUMMARY
fputcsv($output, ['SECTION 1: OVERALL REQUEST SUMMARY']);
fputcsv($output, ['Metric', 'Count']);
fputcsv($output, ['Total Requests', $st_sum['total_requests']]);
fputcsv($output, ['Total Document Copies Requested', $st_sum['total_copies']]);
fputcsv($output, ['Completed / Released', $st_sum['completed']]);
fputcsv($output, ['Ready for Release', $st_sum['ready_for_release']]);
fputcsv($output, ['In Progress (Pending / Under Review / Processing)', $st_sum['in_progress']]);
fputcsv($output, ['Returned for Revision', $st_sum['returned_for_revision']]);
fputcsv($output, ['Rejected', $st_sum['rejected']]);
fputcsv($output, []);

// SECTION 2: SUMMARY BY DOCUMENT TYPE & ROLE
fputcsv($output, ['SECTION 2: REQUEST SUMMARY BY DOCUMENT TYPE']);
fputcsv($output, ['Document Type', 'Requester Role', 'Number of Requests', 'Total Copies']);
foreach ($analytics['by_document'] as $drow) {
    fputcsv($output, [$drow['document_type'], $drow['role'], $drow['requests'], $drow['copies']]);
}
fputcsv($output, []);

// SECTION 3: SUMMARY BY TARGET SCHOOL / UNIVERSITY / PURPOSE (Principal Request!)
fputcsv($output, ['SECTION 3: REQUEST BREAKDOWN BY TARGET SCHOOL / UNIVERSITY / PURPOSE']);
fputcsv($output, [
    'Target School / University / Purpose',
    'Total Requests',
    'Good Moral Certificate',
    'Form 137 / SF10',
    'Certificate of Grades',
    'Certificate of Enrollment',
    'Faculty / Other Docs'
]);
foreach ($analytics['by_school'] as $srow) {
    fputcsv($output, [
        $srow['school_or_purpose'],
        $srow['total'],
        $srow['gmc'],
        $srow['f137'],
        $srow['cog'],
        $srow['coe_st'],
        $srow['faculty_other']
    ]);
}
fputcsv($output, []);

// SECTION 4: STUDENT REQUESTS BY SECTION / GRADE LEVEL
if (!empty($analytics['by_section'])) {
    fputcsv($output, ['SECTION 4: STUDENT REQUESTS BY GRADE & SECTION']);
    fputcsv($output, ['Grade / Section / Strand', 'Total Requests']);
    foreach ($analytics['by_section'] as $secrow) {
        fputcsv($output, [$secrow['section'], $secrow['total']]);
    }
    fputcsv($output, []);
}

// SECTION 5: DETAILED TRANSACTION LOG
fputcsv($output, ['SECTION 5: DETAILED REQUEST TRANSACTION LOG']);
fputcsv($output, ['Tracking ID', 'Requester Name', 'Role', 'Grade / Section', 'Document Type', 'Target School / Purpose', 'Copies', 'Status', 'Date Submitted', 'Completion Date']);

foreach ($analytics['rows'] as $row) {
    fputcsv($output, [
        $row['tracking_number'],
        $row['full_name'],
        strtoupper($row['role']),
        $row['resolved_section'],
        $row['request_type'],
        $row['resolved_target'],
        (int)($row['copies'] ?? 1),
        $row['status'],
        date('F j, Y g:i A', strtotime($row['created_at'])),
        $row['stage4_time'] ?: ($row['status'] === 'Released' ? 'Released' : 'Pending Completion')
    ]);
}

fclose($output);
exit();
