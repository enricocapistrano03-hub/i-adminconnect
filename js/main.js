// ==============================================================================
// i-AdminConnect Main JavaScript Controller (PHP Stack)
// Handles real-time polling (AJAX Fetch), modal controls, and user interactions
// ==============================================================================

let trackerPollTimer = null;
let currentTrackingId = null;

function openTrackerModal(trackingNumber) {
  if (!trackingNumber) {
    console.warn('openTrackerModal called with empty trackingNumber');
    return;
  }
  currentTrackingId = trackingNumber;

  const modal = document.getElementById('tracking-modal');
  const modalBody = document.getElementById('tracking-modal-content');

  // Show immediate loading placeholder
  if (modalBody) {
    modalBody.innerHTML = `
      <div style="text-align: center; padding: 48px 24px;">
        <div style="display: inline-block; width: 44px; height: 44px; border: 4px solid #e2e8f0; border-top-color: #0284c7; border-radius: 50%; animation: tracker-spin 0.8s linear infinite;"></div>
        <p style="margin-top: 18px; color: #1e293b; font-weight: 700; font-size: 1.05rem;">Loading Request Status...</p>
        <p style="color: #64748b; font-size: 0.85rem; margin-top: 4px;">Fetching live tracking details for ${trackingNumber}</p>
      </div>
      <style>@keyframes tracker-spin { to { transform: rotate(360deg); } }</style>
    `;
  }

  // Ensure modal is shown and fully opaque
  if (modal) {
    modal.classList.add('active');
    modal.style.display = 'flex';
    modal.style.opacity = '1';
    modal.style.pointerEvents = 'auto';
  }

  // Initial fetch
  fetchAndRenderTracker(trackingNumber);

  // Live polling every 4 seconds as specified in Architecture Slide 5
  if (trackerPollTimer) clearInterval(trackerPollTimer);
  trackerPollTimer = setInterval(() => {
    if (currentTrackingId) {
      fetchAndRenderTracker(currentTrackingId);
    }
  }, 4000);
}

function closeTrackerModal() {
  const modal = document.getElementById('tracking-modal');
  if (modal) {
    modal.classList.remove('active');
    modal.style.display = 'none';
    modal.style.opacity = '0';
    modal.style.pointerEvents = 'none';
  }

  if (trackerPollTimer) {
    clearInterval(trackerPollTimer);
    trackerPollTimer = null;
  }
  currentTrackingId = null;
}

function fetchAndRenderTracker(trackingNumber) {
  fetch('track_api.php?tracking_number=' + encodeURIComponent(trackingNumber))
    .then(res => res.json())
    .then(data => {
      if (data.error) {
        const modalBody = document.getElementById('tracking-modal-content');
        if (modalBody) {
          modalBody.innerHTML = `
            <div style="text-align: center; padding: 36px 20px;">
              <div style="font-size: 2.5rem; margin-bottom: 12px;">⚠️</div>
              <h3 style="font-size: 1.15rem; color: #0f172a; margin-bottom: 6px;">Request Not Found</h3>
              <p style="color: #64748b; font-size: 0.88rem; margin-bottom: 20px;">Could not retrieve tracking details for <strong>${trackingNumber}</strong>.</p>
              <button class="btn-primary-cta" onclick="closeTrackerModal()" style="padding: 8px 22px;">Close</button>
            </div>
          `;
        }
        return;
      }
      renderTrackerContent(data);
    })
    .catch(err => {
      console.error('Tracker fetch error:', err);
      const modalBody = document.getElementById('tracking-modal-content');
      if (modalBody) {
        modalBody.innerHTML = `
          <div style="text-align: center; padding: 36px 20px;">
            <div style="font-size: 2.5rem; margin-bottom: 12px;">⚠️</div>
            <h3 style="font-size: 1.15rem; color: #0f172a; margin-bottom: 6px;">Connection Error</h3>
            <p style="color: #64748b; font-size: 0.88rem; margin-bottom: 20px;">Unable to connect to the tracking server. Please check your connection and try again.</p>
            <button class="btn-primary-cta" onclick="closeTrackerModal()" style="padding: 8px 22px;">Close</button>
          </div>
        `;
      }
    });
}

