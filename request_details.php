<?php
$page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; Request &gt; Request Details</div><h1>Request Details</h1><p>Review and process the selected administrative request.</p>';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/mailer.php';

if ($user_role !== 'admin' && $user_role !== 'registrar') {
    die("<div class='content-card'><h2>Access Denied</h2><p>Registrar or Administrator privileges required.</p></div>");
}

$req_id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT r.*, u.full_name, u.id_number, u.email as requester_email, u.role as requester_role, rt.name as request_type_name, rt.code as request_type_code 
    FROM requests r
    JOIN users u ON r.user_id = u.id
    JOIN request_types rt ON r.request_type_id = rt.id
    WHERE r.id = ?");
$stmt->execute([$req_id]);
$req = $stmt->fetch();

$back_url = ($user_role === 'registrar') ? 'assigned_requests.php' : 'manage_requests.php';

if (!$req) {
    die("<div class='content-card'><h2>Request not found.</h2><p><a href='{$back_url}'>&laquo; Return to Requests</a></p></div>");
}

$alert_msg = '';
$error_alert = '';

// Check Guidance Clearance Hold for Good Moral Certificate (GMC)
$req_id_number = $req['id_number'] ?? '';
$is_teacher_requester = (strtolower($req['requester_role'] ?? '') === 'teacher');
$claiming_office = $is_teacher_requester ? 'Admin Office' : 'Office of the Registrar';
$is_good_moral = ($req['request_type_code'] === 'GMC' || stripos($req['request_type_name'], 'Good Moral') !== false);
$is_f137 = (($req['request_type_code'] ?? '') === 'F137' || stripos($req['request_type_name'] ?? '', 'Form 137') !== false || stripos($req['request_type_name'] ?? '', 'SF10') !== false);
$req_guidance_hold = null;
if ($is_good_moral) {
    $chk_hold = $pdo->prepare("SELECT * FROM disciplinary_records WHERE status = 'Active Hold' AND (lrn = ? OR student_name = ? OR student_name LIKE ?) LIMIT 1");
    $chk_hold->execute([$req_id_number, $req['full_name'], "%{$req['full_name']}%"]);
    $req_guidance_hold = $chk_hold->fetch();
}

