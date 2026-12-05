<?php
$page_title_custom = '<div class="breadcrumb-nav">Dashboard &gt; System Integration</div><h1>API-Based System Integration Explorer</h1><p>Inspect and test live internal JSON APIs, external REST endpoints, and API-Key authentication controls.</p>';
require_once __DIR__ . '/includes/header.php';

if ($user_role !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$sample_ref = $pdo->query("SELECT tracking_number FROM requests ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 'RQ-001';
$sample_lrn = $pdo->query("SELECT lrn FROM student_grades ORDER BY id DESC LIMIT 1")->fetchColumn() ?: '40723170020';
?>

<div class="content-card">
  <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
    <div>
      <h2 class="card-title" style="margin-bottom: 4px;">System Integration Strategy (API-Based)</h2>
      <p style="font-size: 0.88rem; color: #64748b; margin: 0;">
        Live interactive gateway for testing internal REST endpoints, cross-office Guidance/SIS APIs, and external Philippine Holiday &amp; SMTP TLS integrations.
      </p>
    </div>
    <span style="background: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 6px 14px; border-radius: 20px; font-size: 0.8rem; font-weight: 800;">
      🔌 Gateway Active: api.php (X-API-KEY Auth)
    </span>
  </div>

  <!-- Interactive API Tester -->
  <div style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 20px; margin-bottom: 24px;">
    <h3 style="margin: 0 0 12px 0; font-size: 1rem; color: #0f172a;">🧪 Live REST API Integration Tester</h3>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
      <button type="button" class="btn-primary-cta" style="background: #0284c7; padding: 8px 14px; font-size: 0.82rem;" onclick="testApi('api.php?endpoint=health', false)">
        GET health (Public)
      </button>
      <button type="button" class="btn-primary-cta" style="background: #16a34a; padding: 8px 14px; font-size: 0.82rem;" onclick="testApi('api.php?endpoint=request_status&ref=<?= urlencode($sample_ref) ?>', true)">
        GET request_status (with X-API-KEY)
      </button>
      <button type="button" class="btn-primary-cta" style="background: #7c3aed; padding: 8px 14px; font-size: 0.82rem;" onclick="testApi('api.php?endpoint=guidance_clearance&lrn=<?= urlencode($sample_lrn) ?>', true)">
        GET guidance_clearance (with X-API-KEY)
      </button>
      <button type="button" class="btn-primary-cta" style="background: #0d9488; padding: 8px 14px; font-size: 0.82rem;" onclick="testApi('api.php?endpoint=student_grades&lrn=<?= urlencode($sample_lrn) ?>', true)">
        GET student_grades (with X-API-KEY)
      </button>
      <button type="button" class="btn-primary-cta" style="background: #dc2626; padding: 8px 14px; font-size: 0.82rem;" onclick="testApi('api.php?endpoint=student_grades&lrn=<?= urlencode($sample_lrn) ?>', false)">
        🔒 Test Without API Key (401 Guard)
      </button>
      <button type="button" class="btn-primary-cta" style="background: #ea580c; padding: 8px 14px; font-size: 0.82rem;" onclick="testExternalHolidayApi()">
        🌐 External PH Holiday API (date.nager.at)
      </button>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 0.82rem; color: #475569;">
      <div><strong>Endpoint Called:</strong> <code id="apiCalledUrl">Click any test button above...</code></div>
      <div id="apiHttpStatus" style="font-weight: 800;"></div>
    </div>
    <pre id="apiOutputBox" style="background: #0f172a; color: #e2e8f0; padding: 16px; border-radius: 10px; font-size: 0.8rem; line-height: 1.45; overflow-x: auto; max-height: 300px; margin: 0;">{
  "ready": true,
  "hint": "Select an API endpoint button above to inspect live JSON integration output."
}</pre>
  </div>

  <!-- Connected Services Inventory Table -->
  <h3 style="margin: 0 0 12px 0; font-size: 1rem; color: #0f172a;">📡 Integrated API &amp; Service Architecture Map</h3>
  <div class="table-container">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Service / Endpoint</th>
          <th>Protocol &amp; Format</th>
          <th>Auth / Security</th>
          <th>Integration Purpose</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><code>api.php</code> (REST Gateway)</td>
          <td>HTTP GET &bull; JSON</td>
          <td><code>X-API-KEY</code> / Bearer Auth</td>
          <td>Cross-system queries for Document Verification, Guidance Clearance, and SIS Student Grades.</td>
        </tr>
        <tr>
          <td><code>track_api.php</code> &amp; <code>acknowledge_api.php</code></td>
          <td>AJAX Fetch &bull; JSON</td>
          <td>Session Auth &amp; Ownership Guard</td>
          <td>Real-time 4-stage request lifecycle tracking and document release acknowledgment.</td>
        </tr>
        <tr>
          <td><code>keepalive_api.php</code></td>
          <td>AJAX Heartbeat &bull; JSON</td>
          <td>Active Session Verification</td>
          <td>Maintains user session heartbeat alongside the 5-minute inactivity timeout guard.</td>
        </tr>
        <tr>
          <td><code>date.nager.at/api/v3/PublicHolidays/{yr}/PH</code></td>
          <td>External HTTPS REST &bull; JSON</td>
          <td>Client-side Public Holiday Lookup</td>
          <td>Validates Form 137 Pickup Dates against Philippine national holidays &amp; weekends.</td>
        </tr>
        <tr>
          <td><code>includes/mailer.php</code> (Gmail SMTP)</td>
          <td>TCP / STARTTLS (Port 587)</td>
          <td>App Password + TLS Encryption</td>
          <td>Dispatches 6-digit OTP verification codes and real-time pickup/status notification emails.</td>
        </tr>
        <tr>
          <td><code>verify.php</code> &amp; Claim Stub QR</td>
          <td>HTTPS + QR Verification API</td>
          <td>Privacy-Masked Reference Lookup</td>
          <td>Verifies SF10 Claim Stub &amp; document authenticity directly against live database status.</td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<script>
async function testApi(url, includeKey) {
  document.getElementById('apiCalledUrl').innerText = url + (includeKey ? '  [Header: X-API-KEY: TAGSCI_API_2026_INTEGRATION]' : '  [No API Key]');
  const statusEl = document.getElementById('apiHttpStatus');
  const box = document.getElementById('apiOutputBox');
  statusEl.innerText = 'Loading...';
  box.innerText = 'Fetching live JSON response...';

  try {
    const headers = includeKey ? { 'X-API-KEY': 'TAGSCI_API_2026_INTEGRATION' } : {};
    const res = await fetch(url, { headers });
    statusEl.innerHTML = `<span style="color: ${res.ok ? '#15803d' : '#dc2626'};">HTTP ${res.status} ${res.statusText}</span>`;
    const json = await res.json();
    box.innerText = JSON.stringify(json, null, 2);
  } catch (err) {
    statusEl.innerHTML = '<span style="color:#dc2626;">Error</span>';
    box.innerText = String(err);
  }
}

async function testExternalHolidayApi() {
  const yr = new Date().getFullYear();
  const url = `https://date.nager.at/api/v3/PublicHolidays/${yr}/PH`;
  document.getElementById('apiCalledUrl').innerText = url;
  const statusEl = document.getElementById('apiHttpStatus');
  const box = document.getElementById('apiOutputBox');
  statusEl.innerText = 'Loading...';
  box.innerText = 'Connecting to external PH Public Holiday API...';

  try {
    const res = await fetch(url);
    statusEl.innerHTML = `<span style="color: ${res.ok ? '#15803d' : '#dc2626'};">HTTP ${res.status}</span>`;
    const data = await res.json();
    box.innerText = JSON.stringify(data.slice(0, 8), null, 2) + `\n... (${data.length} Philippine public holidays loaded)`;
  } catch (err) {
    statusEl.innerHTML = '<span style="color:#dc2626;">Offline / Blocked</span>';
    box.innerText = String(err);
  }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