function renderTrackerContent(req) {
  const modalBody = document.getElementById('tracking-modal-content');
  if (!modalBody) return;

  const statusClass = req.status.toLowerCase().replace(/\s+/g, '-');
  const isRejected = (req.status === 'Rejected' || req.isRejected);
  const isRevision = (req.status === 'Returned for Revision' || req.isRevision);

  let steps = [];
  if (isRejected) {
    steps = [
      { num: 1, title: 'Submitted', time: req.stage1 || '—', state: 'completed' },
      { num: 2, title: 'Processing', time: req.stage2 || req.stage1 || '—', state: 'completed' },
      { num: 3, title: 'Rejected', time: req.lastUpdate || req.stage2 || '—', state: 'rejected' }
    ];
  } else if (isRevision) {
    steps = [
      { num: 1, title: 'Submitted', time: req.stage1 || '—', state: 'completed' },
      { num: 2, title: 'Needs Revision', time: req.lastUpdate || req.stage2 || '—', state: 'revision' }
    ];
  } else {
    steps = [
      { num: 1, title: 'Submitted', time: req.stage1 || '—' },
      { num: 2, title: 'Processing', time: req.stage2 || '—' },
      { num: 3, title: 'Ready for Release', time: req.stage3 || '—' },
      { num: 4, title: 'Completed', time: req.stage4 || '—' }
    ];
  }

  let stepperHtml = '';
  steps.forEach(step => {
    let stateClass = step.state || '';
    let iconOrNum = step.num;

    if (step.state === 'rejected') {
      stateClass = 'rejected';
      iconOrNum = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>`;
    } else if (step.state === 'revision') {
      stateClass = 'revision';
      iconOrNum = `<span style="font-size: 1rem;">⚠️</span>`;
    } else if (step.state === 'completed' || step.num < req.currentStage || (step.num === 4 && req.currentStage === 4)) {
      stateClass = 'completed';
      iconOrNum = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>`;
    } else if (step.num === req.currentStage) {
      stateClass = 'current';
    }

    stepperHtml += `
      <div class="step-node ${stateClass}">
        <div class="step-circle">${iconOrNum}</div>
        <div class="step-title">${step.title}</div>
        <div class="step-date">${step.time !== '—' ? step.time : '—'}</div>
      </div>
    `;
  });

  let trackFillStyle = `width: ${Math.max(0, (req.percent - 25) * 1.33)}%;`;
  let progressFillStyle = `width: ${req.percent}%;`;
  let progressIcon = '📦';
  let progressText = `${req.percent}%`;

  if (isRejected) {
    trackFillStyle = 'width: 100%; background: #ef4444;';
    progressFillStyle = 'width: 100%; background: #ef4444;';
    progressIcon = '❌';
    progressText = 'Closed (Rejected)';
  } else if (isRevision) {
    trackFillStyle = 'width: 50%; background: #f59e0b;';
    progressFillStyle = 'width: 50%; background: #f59e0b;';
    progressIcon = '⚠️';
    progressText = 'Action Required';
  }

  modalBody.innerHTML = `
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
      <div>
        <h2 style="font-size: 1.35rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px; margin: 0;">
          <span style="color: #0284c7;">📊</span> Request Tracking
        </h2>
        <p style="font-size: 0.85rem; color: #64748b; margin-top: 4px; margin-bottom: 0;">Monitor the real-time status of your administrative request.</p>
      </div>
      <button class="modal-close-btn" onclick="closeTrackerModal()">&times;</button>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding: 12px 16px; background: #f8fafc; border-radius: 12px;">
      <span style="font-weight: 700; font-size: 1.05rem; color: #1e293b;">
        ${req.id} <span style="font-weight: 500; color: #475569;">${req.requestType}</span>
      </span>
      <span class="badge-status ${statusClass}">${req.status}</span>
    </div>

    <div class="stepper-container">
      <div class="stepper-track-bg"></div>
      <div class="stepper-track-fill" style="${trackFillStyle}"></div>
      ${stepperHtml}
    </div>

    <div class="progress-container">
      <div style="font-size: 1rem;">${progressIcon}</div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="${progressFillStyle}"></div>
      </div>
      <div class="progress-percentage" style="${isRejected ? 'color: #dc2626; font-weight: 800;' : ''}">${progressText}</div>
    </div>

    ${isRejected ? `
      <div style="margin-bottom: 15px; padding: 12px 16px; background: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 10px; color: #991b1b; font-size: 0.88rem; line-height: 1.45;">
        <strong>❌ Request Rejected:</strong> This document request was declined by the Registrar's Office. Reason: <em>${req.remarks || 'Incomplete requirements'}</em>.
      </div>
    ` : ''}

    <div class="tracking-info-box">
      <div style="display: flex; align-items: center; gap: 6px; font-size: 0.82rem; color: #64748b; margin-bottom: 6px;">
        <span>🕒</span> <strong>Last update:</strong> ${req.lastUpdate || req.stage4 || req.stage3 || req.stage2 || req.stage1 || 'Recent'}
      </div>
      <div style="font-size: 0.92rem; color: #0f172a; line-height: 1.45;">
        <strong>🚩 Status:</strong> <span class="badge-status ${statusClass}" style="padding: 2px 10px; font-size: 0.75rem;">${req.status}</span> — ${req.remarks}
      </div>
      ${(req.attachedFiles && req.attachedFiles.length > 0) ? `
        <div style="margin-top: 10px; padding-top: 8px; border-top: 1px dashed #e2e8f0; font-size: 0.82rem; color: #475569;">
          <div style="font-weight: 700; margin-bottom: 6px; color: #1e293b;">📎 Attached Supporting Document(s) (${req.attachedFiles.length}):</div>
          <div style="display: flex; flex-direction: column; gap: 6px;">
            ${req.attachedFiles.map(f => `
              <div style="display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border: 1px solid #e2e8f0; padding: 5px 10px; border-radius: 6px;">
                <span>📄 <strong>${f.name}</strong> <span style="color: #64748b;">(${f.size})</span></span>
                <a href="view_file.php?ref=${encodeURIComponent(req.id)}&file=${encodeURIComponent(f.file || f.name)}" target="_blank" class="attachment-preview-btn" style="text-decoration: none; padding: 2px 10px; font-size: 0.78rem;">View ↗</a>
              </div>
            `).join('')}
          </div>
        </div>
      ` : (req.attachedFile ? `
        <div style="margin-top: 10px; padding-top: 8px; border-top: 1px dashed #e2e8f0; font-size: 0.82rem; color: #475569; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
          <div>📎 <strong>Attached:</strong> ${req.attachedFile} (${req.fileSize})</div>
          <a href="view_file.php?ref=${encodeURIComponent(req.id)}" target="_blank" class="attachment-preview-btn" style="text-decoration: none;">
            View Document ↗
          </a>
        </div>
      ` : '')}
    </div>

    ${req.pickupDate ? `
      <div style="margin-top: 15px; padding: 14px 18px; background: linear-gradient(135deg, #eff6ff 0%, #e0e7ff 100%); border: 2px solid #3b82f6; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.1);">
        <div>
          <div style="font-size: 0.76rem; font-weight: 800; text-transform: uppercase; color: #2563eb; letter-spacing: 0.5px;">📅 Scheduled Pickup Date:</div>
          <div style="font-size: 1.15rem; font-weight: 900; color: #1e3a8a; margin-top: 2px;">
            ${req.pickupDate} <span style="font-size: 0.88rem; font-weight: 600; color: #3b82f6;">(${req.pickupDay || ''})</span>
          </div>
          <div style="font-size: 0.8rem; color: #1e40af; margin-top: 3px;">
            ${req.requesterRole === 'teacher'
              ? '📍 Admin Office &bull; Campus Hours (7:00 AM &ndash; 4:00 PM) &bull; Present your Ready for Release email notification upon claiming'
              : '📍 Office of the Registrar &bull; Campus Hours (7:00 AM &ndash; 4:00 PM) &bull; Present your SF10/Form 137 Claim Stub upon claiming'}
          </div>
          <div style="font-size: 0.78rem; color: #b45309; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 6px 10px; margin-top: 6px; font-weight: 600; line-height: 1.4;">
            <strong>Note: PLEASE OBSERVE PROPER DRESS CODE</strong><br>
            No ID, No Entry. Strictly no sleeveless tops, shorts, ripped jeans, or slippers inside the campus.
          </div>
        </div>
        ${req.requesterRole !== 'teacher' ? `
          <a href="claim_slip.php?ref=${encodeURIComponent(req.id)}" target="_blank" class="btn-primary-cta" style="background: #1d4ed8; padding: 9px 18px; font-size: 0.86rem; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 6px rgba(29, 78, 216, 0.25);">
            <span>🎫</span> <span>View Claim Stub ↗</span>
          </a>
        ` : ''}
      </div>
    ` : ((req.requestCode === 'F137') ? `
      <div style="margin-top: 12px; text-align: right;">
        <a href="claim_slip.php?ref=${encodeURIComponent(req.id)}" target="_blank" style="font-size: 0.84rem; font-weight: 700; color: #4338ca; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
          <span>🎫</span> <span>View SF10 Claim Stub (View-Only) ↗</span>
        </a>
      </div>
    ` : (!isRejected ? `
      <div style="margin-top: 12px; text-align: right;">
        <a href="document_preview.php?ref=${encodeURIComponent(req.id)}" target="_blank" style="font-size: 0.84rem; font-weight: 700; color: #0284c7; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
          <span>📄</span> <span>View Digital Draft Preview (View-Only) ↗</span>
        </a>
      </div>
    ` : ''))}

    ${(req.canEdit || req.status === 'Returned for Revision') ? `
      <div id="revision-container" style="margin-top: 15px; padding: 14px 16px; background: #fffbeb; border: 1.5px solid #f59e0b; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="flex: 1; min-width: 240px;">
          <div style="font-weight: 800; color: #b45309; font-size: 0.95rem; display: flex; align-items: center; gap: 6px;">
            <span>⚠️</span> Action Required: Revision Requested
          </div>
          <div style="font-size: 0.84rem; color: #78350f; margin-top: 4px; line-height: 1.45;">
            <strong>Instructions:</strong> ${req.remarks}
          </div>
        </div>
        <a href="edit_request.php?ref=${encodeURIComponent(req.id)}" class="btn-primary-cta" style="background: #d97706; padding: 9px 18px; font-size: 0.88rem; font-weight: 700; text-decoration: none; color: white; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 4px rgba(217,119,6,0.25);">
          ✏️ Edit & Re-upload Document
        </a>
      </div>
    ` : ''}

    ${req.canAcknowledge ? `
      <div id="ack-container" style="margin-top: 15px; padding: 14px 16px; background: #ecfdf5; border: 1px solid #6ee7b7; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div>
          <div style="font-weight: 700; color: #065f46; font-size: 0.95rem;">🎉 Document Ready for Release!</div>
          <div style="font-size: 0.8rem; color: #047857; margin-top: 2px;">Have you received this document? Confirm receipt to complete this transaction.</div>
        </div>
        <button type="button" class="btn-primary-cta" style="background: #059669; padding: 8px 18px; font-size: 0.88rem; font-weight: 700; cursor: pointer; border: none; border-radius: 8px; color: white;" onclick="acknowledgeReceipt('${req.id}')">
          ✔ Mark as Received &amp; Complete
        </button>
      </div>
    ` : ''}

    ${(req.status === 'Completed' || req.status === 'Released' || req.isCompleted) ? `
      <div style="margin-top: 15px; padding: 12px 16px; background: #ecfdf5; border: 1.5px solid #86efac; border-radius: 12px; color: #166534; font-size: 0.9rem; font-weight: 700; display: flex; align-items: center; gap: 10px; box-shadow: 0 2px 8px rgba(22, 163, 74, 0.08);">
        <span style="font-size: 1.25rem;">🎉</span>
        <div>
          <div>Transaction Completed &amp; Document Released</div>
          <div style="font-size: 0.78rem; font-weight: 500; color: #15803d; margin-top: 2px;">This transaction is complete and the document has been claimed.</div>
        </div>
      </div>
    ` : ''}
  `;
}