// Process Status Actions (Registrar & Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $remarks = trim($_POST['remarks'] ?? '');
    $now_str = date('F j, Y g:i A');
    $actor_role = strtoupper($user_role);

    if ($action === 'review') {
        $update_sql = "UPDATE requests SET status = 'Under Review', current_stage = 2, stage2_time = ?, remarks = 'Requirements verified. Under administrative review.' WHERE id = ?";
        $pdo->prepare($update_sql)->execute([$now_str, $req_id]);

        $notif_msg = "Your request for {$req['request_type_name']} is now Under Review by the {$claiming_office}.";
        $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, ?)");
        $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Under Review", $notif_msg, $claiming_office]);

        // Send Real-Time Email Notification
        $mail_info = '';
        if (!empty($req['requester_email'])) {
            $m_res = send_request_status_email(
                $req['requester_email'],
                $req['full_name'],
                $req['tracking_number'],
                $req['request_type_name'],
                'Under Review',
                'Requirements verified. Your request is now under administrative review.',
                $claiming_office
            );
            if ($m_res['success']) {
                $mail_info = " &bull; Real-time email sent to <strong>{$req['requester_email']}</strong>";
            }
        }

        log_audit_action($pdo, $user_name, $actor_role, "Moved Request {$req['tracking_number']} ({$req['request_type_name']}) to Under Review");
        $alert_msg = "Request status updated to <strong>Under Review</strong>.{$mail_info}";
        $req['status'] = 'Under Review';
        $req['current_stage'] = 2;

    } elseif ($action === 'process') {
        $update_sql = "UPDATE requests SET status = 'Processing', current_stage = 2, stage2_time = ?, remarks = 'Document is currently being prepared and encoded.' WHERE id = ?";
        $pdo->prepare($update_sql)->execute([$now_str, $req_id]);

        $notif_msg = "Your request for {$req['request_type_name']} is currently being processed and prepared.";
        $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message) VALUES (?, ?, ?, ?)");
        $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Processing", $notif_msg]);

        // Send Real-Time Email Notification
        $mail_info = '';
        if (!empty($req['requester_email'])) {
            $m_res = send_request_status_email(
                $req['requester_email'],
                $req['full_name'],
                $req['tracking_number'],
                $req['request_type_name'],
                'Processing',
                'Document is currently being prepared and encoded.',
                $claiming_office
            );
            if ($m_res['success']) {
                $mail_info = " &bull; Real-time email sent to <strong>{$req['requester_email']}</strong>";
            }
        }

        log_audit_action($pdo, $user_name, $actor_role, "Moved Request {$req['tracking_number']} ({$req['request_type_name']}) to Processing");
        $alert_msg = "Request status updated to <strong>Processing</strong>.{$mail_info}";
        $req['status'] = 'Processing';
        $req['current_stage'] = 2;

    } elseif ($action === 'set_pickup_date') {
        $pickup_date_input = trim($_POST['pickup_date'] ?? '');
        if (empty($pickup_date_input) || !strtotime($pickup_date_input)) {
            $error_alert = "Please select a valid date from the calendar for the pickup schedule.";
        } else {
            $pickup_date_val = date('Y-m-d', strtotime($pickup_date_input));
            $formatted_pickup = date('F j, Y (l)', strtotime($pickup_date_input));

            $pdo->prepare("UPDATE requests SET pickup_date = ?, processed_by = ? WHERE id = ?")->execute([$pickup_date_val, $user_name, $req_id]);
            $req['pickup_date'] = $pickup_date_val;
            $req['processed_by'] = $user_name;

            log_audit_action($pdo, $user_name, $actor_role, "Scheduled Form 137 pickup date for Request {$req['tracking_number']} to {$formatted_pickup}");

            // Insert Notification for User
            $notif_msg = "Your request for {$req['request_type_name']} ({$req['tracking_number']}) has been scheduled for release on {$formatted_pickup}. Please bring your official Claim Slip and School ID to the Office of the Registrar. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, 'Office of the Registrar')");
            $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Pickup Scheduled: {$req['tracking_number']}", $notif_msg]);

            // Send Real-Time Email Notification
            $mail_info = '';
            if (!empty($req['requester_email'])) {
                try {
                    $m_res = send_request_status_email(
                        $req['requester_email'],
                        $req['full_name'],
                        $req['tracking_number'],
                        $req['request_type_name'],
                        $req['status'],
                        "Your document pickup has been scheduled on {$formatted_pickup}. Please view and present your official Claim Slip upon claiming at the Office of the Registrar. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.",
                        'Office of the Registrar'
                    );
                    if ($m_res['success']) {
                        $mail_info = " &bull; Real-time schedule email sent to <strong>{$req['requester_email']}</strong>";
                    }
                } catch (Exception $me) {}
            }

            $alert_msg = "📅 <strong>Pickup Schedule Updated!</strong> The pickup date is set to <strong>{$formatted_pickup}</strong>. The student has been notified via the portal and email.{$mail_info}";
        }

    } elseif ($action === 'approve') {
        if ($is_good_moral && $req_guidance_hold) {
            $error_alert = "Action Blocked: Student {$req['full_name']} has an Active Guidance Disciplinary Hold (\"" . htmlspecialchars($req_guidance_hold['case_title']) . "\"). Good Moral Certificate cannot be marked as Ready for Release until cleared by the Guidance Office.";
        } else {
            $pickup_date_input = trim($_POST['pickup_date'] ?? ($req['pickup_date'] ?? ''));
            $pickup_date_val = null;
            $pickup_schedule_text = '';

            if (!empty($pickup_date_input) && strtotime($pickup_date_input)) {
                $pickup_date_val = date('Y-m-d', strtotime($pickup_date_input));
                $formatted_pickup = date('F j, Y (l)', strtotime($pickup_date_input));
                $pickup_schedule_text = $is_teacher_requester
                    ? " Scheduled pickup date: {$formatted_pickup} at the Admin Office. Present your Ready for Release email notification upon claiming. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus."
                    : " Scheduled pickup date: {$formatted_pickup} at the Office of the Registrar. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
            }

            $remarks_text = 'Document is ready for release.' . $pickup_schedule_text;
            if ($pickup_date_val) {
                $update_sql = "UPDATE requests SET status = 'Ready for Release', current_stage = 3, stage3_time = ?, remarks = ?, pickup_date = ?, processed_by = ? WHERE id = ?";
                $stmt = $pdo->prepare($update_sql);
                $stmt->execute([$now_str, $remarks_text, $pickup_date_val, $user_name, $req_id]);
                $req['pickup_date'] = $pickup_date_val;
            } else {
                $update_sql = "UPDATE requests SET status = 'Ready for Release', current_stage = 3, stage3_time = ?, remarks = ?, processed_by = ? WHERE id = ?";
                $stmt = $pdo->prepare($update_sql);
                $stmt->execute([$now_str, $remarks_text, $user_name, $req_id]);
            }
            $req['processed_by'] = $user_name;

            log_audit_action($pdo, $user_name, $actor_role, "Approved Request {$req['tracking_number']} ({$req['request_type_name']}) - Ready for Release" . ($pickup_date_val ? " (Scheduled Pickup: {$pickup_date_val})" : ""));

            // Insert Notification for User
            try {
                if ($is_teacher_requester) {
                    $notif_msg = "Your request for {$req['request_type_name']} has been approved and marked Ready for Release by the Admin Office." . ($pickup_date_val ? " Scheduled pickup date: " . date('F j, Y', strtotime($pickup_date_val)) . "." : "") . " Please proceed to the Admin Office and present the Ready for Release email notification to claim your document. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
                } else {
                    $notif_msg = "Your request for {$req['request_type_name']} has been approved and marked Ready for Release by the Office of the Registrar." . ($pickup_date_val ? " Scheduled pickup date: " . date('F j, Y', strtotime($pickup_date_val)) . ". Please view and present your Claim Slip upon claiming." : " Please proceed to the Office of the Registrar to claim your document.") . " Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
                }
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, ?)");
                $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Ready for Release", $notif_msg, $claiming_office]);
            } catch (Exception $ne) {
                error_log("Failed to insert ready notification: " . $ne->getMessage());
            }

            // Send Real-Time Email Notification
            $mail_info = '';
            if (!empty($req['requester_email'])) {
                try {
                    if ($is_teacher_requester) {
                        $email_body = "Your request has been approved and marked Ready for Release." . ($pickup_date_val ? " Scheduled Pickup Date: " . date('F j, Y (l)', strtotime($pickup_date_val)) . "." : "") . " Please proceed to the Admin Office and simply present this Ready for Release email notification to claim your document. Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
                    } else {
                        $email_body = "Your request has been approved and marked Ready for Release." . ($pickup_date_val ? " Scheduled Pickup Date: " . date('F j, Y (l)', strtotime($pickup_date_val)) . ". Please present your official Claim Slip at the Office of the Registrar." : " Please proceed to the Office of the Registrar to claim your document.") . " Note: PLEASE OBSERVE PROPER DRESS CODE — No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.";
                    }
                    $m_res = send_request_status_email(
                        $req['requester_email'],
                        $req['full_name'],
                        $req['tracking_number'],
                        $req['request_type_name'],
                        'Ready for Release',
                        $email_body,
                        $claiming_office
                    );
                    if ($m_res['success']) {
                        $mail_info = " &bull; Real-time notification email sent to <strong>{$req['requester_email']}</strong>";
                    }
                } catch (Exception $me) {
                    error_log("Failed to send approve email: " . $me->getMessage());
                }
            }

            $alert_msg = "Request Approved Successfully! You have marked request <strong>{$req['tracking_number']}</strong> as Ready for Release" . ($pickup_date_val ? " with scheduled pickup on <strong>" . date('F j, Y', strtotime($pickup_date_val)) . "</strong>" : "") . ".{$mail_info}";
            $req['status'] = 'Ready for Release';
            $req['current_stage'] = 3;
            $req['remarks'] = $remarks_text;
        }

    } elseif ($action === 'complete') {
        if ($is_good_moral && $req_guidance_hold) {
            $error_alert = "Action Blocked: Student {$req['full_name']} has an Active Guidance Disciplinary Hold (\"" . htmlspecialchars($req_guidance_hold['case_title']) . "\"). Good Moral Certificate cannot be released or completed until cleared by the Guidance Office.";
        } else {
            $update_sql = "UPDATE requests SET status = 'Completed', current_stage = 4, stage4_time = ?, processed_by = COALESCE(processed_by, ?), remarks = 'Document released and transaction successfully completed.' WHERE id = ?";
            $stmt = $pdo->prepare($update_sql);
            $stmt->execute([$now_str, $user_name, $req_id]);

            // Immediately log audit trail so it is guaranteed to be recorded!
            log_audit_action($pdo, $user_name, $actor_role, "Marked Request {$req['tracking_number']} ({$req['request_type_name']}) as Completed");

            // Insert Notifications safely
            try {
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, ?)");
                $notif_msg = "Your request for {$req['request_type_name']} ({$req['tracking_number']}) has been officially completed and released.";
                $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Completed", $notif_msg, $claiming_office]);

                // Insert Notification for Active Registrars and Admins
                $staff_target_office = $claiming_office;
                $staff_roles = ($req['requester_role'] === 'teacher') ? "('admin')" : "('registrar', 'admin')";
                $staff_stmt = $pdo->query("SELECT id FROM users WHERE role IN {$staff_roles} AND status = 'Active'");
                foreach ($staff_stmt->fetchAll() as $staff) {
                    $stmt_notif->execute([
                        $staff['id'],
                        $req['tracking_number'],
                        "Request {$req['tracking_number']} Completed",
                        "Document request {$req['tracking_number']} ({$req['request_type_name']}) for {$req['full_name']} has been released and completed.",
                        $staff_target_office
                    ]);
                }
            } catch (Exception $ne) {
                error_log("Failed to insert complete notification: " . $ne->getMessage());
            }

            // Send Real-Time Email Notification safely
            $mail_info = '';
            if (!empty($req['requester_email'])) {
                try {
                    $m_res = send_request_status_email(
                        $req['requester_email'],
                        $req['full_name'],
                        $req['tracking_number'],
                        $req['request_type_name'],
                        'Completed',
                        'Your document has been released and the transaction is officially completed.',
                        $claiming_office
                    );
                    if ($m_res['success']) {
                        $mail_info = " &bull; Real-time confirmation email sent to <strong>{$req['requester_email']}</strong>";
                    }
                } catch (Exception $me) {
                    error_log("Failed to send complete email: " . $me->getMessage());
                }
            }

            $alert_msg = "Transaction Complete! Request <strong>{$req['tracking_number']}</strong> is now marked as <strong>Completed</strong>.{$mail_info}";
            $req['status'] = 'Completed';
            $req['current_stage'] = 4;
        }

    } elseif ($action === 'revise') {
        $update_sql = "UPDATE requests SET status = 'Returned for Revision', remarks = ? WHERE id = ?";
        $stmt = $pdo->prepare($update_sql);
        $stmt->execute([$remarks ?: 'Please re-upload a clear copy of required documents.', $req_id]);

        $office_name = ($req['requester_role'] === 'teacher') ? 'Administrator Office' : 'Office of the Registrar';

        $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, ?)");
        $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Needs Revision", "Your request needs revision: " . ($remarks ?: 'Please verify documents.'), $office_name]);

        // Send Real-Time Email Notification
        $mail_info = '';
        if (!empty($req['requester_email'])) {
            $m_res = send_request_status_email(
                $req['requester_email'],
                $req['full_name'],
                $req['tracking_number'],
                $req['request_type_name'],
                'Returned for Revision',
                $remarks ?: 'Please re-upload a clear copy of required documents via My Requests portal.',
                $office_name
            );
            if ($m_res['success']) {
                $mail_info = " &bull; Real-time alert email sent to <strong>{$req['requester_email']}</strong>";
            }
        }

        log_audit_action($pdo, $user_name, $actor_role, "Returned Request {$req['tracking_number']} ({$req['request_type_name']}) for Revision");
        $alert_msg = "Request Returned for Revision. Requester has been notified via portal & email.{$mail_info}";
        $req['status'] = 'Returned for Revision';

    } elseif ($action === 'reject') {
        $update_sql = "UPDATE requests SET status = 'Rejected', remarks = ? WHERE id = ?";
        $stmt = $pdo->prepare($update_sql);
        $stmt->execute([$remarks ?: 'Request rejected due to incomplete requirements.', $req_id]);

        $office_name = ($req['requester_role'] === 'teacher') ? 'Administrator Office' : 'Office of the Registrar';

        $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, request_id, title, message, location) VALUES (?, ?, ?, ?, ?)");
        $stmt_notif->execute([$req['user_id'], $req['tracking_number'], "Request {$req['tracking_number']} Rejected", "Your request was rejected: " . ($remarks ?: 'Requirements incomplete.'), $office_name]);

        // Send Real-Time Email Notification
        $mail_info = '';
        if (!empty($req['requester_email'])) {
            $m_res = send_request_status_email(
                $req['requester_email'],
                $req['full_name'],
                $req['tracking_number'],
                $req['request_type_name'],
                'Rejected',
                $remarks ?: 'Request rejected due to incomplete requirements.',
                $office_name
            );
            if ($m_res['success']) {
                $mail_info = " &bull; Notice email sent to <strong>{$req['requester_email']}</strong>";
            }
        }

        log_audit_action($pdo, $user_name, $actor_role, "Rejected Request {$req['tracking_number']} ({$req['request_type_name']})");
        $alert_msg = "Request has been rejected. Requester has been notified via email.{$mail_info}";
        $req['status'] = 'Rejected';
    }
}

