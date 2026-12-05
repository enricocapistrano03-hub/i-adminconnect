<?php
// ==============================================================================
// i-AdminConnect Unified RESTful Integration API Gateway (v1)
// Supports X-API-KEY Header / Bearer Authentication for Cross-System Integration
// Endpoints: health, request_status, guidance_clearance, student_grades
// ==============================================================================

require_once __DIR__ . '/config/db_conn.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

const TAGSCI_API_KEY = 'TAGSCI_API_2026_INTEGRATION';

function api_json_response(int $status_code, array $payload): void {
    http_response_code($status_code);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit();
}

$endpoint = strtolower(trim($_GET['endpoint'] ?? 'health'));

// Health endpoint returns basic public service heartbeat
if ($endpoint === 'health') {
    api_json_response(200, [
        'status' => 'ok',
        'service' => 'i-AdminConnect REST API Gateway',
        'version' => '1.0',
        'institution' => 'Taguig Science High School',
        'timestamp' => date('c'),
        'endpoints' => [
            'GET api.php?endpoint=health',
            'GET api.php?endpoint=request_status&ref={TRACKING_NUMBER}',
            'GET api.php?endpoint=guidance_clearance&lrn={12_DIGIT_LRN}',
            'GET api.php?endpoint=student_grades&lrn={12_DIGIT_LRN}&sy={SCHOOL_YEAR}',
        ]
    ]);
}

// Extract API Key from X-API-KEY header, Authorization: Bearer, or ?api_key=
$provided_key = trim($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($provided_key === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
    if (stripos($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ') === 0) {
        $provided_key = trim(substr($_SERVER['HTTP_AUTHORIZATION'], 7));
    }
}
if ($provided_key === '') {
    $provided_key = trim($_GET['api_key'] ?? '');
}

if ($provided_key === '' || !hash_equals(TAGSCI_API_KEY, $provided_key)) {
    api_json_response(401, [
        'success' => false,
        'error' => 'Unauthorized',
        'message' => 'Missing or invalid X-API-KEY credential for external system integration.'
    ]);
}

// ------------------------------------------------------------------------------
// Endpoint 1: Document & Claim Stub Verification Status
// ------------------------------------------------------------------------------
if ($endpoint === 'request_status') {
    $ref = trim($_GET['ref'] ?? ($_GET['tracking_number'] ?? ''));
    if ($ref === '') {
        api_json_response(400, ['success' => false, 'error' => 'Missing required parameter: ref']);
    }

    $stmt = $pdo->prepare("SELECT r.tracking_number, r.status, r.current_stage, r.copies, r.pickup_date, r.processed_by, r.created_at, r.updated_at,
            u.full_name, u.role AS requester_role, rt.code AS doc_code, rt.name AS document_type
        FROM requests r
        JOIN users u ON r.user_id = u.id
        JOIN request_types rt ON r.request_type_id = rt.id
        WHERE r.tracking_number = ? LIMIT 1");
    $stmt->execute([$ref]);
    $row = $stmt->fetch();

    if (!$row) {
        api_json_response(404, ['success' => false, 'error' => 'Record not found', 'tracking_number' => $ref]);
    }

    log_audit_action($pdo, 'API Gateway', 'API_CLIENT', "Queried request_status endpoint for {$ref}");

    api_json_response(200, [
        'success' => true,
        'endpoint' => 'request_status',
        'data' => [
            'tracking_number' => $row['tracking_number'],
            'document_code' => $row['doc_code'],
            'document_type' => $row['document_type'],
            'requester_name' => $row['full_name'],
            'requester_role' => $row['requester_role'],
            'status' => $row['status'],
            'current_stage' => (int)$row['current_stage'],
            'copies' => (int)$row['copies'],
            'pickup_date' => $row['pickup_date'],
            'processed_by' => $row['processed_by'],
            'verified_authentic' => in_array($row['status'], ['Ready for Release', 'Released', 'Completed'], true),
            'updated_at' => $row['updated_at'] ?: $row['created_at']
        ]
    ]);
}

// ------------------------------------------------------------------------------
// Endpoint 2: Guidance Office Disciplinary Clearance Status Integration
// ------------------------------------------------------------------------------
if ($endpoint === 'guidance_clearance') {
    $lrn = trim($_GET['lrn'] ?? '');
    if ($lrn === '') {
        api_json_response(400, ['success' => false, 'error' => 'Missing required parameter: lrn']);
    }

    $stmt = $pdo->prepare("SELECT id, lrn, student_name, grade_section, case_title, status, date_reported, cleared_date, cleared_by
        FROM disciplinary_records
        WHERE lrn = ?
        ORDER BY id DESC");
    $stmt->execute([$lrn]);
    $records = $stmt->fetchAll();

    $active_holds = array_values(array_filter($records, function($r) {
        return ($r['status'] ?? '') === 'Active Hold';
    }));

    log_audit_action($pdo, 'API Gateway', 'API_CLIENT', "Queried guidance_clearance endpoint for LRN {$lrn}");

    api_json_response(200, [
        'success' => true,
        'endpoint' => 'guidance_clearance',
        'lrn' => $lrn,
        'cleared_for_good_moral' => count($active_holds) === 0,
        'active_hold_count' => count($active_holds),
        'total_records' => count($records),
        'records' => $records
    ]);
}

// ------------------------------------------------------------------------------
// Endpoint 3: Student Academic Grades (Term 1-3 SIS Integration)
// ------------------------------------------------------------------------------
if ($endpoint === 'student_grades') {
    $lrn = trim($_GET['lrn'] ?? '');
    $sy = trim($_GET['sy'] ?? '');
    if ($lrn === '') {
        api_json_response(400, ['success' => false, 'error' => 'Missing required parameter: lrn']);
    }

    $sql = "SELECT lrn, student_name, grade_level, section, school_year, subject_category, subject_code, subject_name, q1 AS term1, q2 AS term2, q3 AS term3, final_grade, remarks, teacher_name AS adviser
        FROM student_grades
        WHERE lrn = ?";
    $params = [$lrn];
    if ($sy !== '') {
        $sql .= " AND school_year = ?";
        $params[] = $sy;
    }
    $sql .= " ORDER BY school_year DESC, subject_category ASC, id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    log_audit_action($pdo, 'API Gateway', 'API_CLIENT', "Queried student_grades endpoint for LRN {$lrn}");

    api_json_response(200, [
        'success' => true,
        'endpoint' => 'student_grades',
        'lrn' => $lrn,
        'school_year_filter' => $sy !== '' ? $sy : 'ALL',
        'subject_count' => count($rows),
        'subjects' => $rows
    ]);
}

api_json_response(404, [
    'success' => false,
    'error' => 'Unknown endpoint',
    'supported_endpoints' => ['health', 'request_status', 'guidance_clearance', 'student_grades']
]);
