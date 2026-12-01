<?php
$page_title_custom = "<h1>My Requests</h1><p>Full history and live status tracking of your submitted requests.</p>";
require_once __DIR__ . '/includes/header.php';

$stmt = $pdo->prepare("SELECT r.*, rt.name as request_type_name, rt.code as request_type_code 
    FROM requests r 
    JOIN request_types rt ON r.request_type_id = rt.id 
    WHERE r.user_id = ? 
    ORDER BY r.id DESC");
$stmt->execute([$user_id]);
$my_requests = $stmt->fetchAll();
?>

<div class="content-card">
  <div class="card-header-flex">
    <h2 class="card-title">All My Submitted Requests</h2>
    <a href="submit_request.php" class="btn-primary-cta" style="padding: 8px 16px; font-size: 0.85rem; text-decoration: none;">+ New Request</a>
  </div>

  <div class="table-container">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Request ID</th>
          <th>Request Type</th>
          <th>Date Submitted</th>
          <th>Purpose</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($my_requests)): ?>
          <tr>
            <td colspan="6" style="text-align: center; color: #94a3b8; padding: 24px;">No requests found.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($my_requests as $req): 
            $status_class = strtolower(str_replace(' ', '-', $req['status']));
            $date_str = date('F j, Y', strtotime($req['created_at']));
          ?>
            <tr>
              <td><strong><?= htmlspecialchars($req['tracking_number']) ?></strong></td>
              <td>
                <?= htmlspecialchars($req['request_type_name']) ?>
                <?php if ((int)($req['copies'] ?? 1) > 1): ?>
                  <span style="font-size: 0.72rem; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 4px; margin-left: 4px;">
                    <?= (int)$req['copies'] ?> copies
                  </span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($date_str) ?></td>
              <td><?= htmlspecialchars(mb_strimwidth($req['purpose'], 0, 45, '...')) ?></td>
              <td><span class="badge-status <?= $status_class ?>"><?= htmlspecialchars($req['status']) ?></span></td>
              <td>
                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                  <button type="button" class="btn-action-track" onclick="openTrackerModal('<?= htmlspecialchars($req['tracking_number'], ENT_QUOTES) ?>')">Track</button>
                  <?php if (($req['request_type_code'] ?? '') === 'F137' || stripos($req['request_type_name'], 'Form 137') !== false): ?>
                    <a href="claim_slip.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-action-track" style="background: #4338ca; border-color: #4338ca; color: #ffffff; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; font-weight: 700;" title="View & Print Official SF10/Form 137 Claim Stub">
                      <span>🎫</span> <span>Claim Stub</span>
                    </a>
                  <?php elseif ($req['status'] !== 'Rejected'): ?>
                    <a href="document_preview.php?ref=<?= urlencode($req['tracking_number']) ?>" target="_blank" class="btn-action-track" style="background: #0284c7; border-color: #0284c7; color: #ffffff; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; font-weight: 700;" title="View-Only Digital Verification Preview (No Print)">
                      <span>📄</span> <span>View Draft</span>
                    </a>
                  <?php endif; ?>
                  <?php if ($req['status'] === 'Returned for Revision'): ?>
                    <a href="edit_request.php?ref=<?= urlencode($req['tracking_number']) ?>" class="btn-action-edit" title="Re-upload or edit document">Edit</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