$is_approved = ($req['status'] === 'Ready for Release' || $req['status'] === 'Released' || $req['status'] === 'Completed');
$status_class = strtolower(str_replace(' ', '-', $req['status']));
?>

<div class="content-card" style="max-width: 950px; margin: 0 auto;">
  <?php if (!empty($alert_msg)): ?>
    <div class="alert-success-banner" style="margin-bottom: 20px;">
      <div style="font-weight: 800; font-size: 1rem; margin-bottom: 4px;">✅ Status Updated</div>
      <div><?= $alert_msg ?></div>
    </div>
  <?php endif; ?>

  <?php if (!empty($error_alert)): ?>
    <div style="background: #fee2e2; border: 1.5px solid #fca5a5; color: #b91c1c; padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; font-size: 0.92rem; display: flex; align-items: center; gap: 10px;">
      <span style="font-size: 1.4rem;">⛔</span>
      <div><strong>Action Blocked:</strong> <?= htmlspecialchars($error_alert) ?></div>
    </div>
  <?php endif; ?>

  <?php if ($is_good_moral && $req_guidance_hold): ?>
    <div style="background: #fff1f2; border: 2px solid #f43f5e; border-radius: 12px; padding: 16px 20px; margin-bottom: 22px; box-shadow: 0 4px 14px rgba(244, 63, 94, 0.12);">
      <div style="display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
        <div style="display: flex; gap: 12px; align-items: flex-start;">
          <span style="font-size: 2rem; line-height: 1;">⚠️</span>
          <div>
            <div style="font-weight: 800; font-size: 1.02rem; color: #9f1239; letter-spacing: 0.3px;">
              GUIDANCE DISCIPLINARY HOLD &mdash; GOOD MORAL CERTIFICATE BLOCKED
            </div>
            <p style="margin: 4px 0 6px 0; font-size: 0.88rem; color: #be123c; line-height: 1.5;">
              This student has an active record with the Guidance and Counseling Office: 
              <strong style="color: #881337; background: #ffe4e6; padding: 2px 7px; border-radius: 4px;"><?= htmlspecialchars($req_guidance_hold['case_title']) ?></strong>
              (Reported on: <?= date('F j, Y', strtotime($req_guidance_hold['date_reported'])) ?>).
            </p>
            <div style="font-size: 0.82rem; color: #9f1239; line-height: 1.45;">
              🔒 <strong>Releasing Policy:</strong> This Good Moral Certificate cannot be approved or released yet. The student must coordinate with the <strong>Guidance Office</strong> first to settle the matter and obtain official clearance.
            </div>
          </div>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
          <a href="guidance_records.php?search=<?= urlencode($req_guidance_hold['lrn']) ?>" class="btn-primary-cta" style="background: #9f1239; padding: 9px 18px; font-size: 0.84rem; text-decoration: none; border-radius: 8px; white-space: nowrap; box-shadow: 0 2px 8px rgba(159, 18, 57, 0.3);">
            🛡️ View Guidance Record ↗
          </a>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 15px; margin-bottom: 20px;">
    <h2 style="font-size: 1.25rem; font-weight: 800; color: #0f172a;">Request Information</h2>
    <span class="badge-status <?= $status_class ?>" style="font-size: 0.9rem; padding: 6px 16px;">
      <?= htmlspecialchars($req['status']) ?>
    </span>
  </div>

  <div class="details-grid">
    <div>
      <div class="details-item-label">Request ID</div>
      <div class="details-item-val"><?= htmlspecialchars($req['tracking_number']) ?></div>
    </div>
    <div>
      <div class="details-item-label">Document Type</div>
      <div class="details-item-val"><?= htmlspecialchars($req['request_type_name']) ?></div>
    </div>
    <div>
      <div class="details-item-label">Number of Copies</div>
      <div class="details-item-val">
        <span style="font-weight: 700; color: #047857; background: #ecfdf5; padding: 2px 8px; border-radius: 4px; border: 1px solid #a7f3d0; font-size: 0.88rem;">
          📄 <?= (int)($req['copies'] ?? 1) ?> <?= ((int)($req['copies'] ?? 1) > 1) ? 'Copies' : 'Copy' ?>
        </span>
      </div>
    </div>
    <div>
      <div class="details-item-label"><?= strtoupper($req['requester_role']) ?></div>
      <div class="details-item-val"><?= htmlspecialchars($req['full_name']) ?></div>
    </div>
    <div>
      <div class="details-item-label">Date Submitted</div>
      <div class="details-item-val"><?= date('F j, Y g:i A', strtotime($req['created_at'])) ?></div>
    </div>
    <div style="grid-column: span 2;">
      <div class="details-item-label">Purpose</div>
      <div class="details-item-val"><?= htmlspecialchars($req['purpose']) ?></div>
    </div>
    <?php
    $attachments = parse_attachments($req['attached_filename'] ?? '', $req['file_size_kb'] ?? '');
    $has_real_attachment = !empty($attachments);
    ?>
    <div style="grid-column: span 2;">
      <div class="details-item-label">Attached Supporting Document(s)</div>
      <div class="details-item-val" style="display: flex; flex-direction: column; gap: 8px; margin-top: 4px;">
        <?php if ($has_real_attachment): ?>
          <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
            <?php foreach ($attachments as $idx => $att): ?>
              <a href="view_file.php?id=<?= $req['id'] ?>&file=<?= urlencode($att['file']) ?>" target="_blank" class="attachment-preview-btn" title="Click to view <?= htmlspecialchars($att['name']) ?> in new tab" style="display: inline-flex; align-items: center; gap: 6px;">
                📎 <?= htmlspecialchars($att['name']) ?> (<?= htmlspecialchars($att['size']) ?>) ↗
              </a>
            <?php endforeach; ?>
            <span style="background: #dcfce7; color: #15803d; font-size: 0.75rem; font-weight: 700; padding: 4px 10px; border-radius: 6px;">
              <?= count($attachments) ?> <?= count($attachments) > 1 ? 'Files' : 'File' ?> Verified
            </span>
          </div>
        <?php else: ?>
          <span style="color: #64748b; font-size: 0.9rem; font-weight: 500;">None (No attachment required)</span>
        <?php endif; ?>
      </div>
    </div>
    <?php if (!empty($req['remarks'])): ?>
    <div style="grid-column: span 2;">
      <div class="details-item-label">Current Remarks / Feedback</div>
      <div class="details-item-val" style="color: #b45309; font-weight: 600;"><?= htmlspecialchars($req['remarks']) ?></div>
    </div>
    <?php endif; ?>
    <?php if (!empty($req['additional_notes'])): ?>
    <div style="grid-column: span 2;">
      <div class="details-item-label">Additional / Revision Notes</div>
      <div class="details-item-val" style="white-space: pre-line;"><?= htmlspecialchars($req['additional_notes']) ?></div>
    </div>
    <?php endif; ?>
  </div>

  <?php 
  $has_cr_ratings = (
      $req['request_type_name'] === 'Certificate of Rating' || 
      strpos($req['additional_notes'] ?? '', '[3-Year Performance Ratings]') !== false
  );
  $has_f137_info = (
      ($req['request_type_code'] ?? '') === 'F137' || 
      strpos($req['additional_notes'] ?? '', '[Form 137 Student Records Info]') !== false
  );
  $has_student_doc_info = (
      in_array($req['request_type_code'] ?? '', ['GMC', 'COG', 'COE_ST']) || 
      in_array($req['request_type_name'] ?? '', ['Good Moral Certificate', 'Certificate of Grades', 'Certificate of Enrollment']) ||
      strpos($req['additional_notes'] ?? '', '[Good Moral Certificate Details]') !== false ||
      strpos($req['additional_notes'] ?? '', '[Certificate of Grades Details]') !== false ||
      strpos($req['additional_notes'] ?? '', '[Certificate of Enrollment Details]') !== false
  );
  $has_coe_info = (
      ($req['request_type_code'] ?? '') === 'COE' || 
      strpos($req['additional_notes'] ?? '', '[Certificate of Employment (COE) Details]') !== false
  );
  $has_sr_info = (
      ($req['request_type_code'] ?? '') === 'SR' || 
      strpos($req['additional_notes'] ?? '', '[Service Record (SR) Details]') !== false
  );
  ?>

  <?php if ($has_student_doc_info): ?>
    <?php
      $doc_title_display = htmlspecialchars($req['request_type_name'] ?? 'Student Certificate');
      $is_gmc_doc = (($req['request_type_code'] ?? '') === 'GMC' || stripos($doc_title_display, 'Good Moral') !== false);
      $badge_label = $is_gmc_doc ? 'Guidance / Registrar Record' : 'Office of the Registrar';
      $icon_display = $is_gmc_doc ? '📜' : ((stripos($doc_title_display, 'Grades') !== false) ? '📊' : '🎓');
    ?>
    <!-- Dedicated Student Certificate Records Panel for Guidance / Registrar -->
    <div style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 14px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 4px 15px rgba(22, 101, 52, 0.06);">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid #bbf7d0; padding-bottom: 12px; margin-bottom: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.6rem;"><?= $icon_display ?></span>
          <div>
            <h3 style="margin: 0; font-size: 1.05rem; font-weight: 800; color: #166534;"><?= $doc_title_display ?> Student Details</h3>
            <p style="margin: 2px 0 0 0; font-size: 0.82rem; color: #15803d;">
              Official student details needed to prepare and verify the <?= $doc_title_display ?>:
            </p>
          </div>
        </div>
        <span style="background: #166534; color: #ffffff; font-size: 0.78rem; font-weight: 800; padding: 4px 12px; border-radius: 20px;">
          <?= $badge_label ?>
        </span>
      </div>
      <div style="white-space: pre-line; font-size: 0.92rem; color: #0f172a; line-height: 1.7; background: #ffffff; padding: 14px 18px; border-radius: 10px; border: 1.5px solid #bbf7d0; border-left: 4px solid #16a34a;">
