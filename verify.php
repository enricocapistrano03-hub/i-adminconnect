<?php
// ==============================================================================
// i-AdminConnect Official Document & Claim Stub Verification Portal
// Accessed by scanning QR code on SF10 Claim Stub or checking Reference Number
// ==============================================================================

require_once __DIR__ . '/config/db_conn.php';

$ref = trim($_GET['ref'] ?? '');
$record = null;

if ($ref !== '') {
    $stmt = $pdo->prepare("SELECT r.tracking_number, r.status, r.current_stage, r.copies, r.pickup_date, r.processed_by, r.created_at,
            u.full_name, rt.name AS document_type, rt.code AS doc_code
        FROM requests r
        JOIN users u ON r.user_id = u.id
        JOIN request_types rt ON r.request_type_id = rt.id
        WHERE r.tracking_number = ? LIMIT 1");
    $stmt->execute([$ref]);
    $record = $stmt->fetch();
}

// Mask full name partially for public privacy when unauthenticated (e.g., "Edw** Cr**")
$masked_name = '—';
if ($record && !empty($record['full_name'])) {
    $parts = preg_split('/\s+/', trim($record['full_name']));
    $masked_parts = array_map(function($p) {
        $len = mb_strlen($p);
        if ($len <= 2) return $p;
        return mb_substr($p, 0, 2) . str_repeat('*', min(4, $len - 2));
    }, $parts);
    $masked_name = implode(' ', $masked_parts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verify Document Record — i-AdminConnect</title>
  <link rel="icon" type="image/png" href="assets/logo.png">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
      background: linear-gradient(135deg, #f0f9ff 0%, #e0e7ff 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      color: #0f172a;
    }
    .verify-card {
      width: 100%;
      max-width: 540px;
      background: #ffffff;
      border-radius: 18px;
      padding: 30px;
      box-shadow: 0 20px 45px rgba(15, 23, 42, 0.12);
      border: 1.5px solid #cbd5e1;
    }
    .header {
      text-align: center;
      border-bottom: 1.5px solid #e2e8f0;
      padding-bottom: 18px;
      margin-bottom: 20px;
    }
    .header img { width: 62px; height: 62px; object-fit: contain; margin-bottom: 8px; }
    .header h1 { font-size: 1.2rem; color: #0f172a; font-weight: 800; }
    .header p { font-size: 0.84rem; color: #64748b; margin-top: 3px; }
    .search-row {
      display: flex;
      gap: 8px;
      margin-bottom: 20px;
    }
    .search-row input {
      flex: 1;
      padding: 10px 14px;
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      font-size: 0.92rem;
    }
    .search-row button {
      background: #1d4ed8;
      color: #ffffff;
      border: none;
      padding: 10px 18px;
      border-radius: 10px;
      font-weight: 700;
      cursor: pointer;
    }
    .status-pill {
      display: inline-block;
      padding: 6px 14px;
      border-radius: 20px;
      font-size: 0.82rem;
      font-weight: 800;
      margin-bottom: 14px;
    }
    .info-grid {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 16px;
      font-size: 0.88rem;
      line-height: 1.7;
    }
    .info-row {
      display: flex;
      justify-content: space-between;
      border-bottom: 1px dashed #e2e8f0;
      padding: 5px 0;
    }
    .info-row:last-child { border-bottom: none; }
    .lbl { color: #64748b; font-weight: 600; }
    .val { color: #0f172a; font-weight: 700; text-align: right; }
  </style>
</head>
<body>
  <div class="verify-card">
    <div class="header">
      <img src="assets/templates/tagsci_seal.png" alt="TagSci Seal" onerror="this.src='assets/logo.png'">
      <h1>Taguig Science High School</h1>
      <p>i-AdminConnect Official Document &amp; Claim Stub Verification</p>
    </div>

    <form method="GET" class="search-row">
      <input type="text" name="ref" value="<?= htmlspecialchars($ref) ?>" placeholder="Enter Reference No. (e.g. RQ-051)" required>
      <button type="submit">Verify</button>
    </form>

    <?php if ($ref === ''): ?>
      <div style="text-align: center; color: #64748b; padding: 18px; font-size: 0.88rem;">
        Enter a tracking reference number or scan a Claim Stub QR code to verify its live status.
      </div>
    <?php elseif (!$record): ?>
      <div style="background: #fef2f2; border: 1.5px solid #fecaca; color: #991b1b; padding: 16px; border-radius: 12px; text-align: center;">
        <strong>❌ Record Not Found</strong><br>
        <span style="font-size: 0.85rem;">No transaction matches reference <code><?= htmlspecialchars($ref) ?></code>.</span>
      </div>
    <?php else:
      $st = $record['status'];
      $is_ok = in_array($st, ['Ready for Release', 'Released', 'Completed'], true);
      $pill_bg = $is_ok ? '#dcfce7' : ($st === 'Rejected' ? '#fee2e2' : '#fef3c7');
      $pill_col = $is_ok ? '#166534' : ($st === 'Rejected' ? '#991b1b' : '#92400e');
    ?>
      <div style="text-align: center;">
        <span class="status-pill" style="background: <?= $pill_bg ?>; color: <?= $pill_col ?>;">
          <?= $is_ok ? '✅ VERIFIED AUTHENTIC RECORD' : '⏳ RECORD IN PROGRESS' ?> &bull; <?= htmlspecialchars(strtoupper($st)) ?>
        </span>
      </div>
      <div class="info-grid">
        <div class="info-row"><span class="lbl">Reference No.:</span><span class="val"><?= htmlspecialchars($record['tracking_number']) ?></span></div>
        <div class="info-row"><span class="lbl">Document Type:</span><span class="val"><?= htmlspecialchars($record['document_type']) ?></span></div>
        <div class="info-row"><span class="lbl">Requester (Masked):</span><span class="val"><?= htmlspecialchars($masked_name) ?></span></div>
        <div class="info-row"><span class="lbl">Date Requested:</span><span class="val"><?= date('F j, Y', strtotime($record['created_at'])) ?></span></div>
        <div class="info-row"><span class="lbl">Pickup Schedule:</span><span class="val"><?= !empty($record['pickup_date']) ? date('F j, Y', strtotime($record['pickup_date'])) : 'Pending Registrar' ?></span></div>
        <div class="info-row"><span class="lbl">Processed By:</span><span class="val"><?= htmlspecialchars($record['processed_by'] ?: 'Office of the Registrar') ?></span></div>
      </div>
    <?php endif; ?>

    <div style="margin-top: 20px; text-align: center; font-size: 0.82rem;">
      <a href="index.php" style="color: #1d4ed8; font-weight: 700; text-decoration: none;">&laquo; Return to i-AdminConnect Portal</a>
    </div>
  </div>
</body>
</html>