function acknowledgeReceipt(trackingId) {
  if (!confirm('Have you received your document? Click OK to complete and mark this request as received.')) {
    return;
  }

  fetch('acknowledge_api.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'tracking_number=' + encodeURIComponent(trackingId)
  })
  .then(res => res.json())
  .then(data => {
    if (data.error) {
      alert(data.error);
    } else {
      fetchAndRenderTracker(trackingId);
      setTimeout(() => {
        window.location.reload();
      }, 1500);
    }
  })
  .catch(err => {
    console.error('Acknowledge error:', err);
    alert('An error occurred while acknowledging receipt. Please try again.');
  });
}

// Close modal on escape or background click
window.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeTrackerModal();
});

document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('tracking-modal');
  if (modal) {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeTrackerModal();
    });
  }

  // Mobile Sidebar Drawer Navigation
  const menuBtn = document.getElementById('mobileMenuBtn');
  const closeBtn = document.getElementById('sidebarCloseBtn');
  const backdrop = document.getElementById('sidebarBackdrop');
  const sidebar = document.getElementById('appSidebar');

  function openSidebar() {
    if (sidebar) sidebar.classList.add('mobile-open');
    if (backdrop) backdrop.classList.add('active');
    document.body.style.overflow = 'hidden';
  }

  function closeSidebar() {
    if (sidebar) sidebar.classList.remove('mobile-open');
    if (backdrop) backdrop.classList.remove('active');
    document.body.style.overflow = '';
  }

  if (menuBtn) menuBtn.addEventListener('click', openSidebar);
  if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
  if (backdrop) backdrop.addEventListener('click', closeSidebar);

  // ============================================================================
  // 5-Minute Session Inactivity Timeout Guard
  // Shows warning dialog at 3 minutes (2-minute countdown), then logs out at 5
  // ============================================================================
  (function initSessionTimeoutGuard() {
    const WARN_AFTER_MS = 3 * 60 * 1000;        // 3 minutes idle -> show warning modal
    const COUNTDOWN_SECONDS = 2 * 60;            // 120 seconds countdown
    const KEEPALIVE_INTERVAL_MS = 1 * 60 * 1000; // Ping server every 1 min while actively using

    const modal = document.getElementById('session-timeout-modal');
    const timerDisplay = document.getElementById('session-countdown-timer');
    const stayBtn = document.getElementById('btn-stay-logged-in');

    if (!modal) return; // Exit if not in an authenticated view

    let lastActivityTime = Date.now();
    let lastKeepaliveTime = Date.now();
    let warningActive = false;
    let countdownInterval = null;
    let secondsLeft = COUNTDOWN_SECONDS;

    function pingKeepalive() {
      lastKeepaliveTime = Date.now();
      fetch('keepalive_api.php', { method: 'POST', cache: 'no-store' })
        .then(res => {
          if (!res.ok) {
            window.location.href = 'logout.php?timeout=1';
          }
        })
        .catch(() => {});
    }

    function recordActivity() {
      if (warningActive) return; // If warning modal is open, user must explicitly click Stay Logged In
      lastActivityTime = Date.now();

      // Periodically refresh server session timestamp while user is actively working
      if (Date.now() - lastKeepaliveTime > KEEPALIVE_INTERVAL_MS) {
        pingKeepalive();
      }
    }

    // Monitor common user interactions
    const activityEvents = ['mousedown', 'keydown', 'scroll', 'touchstart'];
    activityEvents.forEach(evt => {
      window.addEventListener(evt, recordActivity, { passive: true });
    });

    function showWarningModal() {
      warningActive = true;
      secondsLeft = COUNTDOWN_SECONDS;
      updateDisplay();

      modal.classList.add('active');
      modal.style.display = 'flex';
      modal.style.opacity = '1';
      modal.style.pointerEvents = 'auto';

      if (countdownInterval) clearInterval(countdownInterval);
      countdownInterval = setInterval(() => {
        secondsLeft--;
        updateDisplay();

        if (secondsLeft <= 0) {
          clearInterval(countdownInterval);
          window.location.href = 'logout.php?timeout=1';
        }
      }, 1000);
    }

    function dismissWarningModal() {
      warningActive = false;
      if (countdownInterval) {
        clearInterval(countdownInterval);
        countdownInterval = null;
      }

      modal.classList.remove('active');
      modal.style.display = 'none';
      modal.style.opacity = '0';
      modal.style.pointerEvents = 'none';

      lastActivityTime = Date.now();
      pingKeepalive();
    }

    function updateDisplay() {
      if (!timerDisplay) return;
      const mins = Math.floor(Math.max(0, secondsLeft) / 60);
      const secs = Math.max(0, secondsLeft) % 60;
      timerDisplay.textContent = 
        String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    if (stayBtn) {
      stayBtn.addEventListener('click', dismissWarningModal);
    }

    // Idle checker interval (checks every 1 second)
    setInterval(() => {
      if (warningActive) return;
      const idleTime = Date.now() - lastActivityTime;
      if (idleTime >= WARN_AFTER_MS) {
        showWarningModal();
      }
    }, 1000);
  })();
});
