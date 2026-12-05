<?php
$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? 'student';

$active_guidance_holds_count = 0;
if (in_array($role, ['admin', 'registrar']) && isset($pdo)) {
    try {
        $active_guidance_holds_count = (int)$pdo->query("SELECT COUNT(*) FROM disciplinary_records WHERE status = 'Active Hold'")->fetchColumn();
    } catch(Exception $e) {}
}
?>
<aside class="sidebar" id="appSidebar">
  <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close menu">&times;</button>
  <div class="sidebar-logo-container">
    <div class="sidebar-logo-circle" style="background: #ffffff; border-radius: 50%; padding: 3px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15); width: 72px; height: 72px; margin: 0 auto 12px auto; display: flex; align-items: center; justify-content: center; overflow: hidden;">
      <img src="assets/iAdminConnect%20LOGO.png" alt="iAdminConnect Logo" style="width: 100%; height: 100%; object-fit: contain; border-radius: 50%;" onerror="this.src='assets/logo.png'">
    </div>
    <div class="sidebar-brand-name">i-AdminConnect</div>
    <div class="sidebar-brand-desc">Administrative Services and Record Tracking System</div>
  </div>

  <nav class="sidebar-nav">
    <?php if ($role === 'admin'): ?>
      <a href="dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
        <span>Dashboard</span>
      </a>
      <a href="manage_requests.php" class="nav-item <?= in_array($current_page, ['manage_requests.php', 'request_details.php']) ? 'active' : '' ?>">
        <span>Requests</span>
      </a>
      <a href="records.php" class="nav-item <?= $current_page === 'records.php' ? 'active' : '' ?>">
        <span>Records</span>
      </a>
      <a href="grades_management.php" class="nav-item <?= $current_page === 'grades_management.php' ? 'active' : '' ?>">
        <span>Grade Records (View &amp; Print)</span>
      </a>
      <a href="guidance_records.php" class="nav-item <?= $current_page === 'guidance_records.php' ? 'active' : '' ?>" style="display: flex; align-items: center; justify-content: space-between;">
        <span>Guidance Hold List</span>
        <?php if ($active_guidance_holds_count > 0): ?>
          <span style="background: #ef4444; color: white; padding: 2px 7px; border-radius: 10px; font-size: 0.72rem; font-weight: 800;"><?= $active_guidance_holds_count ?></span>
        <?php endif; ?>
      </a>
      <a href="users.php" class="nav-item <?= $current_page === 'users.php' ? 'active' : '' ?>">
        <span>Users</span>
      </a>
      <a href="reports.php" class="nav-item <?= $current_page === 'reports.php' ? 'active' : '' ?>">
        <span>Reports</span>
      </a>
      <a href="audit_logs.php" class="nav-item <?= $current_page === 'audit_logs.php' ? 'active' : '' ?>">
        <span>Audit Logs</span>
      </a>
      <a href="api_docs.php" class="nav-item <?= $current_page === 'api_docs.php' ? 'active' : '' ?>">
        <span>API Integration</span>
      </a>
    <?php elseif ($role === 'registrar'): ?>
      <a href="dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
        <span>View Dashboard</span>
      </a>
      <a href="assigned_requests.php" class="nav-item <?= in_array($current_page, ['assigned_requests.php', 'request_details.php']) ? 'active' : '' ?>">
        <span>View Assigned Request</span>
      </a>
      <a href="grades_management.php" class="nav-item <?= $current_page === 'grades_management.php' ? 'active' : '' ?>">
        <span>Grade Records (View &amp; Print)</span>
      </a>
      <a href="guidance_records.php" class="nav-item <?= $current_page === 'guidance_records.php' ? 'active' : '' ?>" style="display: flex; align-items: center; justify-content: space-between;">
        <span>Guidance Hold List</span>
        <?php if ($active_guidance_holds_count > 0): ?>
          <span style="background: #ef4444; color: white; padding: 2px 7px; border-radius: 10px; font-size: 0.72rem; font-weight: 800;"><?= $active_guidance_holds_count ?></span>
        <?php endif; ?>
      </a>
      <a href="notifications.php" class="nav-item <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
        <span>Notifications</span>
      </a>
    <?php elseif ($role === 'teacher'): ?>
      <a href="dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
        <span>Dashboard</span>
      </a>
      <a href="grades_management.php" class="nav-item <?= $current_page === 'grades_management.php' ? 'active' : '' ?>">
        <span>Grade Encoding &amp; Upload</span>
      </a>
      <a href="submit_request.php" class="nav-item <?= $current_page === 'submit_request.php' ? 'active' : '' ?>">
        <span>Submit Request</span>
      </a>
      <a href="my_requests.php" class="nav-item <?= $current_page === 'my_requests.php' ? 'active' : '' ?>">
        <span>My Requests</span>
      </a>
      <a href="notifications.php" class="nav-item <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
        <span>Notifications</span>
      </a>
    <?php else: ?>
      <a href="dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
        <span>Dashboard</span>
      </a>
      <a href="my_grades.php" class="nav-item <?= $current_page === 'my_grades.php' ? 'active' : '' ?>">
        <span>My Grades (SF9)</span>
      </a>
      <a href="submit_request.php" class="nav-item <?= $current_page === 'submit_request.php' ? 'active' : '' ?>">
        <span>Submit Request</span>
      </a>
      <a href="my_requests.php" class="nav-item <?= $current_page === 'my_requests.php' ? 'active' : '' ?>">
        <span>My Requests</span>
      </a>
      <a href="notifications.php" class="nav-item <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
        <span>Notifications</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <a href="logout.php" class="logout-btn" style="text-decoration: none;">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
        <polyline points="16 17 21 12 16 7"></polyline>
        <line x1="21" y1="12" x2="9" y2="12"></line>
      </svg>
      <span>Logout</span>
    </a>
  </div>
</aside>