<?= htmlspecialchars($req['additional_notes']) ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($has_coe_info || $has_sr_info): ?>
    <!-- Dedicated Faculty COE / Service Record Employee Details Panel for Admin -->
    <div style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 14px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 4px 15px rgba(22, 101, 52, 0.06);">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid #bbf7d0; padding-bottom: 12px; margin-bottom: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.6rem;">📋</span>
          <div>
            <h3 style="margin: 0; font-size: 1.05rem; font-weight: 800; color: #166534;">
              <?= $has_coe_info ? 'Certificate of Employment (COE) Employee Information' : 'Service Record (SR) Employee Information' ?>
            </h3>
            <p style="margin: 2px 0 0 0; font-size: 0.82rem; color: #15803d;">
              Opisyal na impormasyon ng empleyado para sa paghahanda at pag-verify ng dokumento:
            </p>
          </div>
        </div>
        <span style="background: #166534; color: #ffffff; font-size: 0.78rem; font-weight: 800; padding: 4px 12px; border-radius: 20px;">
          <?= $has_coe_info ? 'COE Record Details' : 'Service Record Details' ?>
        </span>
      </div>

      <div style="background: #ffffff; border: 1.5px solid #bbf7d0; border-radius: 10px; padding: 16px 20px; font-size: 0.92rem; color: #0f172a; white-space: pre-line; line-height: 1.7; border-left: 4px solid #16a34a;">
