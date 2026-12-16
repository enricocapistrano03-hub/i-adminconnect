<?php
/**
 * Shared analytics summary builder for Admin/Principal Reports & CSV Exports.
 * Aggregates document totals, target school/university counts (e.g. Good Moral per school),
 * section counts, and status breakdowns from request rows.
 */
function build_request_analytics_summary(array $rows): array {
    $status_counts = [
        'total_requests' => count($rows),
        'total_copies' => 0,
        'completed' => 0,
        'ready_for_release' => 0,
        'in_progress' => 0,
        'returned_for_revision' => 0,
        'rejected' => 0,
    ];

    $by_document = [];
    $by_school = [];
    $by_section = [];
    $enriched_rows = [];

    foreach ($rows as $row) {
        $copies = max(1, (int)($row['copies'] ?? 1));
        $status_counts['total_copies'] += $copies;

        $st = $row['status'] ?? '';
        if ($st === 'Completed' || $st === 'Released') {
            $status_counts['completed']++;
        } elseif ($st === 'Ready for Release') {
            $status_counts['ready_for_release']++;
        } elseif ($st === 'Returned for Revision') {
            $status_counts['returned_for_revision']++;
        } elseif ($st === 'Rejected') {
            $status_counts['rejected']++;
        } else {
            $status_counts['in_progress']++;
        }

        $doc_name = trim((string)($row['request_type'] ?? 'Document'));
        $doc_code = strtoupper(trim((string)($row['doc_code'] ?? '')));
        $role = strtoupper(trim((string)($row['role'] ?? 'STUDENT')));

        $doc_key = $doc_name . '||' . $role;
        if (!isset($by_document[$doc_key])) {
            $by_document[$doc_key] = [
                'document_type' => $doc_name,
                'role' => $role,
                'requests' => 0,
                'copies' => 0,
            ];
        }
        $by_document[$doc_key]['requests']++;
        $by_document[$doc_key]['copies'] += $copies;

        $sd = [];
        if (!empty($row['structured_data'])) {
            $decoded = json_decode((string)$row['structured_data'], true);
            if (is_array($decoded)) {
                $sd = $decoded;
            }
        }

        // Resolve Target School / University / Purpose
        $target = '';
        if (!empty($sd['transferee_school'])) {
            $target = trim((string)$sd['transferee_school']);
        } elseif (!empty($sd['purpose_school'])) {
            $target = trim((string)$sd['purpose_school']);
        } elseif (!empty($row['purpose'])) {
            $target = trim((string)$row['purpose']);
        }
        if ($target === '') {
            $target = 'Unspecified / General Purpose';
        }

        // Normalize target grouping key case-insensitively while keeping clean label
        $school_key = strtolower(preg_replace('/\s+/', ' ', $target));
        if (!isset($by_school[$school_key])) {
            $by_school[$school_key] = [
                'school_or_purpose' => $target,
                'total' => 0,
                'gmc' => 0,
                'f137' => 0,
                'cog' => 0,
                'coe_st' => 0,
                'faculty_other' => 0,
            ];
        }
        $by_school[$school_key]['total']++;

        if ($doc_code === 'GMC' || stripos($doc_name, 'Good Moral') !== false) {
            $by_school[$school_key]['gmc']++;
        } elseif ($doc_code === 'F137' || stripos($doc_name, 'Form 137') !== false || stripos($doc_name, 'SF10') !== false) {
            $by_school[$school_key]['f137']++;
        } elseif ($doc_code === 'COG' || stripos($doc_name, 'Certificate of Grades') !== false) {
            $by_school[$school_key]['cog']++;
        } elseif ($doc_code === 'COE_ST' || stripos($doc_name, 'Enrollment') !== false) {
            $by_school[$school_key]['coe_st']++;
        } else {
            $by_school[$school_key]['faculty_other']++;
        }

        // Resolve Section / Grade Level
        $sec = '';
        if (!empty($sd['section_strand'])) {
            $sec = trim((string)$sd['section_strand']);
        } elseif (!empty($sd['recent_section'])) {
            $sec = trim((string)$sd['recent_section']);
        } else {
            $yl = trim((string)($row['year_level'] ?? ''));
            $us = trim((string)($row['section'] ?? ''));
            $sec = trim($yl . ($yl && $us ? ' - ' : '') . $us);
        }
        if ($role === 'STUDENT' && $sec !== '') {
            $sec_key = strtolower($sec);
            if (!isset($by_section[$sec_key])) {
                $by_section[$sec_key] = ['section' => $sec, 'total' => 0];
            }
            $by_section[$sec_key]['total']++;
        }

        $row['resolved_target'] = $target;
        $row['resolved_section'] = $sec !== '' ? $sec : ($role === 'TEACHER' ? 'Faculty' : 'N/A');
        $enriched_rows[] = $row;
    }

    usort($by_document, function($a, $b) {
        return $b['requests'] <=> $a['requests'] ?: strcmp($a['document_type'], $b['document_type']);
    });
    usort($by_school, function($a, $b) {
        return $b['total'] <=> $a['total'] ?: strcmp($a['school_or_purpose'], $b['school_or_purpose']);
    });
    usort($by_section, function($a, $b) {
        return $b['total'] <=> $a['total'] ?: strcmp($a['section'], $b['section']);
    });

    return [
        'status' => $status_counts,
        'by_document' => $by_document,
        'by_school' => $by_school,
        'by_section' => $by_section,
        'rows' => $enriched_rows,
    ];
}
