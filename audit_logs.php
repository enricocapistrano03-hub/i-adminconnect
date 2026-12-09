<?php
$page_title_custom = "<h1>Audit Trail & System Logs</h1><p>Comprehensive security activity and administrative transaction history.</p>";
require_once __DIR__ . '/includes/header.php';

if ($user_role !== 'admin') {
    die("Access denied.");
}

$filter_cat = trim($_GET['cat'] ?? 'all');
$search_q = trim($_GET['q'] ?? '');

$where = ["1=1"];
$params = [];

if ($filter_cat === 'grades') {
    $where[] = "(action LIKE '%Grade%' OR action LIKE '%grade%' OR action LIKE '%Report Card%')";
} elseif ($filter_cat === 'requests') {
    $where[] = "(action LIKE '%Request%' OR action LIKE '%Approved%' OR action LIKE '%Rejected%' OR action LIKE '%Completed%')";
} elseif ($filter_cat === 'security') {
    $where[] = "(action LIKE '%Logged%' OR action LIKE '%Login%' OR action LIKE '%OTP%' OR action LIKE '%Password%' OR action LIKE '%API%')";
}

if ($search_q !== '') {
    $where[] = "(user_name LIKE ? OR role LIKE ? OR action LIKE ?)";
    $like = "%{$search_q}%";
    $params = [$like, $like, $like];
}

$sql = "SELECT * FROM audit_logs WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT 300";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();
?>

<div class="content-card">
  <div class="card-header-flex" style="flex-wrap: wrap; gap: 12px;">
    <div>
      <h2 class="card-title">Security &amp; Administrative Audit Logs</h2>
      <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Track who edited grades, approved requests, or changed system records.</div>
    </div>
    <span style="font-size: 0.85rem; color: #64748b;">Showing <?= count($logs) ?> entries</span>
  </div>

  <!-- Filter Pills & Search -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
      <?php
        $tabs = [
          'all' => 'All Logs',
          'grades' => '📊 Grade Edits & Uploads',
          'requests' => '📄 Document Requests',
          'security' => '🔐 Logins & Security'
        ];
        foreach ($tabs as $tk => $tlabel):
          $is_act = ($filter_cat === $tk);
          $turl = 'audit_logs.php?cat=' . urlencode($tk) . ($search_q !== '' ? '&q=' . urlencode($search_q) : '');
      ?>
        <a href="<?= htmlspecialchars($turl) ?>" style="padding: 6px 14px; border-radius: 20px; font-size: 0.8rem; font-weight: 700; text-decoration: none; border: 1px solid <?= $is_act ? '#0f172a' : '#cbd5e1' ?>; background: <?= $is_act ? '#0f172a' : '#f8fafc' ?>; color: <?= $is_act ? '#ffffff' : '#475569' ?>;">
          <?= $tlabel ?>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="GET" style="display: flex; gap: 8px; align-items: center;">
      <input type="hidden" name="cat" value="<?= htmlspecialchars($filter_cat) ?>">
      <input type="text" name="q" value="<?= htmlspecialchars($search_q) ?>" class="form-control" placeholder="Search user, role, student, action..." style="width: 240px; padding: 7px 12px; font-size: 0.84rem;">
      <button type="submit" class="btn-primary-cta" style="padding: 7px 14px; font-size: 0.84rem;">Search</button>
      <?php if ($search_q !== ''): ?>
        <a href="audit_logs.php?cat=<?= urlencode($filter_cat) ?>" style="font-size: 0.82rem; color: #64748b; text-decoration: none;">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-container">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Timestamp</th>
          <th>User</th>
          <th>Role</th>
          <th>Action Performed</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($logs as $l): ?>
          <tr>
            <td><span style="color: #64748b; font-size: 0.85rem;"><?= date('F j, Y g:i A', strtotime($l['created_at'])) ?></span></td>
            <td><strong><?= htmlspecialchars($l['user_name']) ?></strong></td>
            <td><span style="background: #e2e8f0; padding: 3px 10px; border-radius: 12px; font-size: 0.78rem; font-weight: 700;"><?= htmlspecialchars($l['role']) ?></span></td>
            <td><?= htmlspecialchars($l['action']) ?></td>
            <td><code><?= htmlspecialchars($l['ip_address']) ?></code></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