<?= htmlspecialchars($req['additional_notes']) ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($has_f137_info): ?>
    <!-- Dedicated Form 137 Student Records Panel for Registrar -->
    <div style="background: #eff6ff; border: 2px solid #93c5fd; border-radius: 14px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 4px 15px rgba(30, 64, 175, 0.05);">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid #bfdbfe; padding-bottom: 12px; margin-bottom: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.6rem;">📁</span>
          <div>
            <h3 style="margin: 0; font-size: 1.05rem; font-weight: 800; color: #1e40af;">Form 137 / SF10 Student Record Locator</h3>
            <p style="margin: 2px 0 0 0; font-size: 0.82rem; color: #2563eb;">
              Impormasyon para sa mabilis na paghahanap ng rekord sa archives ng Registrar:
            </p>
          </div>
        </div>
        <span style="background: #1e40af; color: #ffffff; font-size: 0.78rem; font-weight: 800; padding: 4px 12px; border-radius: 20px;">
          Student Archive Search
        </span>
      </div>
      <div style="white-space: pre-line; font-size: 0.92rem; color: #1e3a8a; line-height: 1.6; background: #ffffff; padding: 14px 18px; border-radius: 10px; border: 1px solid #bfdbfe;">
        <?= htmlspecialchars($req['additional_notes']) ?>
      </div>
    </div>

    <!-- Dedicated Form 137 Release Schedule & Official Claim Slip Panel -->
    <div style="background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%); border: 2px solid #3b82f6; border-radius: 14px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 4px 15px rgba(59, 130, 246, 0.1);">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid #bfdbfe; padding-bottom: 12px; margin-bottom: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.7rem;">📅</span>
          <div>
            <h3 style="margin: 0; font-size: 1.08rem; font-weight: 800; color: #1e40af;">Form 137 Pickup Scheduling &amp; Official Claim Slip</h3>
            <p style="margin: 2px 0 0 0; font-size: 0.82rem; color: #2563eb;">
              Choose the calendar date when the student can claim Form 137 at the Registrar's Office.
            </p>
          </div>
        </div>
        <a href="claim_slip.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-primary-cta" style="background: #1d4ed8; padding: 8px 18px; font-size: 0.84rem; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(29, 78, 216, 0.25);">
          <span>🎫</span> <span>View / Print Student Claim Slip ↗</span>
        </a>
      </div>

      <!-- Current Scheduled Pickup Date Banner -->
      <?php if (!empty($req['pickup_date'])): ?>
        <div style="background: #ffffff; border: 2px solid #3b82f6; border-radius: 10px; padding: 14px 18px; margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
          <div style="display: flex; align-items: center; gap: 14px;">
            <div style="width: 52px; height: 52px; border-radius: 10px; background: #dbeafe; color: #1e40af; display: flex; flex-direction: column; align-items: center; justify-content: center; font-weight: 800; line-height: 1.1; border: 1.5px solid #93c5fd;">
              <span style="font-size: 0.72rem; text-transform: uppercase;"><?= date('M', strtotime($req['pickup_date'])) ?></span>
              <span style="font-size: 1.25rem;"><?= date('j', strtotime($req['pickup_date'])) ?></span>
            </div>
            <div>
              <div style="font-size: 0.76rem; text-transform: uppercase; font-weight: 800; color: #2563eb; letter-spacing: 0.5px;">Scheduled Pickup Date:</div>
              <div style="font-size: 1.15rem; font-weight: 800; color: #1e3a8a;">
                <?= date('F j, Y', strtotime($req['pickup_date'])) ?> <span style="font-size: 0.9rem; font-weight: 600; color: #3b82f6;">(<?= date('l', strtotime($req['pickup_date'])) ?>)</span>
              </div>
              <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">
                📍 Office of the Registrar &bull; Campus Hours (7:00 AM &ndash; 4:00 PM)
              </div>
              <div style="font-size: 0.78rem; color: #b45309; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 5px 10px; margin-top: 6px; font-weight: 600; display: inline-block; line-height: 1.4;">
                <strong>Note: PLEASE OBSERVE PROPER DRESS CODE</strong><br>
                No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.
              </div>
            </div>
          </div>
          <span style="background: #dcfce7; color: #15803d; font-weight: 800; font-size: 0.8rem; padding: 5px 14px; border-radius: 20px; border: 1px solid #86efac; display: inline-flex; align-items: center; gap: 5px;">
            ✔ Schedule Active
          </span>
        </div>
      <?php else: ?>
        <div style="background: #fffbeb; border: 1.5px dashed #f59e0b; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; color: #92400e; font-size: 0.88rem; display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.3rem;">⏳</span>
          <div>
            <strong>No Pickup Date Set Yet.</strong> Please select a calendar date below when the student can visit the Registrar's Office.
          </div>
        </div>
      <?php endif; ?>

      <!-- Quick Calendar Date Setter Form -->
      <form method="POST" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 14px 18px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
        <input type="hidden" name="action" value="set_pickup_date">
        <div style="flex-grow: 1; min-width: 220px;">
          <label class="form-label" style="font-size: 0.82rem; font-weight: 700; color: #1e3a8a; margin-bottom: 4px;">
            <?= empty($req['pickup_date']) ? '📅 Select Calendar Date (Set Pickup Date)' : '🔄 Change Calendar Date (Reschedule)' ?> <span style="color: #ef4444;">*</span>
          </label>
          <input 
            type="date" 
            name="pickup_date" 
            id="f137_pickup_date_input" 
            class="form-control" 
            value="<?= htmlspecialchars($req['pickup_date'] ?? date('Y-m-d', strtotime('+3 weekdays'))) ?>" 
            min="<?= date('Y-m-d') ?>"
            required
            style="font-size: 0.92rem; font-weight: 600;"
            onchange="checkPickupHoliday(this.value)"
          />
          <div id="holiday-api-status" style="margin-top: 6px; font-size: 0.78rem; color: #475569;"></div>
        </div>
        <div style="align-self: flex-end;">
          <button type="submit" class="btn-primary-cta" style="background: #2563eb; padding: 9px 22px; font-size: 0.88rem; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.25);">
            <span>📅</span> <span><?= empty($req['pickup_date']) ? 'Save Schedule' : 'Update Schedule' ?></span>
          </button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($has_cr_ratings): ?>
    <!-- Dedicated 3-Year Performance Ratings Verification Panel for Admin -->
    <div style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 14px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 4px 15px rgba(22, 101, 52, 0.06);">
      <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid #bbf7d0; padding-bottom: 12px; margin-bottom: 14px;">
        <div style="display: flex; align-items: center; gap: 10px;">
          <span style="font-size: 1.6rem;">⭐</span>
          <div>
            <h3 style="margin: 0; font-size: 1.05rem; font-weight: 800; color: #166534;">3-Year Performance Ratings Verification (IPCRF Points)</h3>
            <p style="margin: 2px 0 0 0; font-size: 0.82rem; color: #15803d;">
              Submitted teacher rating points for Certificate of Rating:
            </p>
          </div>
        </div>
        <span style="background: #166534; color: #ffffff; font-size: 0.78rem; font-weight: 800; padding: 4px 12px; border-radius: 20px;">
          Verification Required
        </span>
      </div>

      <!-- Ratings Breakdown Box -->
      <div style="background: #ffffff; border: 1.5px solid #bbf7d0; border-radius: 10px; padding: 14px 18px; margin-bottom: 14px; font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; font-size: 0.92rem; color: #0f172a; white-space: pre-line; line-height: 1.7; border-left: 4px solid #16a34a;">
<?= htmlspecialchars($req['additional_notes']) ?>
      </div>

      <!-- Admin Action Instructions -->
      <div style="background: #ffffff; border: 1px solid #fed7aa; border-left: 4px solid #ea580c; border-radius: 8px; padding: 10px 14px; font-size: 0.83rem; color: #7c2d12; line-height: 1.5;">
        <strong>🔍 Administrator Action Guide:</strong><br>
        • <strong>If the points are CORRECT:</strong> Click <strong>"Mark Ready for Release"</strong>.<br>
        • <strong>If the points are INCORRECT:</strong> Click <strong>"Reject"</strong> and state the reason. Note that the teacher must coordinate with their <em>Subject or Head Coordinator</em> to confirm their final rating before submitting a new request.
      </div>
    </div>
  <?php endif; ?>

  <?php if ($has_real_attachment): ?>
    <!-- Smart Guard Verification Alert (Shown ONLY when supporting file(s) were actually uploaded) -->
    <div class="smart-guard-box" style="background: #ecfdf5; border-color: #a7f3d0; margin-bottom: 15px;">
      <div>
        <strong>Files Verified:</strong> The <?= strtolower($req['requester_role']) ?> uploaded <?= count($attachments) ?> supporting document(s) (<strong><?= htmlspecialchars(implode(', ', array_column($attachments, 'name'))) ?></strong>). All requirements are verified.
      </div>
    </div>
  <?php endif; ?>

  <!-- Document Claiming Advisory Panel -->
  <div class="requirements-panel" style="background: #f0fdf4; border-color: #bbf7d0; margin-bottom: 25px;">
    <div style="font-weight: 700; color: #166534;">Document Claiming Advisory</div>
    <div style="font-size: 0.88rem; color: #166534; margin-top: 4px; line-height: 1.55;">
      <?php if ($is_teacher_requester): ?>
        The teacher can claim the physical copy of the document directly at the <strong>Admin Office</strong> during campus hours (7:00 AM &ndash; 4:00 PM). They only need to present the <strong>Ready for Release email notification</strong> upon claiming.<br>
      <?php else: ?>
        The <?= strtolower($req['requester_role']) ?> can claim the physical copy of the document directly at the <strong>Office of the Registrar</strong> during campus hours (7:00 AM &ndash; 4:00 PM). Please present a valid <strong>School ID</strong> and official <strong>Claim Stub</strong> upon claiming.<br>
      <?php endif; ?>
      <span style="color: #92400e; font-weight: 700;">Note: PLEASE OBSERVE PROPER DRESS CODE</span> &mdash; No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.
    </div>
  </div>

  <!-- Action Buttons for Registrar & Admin (Unified Layout) -->
  <form method="POST" id="action-form" class="details-actions-row" style="flex-wrap: wrap; gap: 10px; align-items: center;">
    <input type="hidden" name="action" id="action-type" value="">
    <input type="hidden" name="remarks" id="action-remarks" value="">
    <input type="hidden" name="pickup_date" id="action-pickup-date" value="<?= htmlspecialchars($req['pickup_date'] ?? '') ?>">

    <?php if ($req['status'] === 'Completed' || $req['status'] === 'Released'): ?>
      <div style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: #ecfdf5; color: #047857; font-weight: 700; border-radius: 8px; border: 1px solid #a7f3d0; font-size: 0.95rem;">
        ✔ Transaction Completed &amp; Released
      </div>
      <?php if ($req['requester_role'] === 'student'): ?>
        <a href="claim_slip.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-primary-cta" style="background: #4338ca; padding: 10px 18px; font-size: 0.9rem; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(67, 56, 202, 0.25);">
          <span>🎫</span> <span>Claim Slip ↗</span>
        </a>
      <?php endif; ?>
    <?php elseif ($req['status'] === 'Rejected'): ?>
      <div style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: #fef2f2; color: #b91c1c; font-weight: 700; border-radius: 8px; border: 1px solid #fecaca; font-size: 0.95rem;">
        ✕ Request Closed (Rejected)
      </div>
    <?php else: ?>
      <?php if ($is_good_moral && $req_guidance_hold): ?>
        <button type="button" class="btn-primary-cta" style="background: #94a3b8; cursor: not-allowed; opacity: 0.8; font-size: 0.92rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;" disabled title="Blocked: This student has an active disciplinary hold with the Guidance Office.">
          🔒 Blocked by Guidance Hold
        </button>
      <?php elseif ($req['status'] === 'Ready for Release'): ?>
        <button type="button" class="btn-primary-cta" style="background: #059669; padding: 10px 20px; font-size: 0.92rem; font-weight: 700;" onclick="submitAction('complete')">✔ Mark as Completed</button>
        <?php if ($req['requester_role'] === 'student'): ?>
          <a href="claim_slip.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-primary-cta" style="background: #4338ca; padding: 10px 18px; font-size: 0.9rem; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(67, 56, 202, 0.25);">
            <span>🎫</span> <span>Claim Slip ↗</span>
          </a>
        <?php endif; ?>
      <?php else: ?>
        <button type="button" class="btn-action-approve" onclick="submitAction('approve')">Mark Ready for Release</button>
        <?php if ($req['requester_role'] === 'student'): ?>
          <a href="claim_slip.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-primary-cta" style="background: #4338ca; padding: 10px 18px; font-size: 0.9rem; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(67, 56, 202, 0.25);">
            <span>🎫</span> <span>Preview Claim Slip ↗</span>
          </a>
        <?php endif; ?>
      <?php endif; ?>

      <button type="button" class="btn-action-reject" onclick="openRejectModal()">Reject</button>
    <?php endif; ?>

    <?php if (!$is_f137 && $req['status'] !== 'Rejected'): ?>
      <a href="document_preview.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-primary-cta" style="background: #0284c7; padding: 10px 18px; font-size: 0.9rem; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(2, 132, 199, 0.25);">
        <span>📄</span> <span>Review &amp; Edit Document Draft ↗</span>
      </a>
    <?php endif; ?>

    <a href="<?= $back_url ?>" class="btn-action-back" style="text-decoration: none; display: inline-flex; align-items: center;">Back</a>
  </form>
</div>

<!-- Reject / Revision Action Modal (Unified for Students & Teachers) -->
<div id="reject-modal" class="modal-overlay" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); z-index: 99999; align-items: center; justify-content: center; padding: 15px;" onclick="handleRejectOverlayClick(event)">
  <div class="modal-dialog" style="max-width: 560px; width: 100%; max-height: 90vh; overflow-y: auto; background: #ffffff; padding: 26px 28px; border-radius: 18px; box-shadow: 0 20px 40px rgba(0,0,0,0.25);" onclick="event.stopPropagation()">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
      <div style="display: flex; align-items: center; gap: 12px;">
        <div style="width: 44px; height: 44px; border-radius: 12px; background: #ffedd5; color: #ea580c; display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
          🔄
        </div>
        <div>
          <h3 style="margin: 0; font-size: 1.18rem; font-weight: 800; color: #0f172a;">Decline / Return for Revision</h3>
          <p style="margin: 3px 0 0 0; font-size: 0.84rem; color: #64748b;">
            <strong><?= htmlspecialchars($req['tracking_number']) ?></strong> &bull; <?= htmlspecialchars($req['full_name']) ?> (<?= htmlspecialchars($req['request_type_name']) ?>)
          </p>
        </div>
      </div>
      <button type="button" class="modal-close-btn" onclick="closeRejectModal()" style="position: static; font-size: 1.5rem; line-height: 1; padding: 0; cursor: pointer; color: #94a3b8; background: transparent; border: none;" aria-label="Close modal">&times;</button>
    </div>

    <!-- Instructions / Guide Note -->
    <div style="background: #fff7ed; border: 1.5px solid #fed7aa; border-radius: 12px; padding: 12px 16px; margin-bottom: 18px; font-size: 0.85rem; color: #9a3412; line-height: 1.45;">
      The request will be returned to the <strong><?= strtolower($req['requester_role']) ?></strong> along with your reason or instructions so they can upload or fix the required documents through their portal.
    </div>

    <!-- Reason / Note Field -->
    <div style="margin-bottom: 18px;">
      <label class="form-label" style="font-size: 0.85rem; font-weight: 700; color: #334155; margin-bottom: 6px; display: block;">
        Reason / Remarks for Requester <span style="color: #ef4444;">*</span>
      </label>
      <textarea id="modal_remarks_input" class="form-control" rows="3" placeholder="Enter the reason or instructions for returning this request..." style="width: 100%; border-radius: 10px; font-size: 0.88rem; padding: 10px 12px; box-sizing: border-box; resize: vertical; border: 1.5px solid #cbd5e1; line-height: 1.45;"></textarea>

      <!-- Quick Note Suggestion Chips -->
      <div id="quick-presets-wrapper" style="margin-top: 8px;">
        <div style="font-size: 0.74rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 5px;">Quick Presets:</div>
        <div id="quick-chips-container" style="display: flex; flex-wrap: wrap; gap: 6px;"></div>
      </div>
    </div>

    <!-- Modal Footer Actions -->
    <div style="display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #f1f5f9; padding-top: 16px;">
      <button type="button" class="btn-action-back" onclick="closeRejectModal()" style="padding: 9px 18px; font-size: 0.88rem;">Cancel</button>
      <button type="button" id="modal-submit-action-btn" class="btn-action-revise" onclick="submitModalAction()" style="padding: 9px 22px; font-size: 0.88rem; font-weight: 700; background: #e67e22; color: #ffffff; border: none; border-radius: 10px; cursor: pointer;">
        🔄 Submit Return for Revision
      </button>
    </div>
  </div>
</div>

<script>
function openRejectModal() {
  const modal = document.getElementById('reject-modal');
  if (modal) {
    modal.classList.add('active');
    modal.style.display = 'flex';
    renderChips(revisionPresets);
    setTimeout(() => {
      const input = document.getElementById('modal_remarks_input');
      if (input) input.focus();
    }, 100);
  }
}

function closeRejectModal() {
  const modal = document.getElementById('reject-modal');
  if (modal) {
    modal.classList.remove('active');
    modal.style.display = 'none';
  }
}

function handleRejectOverlayClick(e) {
  if (e.target && e.target.id === 'reject-modal') {
    closeRejectModal();
  }
}

const isCR = <?= $has_cr_ratings ? 'true' : 'false' ?>;
const isTeacher = <?= ($req['requester_role'] === 'teacher') ? 'true' : 'false' ?>;
const docCode = <?= json_encode($req['request_type_code'] ?? '') ?>;
const isGMC = (docCode === 'GMC' || <?= (stripos($req['request_type_name'], 'Good Moral') !== false) ? 'true' : 'false' ?>);

let revisionPresets = [];

if (isTeacher) {
  // Admin (Teacher requests)
  if (isCR) {
    revisionPresets = [
      "Rating Discrepancy: The submitted 3-year rating points do not match our records. Please coordinate with your Subject or Head Coordinator to get your official final rating before submitting a new request."
    ];
  } else {
    revisionPresets = [];
  }
} else {
  // Registrar (Student requests)
  if (isGMC) {
    revisionPresets = [];
  } else {
    revisionPresets = [
      "Blurry or unreadable document copy. Please re-upload a clear copy.",
      "Formal Request Letter addressed to the Registrar / Admin required.",
      "Please provide section, school year, and specific purpose in notes."
    ];
  }
}

function renderChips(presets) {
  const container = document.getElementById('quick-chips-container');
  const wrapper = document.getElementById('quick-presets-wrapper');
  if (!container) return;
  container.innerHTML = '';

  if (!presets || presets.length === 0) {
    if (wrapper) wrapper.style.display = 'none';
    return;
  }

  if (wrapper) wrapper.style.display = 'block';
  presets.forEach(text => {
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.textContent = text;
    chip.style.cssText = 'background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 10px; font-size: 0.76rem; color: #334155; cursor: pointer; text-align: left; transition: all 0.15s ease;';
    chip.onmouseover = () => { chip.style.background = '#e2e8f0'; chip.style.borderColor = '#94a3b8'; };
    chip.onmouseout = () => { chip.style.background = '#f1f5f9'; chip.style.borderColor = '#cbd5e1'; };
    chip.onclick = () => {
      const textarea = document.getElementById('modal_remarks_input');
      textarea.value = text;
      textarea.focus();
    };
    container.appendChild(chip);
  });
}

function submitModalAction() {
  const remarks = document.getElementById('modal_remarks_input').value.trim();

  if (!remarks) {
    alert('Please enter a note / reason for the requester (or click one of the quick presets).');
    document.getElementById('modal_remarks_input').focus();
    return;
  }

  const form = document.getElementById('action-form');
  document.getElementById('action-type').value = 'revise';
  document.getElementById('action-remarks').value = remarks;

  closeRejectModal();
  form.submit();
}

function submitAction(type) {
  if (type === 'reject') {
    openRejectModal();
    return;
  }
  const form = document.getElementById('action-form');
  document.getElementById('action-type').value = type;

  if (type === 'approve') {
    const f137Date = document.getElementById('f137_pickup_date_input');
    const actionDate = document.getElementById('action-pickup-date');
    if (f137Date && f137Date.value) {
      actionDate.value = f137Date.value;
    }
  }

  form.submit();
}

// External PH Public Holiday REST API Check for Form 137 Pickup Date
const phHolidayCache = {};
async function fetchPhHolidays(year) {
  if (phHolidayCache[year]) return phHolidayCache[year];
  try {
    const res = await fetch(`https://date.nager.at/api/v3/PublicHolidays/${year}/PH`);
    if (!res.ok) return null;
    const list = await res.json();
    const map = {};
    list.forEach(item => { map[item.date] = item.localName || item.name; });
    phHolidayCache[year] = map;
    return map;
  } catch (e) {
    return null;
  }
}

function formatYmdLocal(d) {
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

async function checkPickupHoliday(dateStr) {
  const statusEl = document.getElementById('holiday-api-status');
  if (!statusEl || !dateStr) return;

  statusEl.innerHTML = '⏳ Checking Philippine Public Holiday API...';
  const parts = dateStr.split('-').map(Number);
  const dt = new Date(parts[0], parts[1] - 1, parts[2]);
  const holidays = await fetchPhHolidays(parts[0]);

  const isUnavailable = (d, holMap) => {
    const dow = d.getDay();
    if (dow === 0 || dow === 6) return (dow === 0 ? 'Sunday (Weekend)' : 'Saturday (Weekend)');
    const ymd = formatYmdLocal(d);
    if (holMap && holMap[ymd]) return 'PH Holiday: ' + holMap[ymd];
    return null;
  };

  const issue = isUnavailable(dt, holidays);
  if (!issue) {
    statusEl.innerHTML = holidays
      ? '<span style="color:#15803d; font-weight:700;">✅ Valid Working Day</span> <span style="color:#64748b;">(Verified via PH Public Holiday API)</span>'
      : '<span style="color:#15803d; font-weight:700;">✅ Weekday Selected</span>';
    return;
  }

  // Compute nearest next working day
  const nextDt = new Date(dt.getTime());
  for (let i = 0; i < 14; i++) {
    nextDt.setDate(nextDt.getDate() + 1);
    if (!isUnavailable(nextDt, holidays)) break;
  }
  const nextYmd = formatYmdLocal(nextDt);
  statusEl.innerHTML = `<span style="color:#b45309; font-weight:700;">⚠️ ${issue}</span> &mdash; Next Working Day: <strong>${nextYmd}</strong> <button type="button" onclick="applyRecommendedPickupDate('${nextYmd}')" style="margin-left:6px; background:#fef3c7; color:#92400e; border:1px solid #f59e0b; border-radius:6px; padding:2px 8px; font-size:0.74rem; font-weight:700; cursor:pointer;">Use ${nextYmd}</button>`;
}

function applyRecommendedPickupDate(ymd) {
  const inp = document.getElementById('f137_pickup_date_input');
  if (inp) {
    inp.value = ymd;
    checkPickupHoliday(ymd);
  }
}

document.addEventListener('DOMContentLoaded', function() {
  const inp = document.getElementById('f137_pickup_date_input');
  if (inp && inp.value) checkPickupHoliday(inp.value);
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
