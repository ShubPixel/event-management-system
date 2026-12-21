const navToggle = document.querySelector('.nav-toggle');
const primaryNav = document.querySelector('.main-nav');

// Limit casual saving of artwork, without interfering with passes or form controls.
const artwork = '.lp-hero-media, .lp-thumb, .event-card-media, .detail-cover, .brand-eye, .lp-note svg';
for (const type of ['dragstart', 'contextmenu']) {
  document.addEventListener(type, event => {
    if (event.target instanceof Element && event.target.closest(artwork)) {
      event.preventDefault();
    }
  });
}

const setNavOpen = open => {
  if (!navToggle || !primaryNav) return;
  primaryNav.classList.toggle('open', open);
  document.body.classList.toggle('nav-open', open);
  navToggle.setAttribute('aria-expanded', String(open));
};

if (navToggle && primaryNav) {
  navToggle.addEventListener('click', event => {
    event.stopPropagation();
    setNavOpen(!document.body.classList.contains('nav-open'));
  });

  primaryNav.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => setNavOpen(false));
  });

  document.addEventListener('click', event => {
    if (!document.body.classList.contains('nav-open')) return;
    if (!(event.target instanceof Element)) return;
    if (event.target.closest('.main-nav') || event.target.closest('.nav-toggle')) return;
    setNavOpen(false);
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && document.body.classList.contains('nav-open')) {
      setNavOpen(false);
      navToggle.focus();
    }
  });
}

document.querySelectorAll('.flash button').forEach(button => {
  button.addEventListener('click', () => button.parentElement.remove());
});

// Scroll-in motion: applied only on public pages, with a gentle stagger.
const revealTargets = [];
if (document.body.classList.contains('public-shell')) {
  const revealGroups = [
    ['.discovery-hero .hero-kicker, .discovery-hero h1, .discovery-hero > p, .discovery-hero .community-illustration, .discovery-hero .discovery-search, .discovery-hero .hero-notes', 90],
    ['.section-heading', 0],
    ['.event-grid > .event-card', 70],
    ['.category-grid > .category-tile', 45],
    ['.feature-grid > article', 85],
    ['.page-head > *', 70],
    ['.toolbar', 0],
    ['.detail-copy > *, .booking-card', 60]
  ];
  revealGroups.forEach(([selector, step]) => {
    document.querySelectorAll(selector).forEach((element, index) => {
      element.classList.add('reveal');
      element.style.setProperty('--reveal-delay', `${Math.min(index, 5) * step}ms`);
      revealTargets.push(element);
    });
  });
}
document.querySelectorAll('.reveal').forEach(element => {
  if (!revealTargets.includes(element)) revealTargets.push(element);
});

try {
  if ('IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        revealObserver.unobserve(entry.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    revealTargets.forEach(element => revealObserver.observe(element));
  } else {
    revealTargets.forEach(element => element.classList.add('is-visible'));
  }
} catch {
  revealTargets.forEach(element => element.classList.add('is-visible'));
}

const dialog = document.querySelector('.confirm-dialog');
let pendingForm = null;
document.querySelectorAll('[data-confirm-form]').forEach(button => {
  button.addEventListener('click', () => {
    pendingForm = document.getElementById(button.dataset.confirmForm);
    dialog?.showModal();
  });
});
dialog?.addEventListener('close', () => {
  if (dialog.returnValue === 'confirm' && pendingForm) pendingForm.submit();
  pendingForm = null;
});

document.querySelectorAll('[data-toggle-password]').forEach(button => {
  button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) return;
    const revealing = input.type === 'password';
    input.type = revealing ? 'text' : 'password';
    button.textContent = revealing ? 'Hide' : 'Show';
  });
});

const getLiveState = (startValue, endValue) => {
  const now = Date.now();
  const start = new Date(startValue).getTime();
  const end = new Date(endValue).getTime();
  if (now < start) return 'upcoming';
  if (now < end) return 'ongoing';
  return 'completed';
};

const liveLabels = { upcoming: 'Upcoming', ongoing: 'Ongoing', completed: 'Completed' };

const updateLiveExperience = () => {
  document.querySelectorAll('[data-live-status]').forEach(element => {
    if (element.classList.contains('status-pending') || element.classList.contains('status-completed')) return;
    const state = getLiveState(element.dataset.start, element.dataset.end);
    element.classList.remove('status-upcoming', 'status-ongoing', 'status-completed');
    element.classList.add('status-' + state);
    element.textContent = liveLabels[state];

    const timeline = element.parentElement?.querySelector('.live-timeline');
    if (timeline) {
      [...timeline.children].forEach((step, index) => {
        const stepState = ['upcoming', 'ongoing', 'completed'][index];
        step.classList.toggle('active', stepState === state);
      });
    }
  });

  document.querySelectorAll('[data-live-countdown]').forEach(element => {
    const pageStatus = document.querySelector('[data-live-status]');
    if (pageStatus?.classList.contains('status-completed')) {
      element.textContent = 'Event complete';
      return;
    }
    const state = getLiveState(element.dataset.start, element.dataset.end);
    if (state === 'completed') {
      element.textContent = 'Event complete';
      return;
    }
    const target = new Date(state === 'upcoming' ? element.dataset.start : element.dataset.end).getTime();
    const distance = Math.max(0, target - Date.now());
    const days = Math.floor(distance / 86400000);
    const hours = Math.floor((distance % 86400000) / 3600000);
    const minutes = Math.floor((distance % 3600000) / 60000);
    const prefix = state === 'upcoming' ? 'Starts in ' : 'Ends in ';
    element.textContent = prefix + (days ? days + 'd ' : '') + hours + 'h ' + minutes + 'm';
  });

  document.querySelectorAll('[data-feedback-redirect]').forEach(element => {
    const statusElement = document.querySelector('[data-live-status]');
    if (!statusElement) return;
    const current = getLiveState(statusElement.dataset.start, statusElement.dataset.end);
    const previous = element.dataset.previousLiveState || current;
    element.dataset.previousLiveState = current;
    if (previous === 'ongoing' && current === 'completed') {
      setTimeout(() => {
        window.location.href = element.dataset.feedbackRedirect;
      }, 1200);
    }
  });
};

updateLiveExperience();
setInterval(updateLiveExperience, 5000);

const imageInput = document.querySelector('[data-image-input]');
const imagePreview = document.querySelector('[data-image-preview]');
const fileDrop = imageInput?.closest('.file-drop');

const previewImage = file => {
  if (!file || !file.type.startsWith('image/') || !imagePreview) return;
  const objectUrl = URL.createObjectURL(file);
  imagePreview.innerHTML = '';
  const image = document.createElement('img');
  image.src = objectUrl;
  image.alt = 'Selected event image preview';
  image.onload = () => URL.revokeObjectURL(objectUrl);
  imagePreview.appendChild(image);
};

imageInput?.addEventListener('change', () => previewImage(imageInput.files?.[0]));
fileDrop?.addEventListener('dragover', event => {
  event.preventDefault();
  fileDrop.classList.add('dragging');
});
fileDrop?.addEventListener('dragleave', () => fileDrop.classList.remove('dragging'));
fileDrop?.addEventListener('drop', event => {
  event.preventDefault();
  fileDrop.classList.remove('dragging');
  const file = event.dataTransfer?.files?.[0];
  if (!file || !imageInput) return;
  const transfer = new DataTransfer();
  transfer.items.add(file);
  imageInput.files = transfer.files;
  previewImage(file);
});

const liveEventSurface = document.querySelector('[data-event-status-url]');
let lastRemoteState = document.querySelector('[data-live-status]')?.classList.contains('status-completed')
  ? 'completed'
  : null;

const pollEventStatus = async () => {
  if (!liveEventSurface || document.hidden) return;
  try {
    const response = await fetch(liveEventSurface.dataset.eventStatusUrl, {
      headers: { Accept: 'application/json' },
      cache: 'no-store'
    });
    if (!response.ok) return;
    const event = await response.json();
    const status = liveEventSurface.querySelector('[data-live-status]');
    if (status && event.state) {
      status.classList.remove('status-pending', 'status-upcoming', 'status-ongoing', 'status-completed');
      status.classList.add('status-' + event.state);
      status.textContent = event.label;
      const timeline = liveEventSurface.querySelector('.live-timeline');
      [...(timeline?.children || [])].forEach((step, index) => {
        step.classList.toggle('active', ['upcoming', 'ongoing', 'completed'][index] === event.state);
      });
    }
    const justCompleted = lastRemoteState !== 'completed' && event.state === 'completed';
    lastRemoteState = event.state;
    if (event.feedback_url && (justCompleted || event.feedback_open)) {
      window.location.href = event.feedback_url;
    }
  } catch {
    // The PHP-rendered status remains available if a background refresh fails.
  }
};

if (liveEventSurface) {
  pollEventStatus();
  setInterval(pollEventStatus, 5000);
}

const feedbackWatcher = document.querySelector('[data-feedback-check-url]');

const pollAvailableFeedback = async () => {
  if (!feedbackWatcher || document.hidden) return;
  try {
    const response = await fetch(feedbackWatcher.dataset.feedbackCheckUrl, {
      headers: { Accept: 'application/json' },
      cache: 'no-store'
    });
    if (!response.ok) return;
    const result = await response.json();
    if (result.feedback_url) window.location.href = result.feedback_url;
  } catch {
    // Keep the current page usable if the background check is unavailable.
  }
};

if (feedbackWatcher) {
  pollAvailableFeedback();
  setInterval(pollAvailableFeedback, 5000);
}

document.querySelectorAll("[data-print]").forEach(button => button.addEventListener("click", () => window.print()));

// Admin camera and image scanning.
(() => {
  const form = document.querySelector('#scan-form');
  if (!form) return; // Scanner controls are present only on the admin check-in page.
  const message = document.querySelector('#scan-message');
  const start = document.querySelector('#start-camera');
  const stop = document.querySelector('#stop-camera');
  let scanner, active = false, busy = false;
  const hasEvent = () => {
    if (document.querySelector('#scan-event').value) return true;
    message.textContent = 'Choose an event first.';
    document.querySelector('#scan-event').focus();
    return false;
  };
  const end = async () => {
    if (active) { await scanner.stop(); active = false; }
    stop.hidden = true; start.hidden = false;
  };
  const found = async value => {
    if (busy) return;
    busy = true;
    document.querySelector('#scan-code').value = value;
    message.textContent = 'Pass scanned. Verifying…';
    try { await end(); } catch { /* Continue with the scanned result. */ }
    form.requestSubmit();
  };
  start.addEventListener('click', async () => {
    if (!hasEvent() || active) return;
    if (!window.isSecureContext || !navigator.mediaDevices) {
      message.textContent = 'Camera access needs HTTPS or localhost. Use Scan an image or enter the pass code.';
      return;
    }
    try {
      scanner ||= new Html5Qrcode('qr-reader');
      await scanner.start({ facingMode: 'environment' }, { fps: 8, qrbox: { width: 220, height: 220 } }, found);
      active = true; start.hidden = true; stop.hidden = false;
      message.textContent = 'Hold the QR code inside the frame.';
    } catch { message.textContent = 'Camera unavailable. Allow camera access, scan an image, or enter the code.'; }
  });
  stop.addEventListener('click', () => end().catch(() => { message.textContent = 'Reload this page to reset the camera.'; }));
  document.querySelector('#scan-file').addEventListener('change', async event => {
    const file = event.target.files[0];
    if (!file || !hasEvent()) return;
    try {
      await end();
      scanner ||= new Html5Qrcode('qr-reader');
      const result = await scanner.scanFile(file, true);
      await found(result);
    } catch { busy = false; message.textContent = 'No readable QR found. Try a clear image or enter the printed code.'; }
    event.target.value = '';
  });
})();
// Interactive feedback stars.
(() => {

  const ratingText =
    document.querySelector('#rating-text');

  const ratings = [
    ...document.querySelectorAll(
      '.rating-field input[name="rating"]'
    )
  ];

  if (!ratingText || !ratings.length) return;


  const labels = {

    1: '1 star — Needs improvement',

    2: '2 stars — Could be better',

    3: '3 stars — Good',

    4: '4 stars — Very good',

    5: '5 stars — Excellent'

  };


  const update = value => {

    ratingText.textContent =
      labels[value] ||
      'Select a star to rate the event.';

  };


  ratings.forEach(input => {

    input.addEventListener(
      'change',
      () => update(input.value)
    );

  });


  const selected =
    ratings.find(input => input.checked);


  if (selected) {
    update(selected.value);
  }

})();

// One native input preserves mobile autofill, keyboard editing and screen reader support.
function setupEmailCode(form) {
  const row = form.querySelector('.otp-inputs');
  if (!row || row.classList.contains('is-enhanced')) return;
  const input = row.querySelector('input');
  const error = form.querySelector('#otp-error');
  const cells = Array.from({length: 6}, (_, i) => {
    const cell = document.createElement('span');
    cell.setAttribute('aria-hidden', 'true');
    cell.style.setProperty('--i', i);
    row.append(cell);
    return cell;
  });
  row.classList.add('is-enhanced');
  const paint = () => {
    const cursor = Math.min(input.selectionStart, 5);
    cells.forEach((cell, i) => {
      cell.textContent = input.value[i] || '';
      cell.classList.toggle('active', cursor === i);
    });
  };
  input.addEventListener('input', () => {
    if (/\D/.test(input.value)) input.value = input.value.replace(/\D/g, '');
    row.classList.remove('is-error');
    input.removeAttribute('aria-invalid');
    error.textContent = '';
    paint();
  });
  input.addEventListener('paste', event => {
    if (input.readOnly) return;
    const digits = event.clipboardData?.getData('text').replace(/\D/g, '');
    if (!digits) return;
    event.preventDefault();
    input.value = digits.slice(0, 6);
    input.dispatchEvent(new Event('input'));
  });
  input.addEventListener('click', event => {
    if (!event.detail) return;
    const index = cells.findIndex(cell => cell.getBoundingClientRect().right >= event.clientX);
    const pos = index < 0 ? input.value.length : Math.min(index, input.value.length);
    input.setSelectionRange(pos, pos + 1);
    paint();
  });
  ['focus', 'keyup', 'select', 'selectionchange'].forEach(type => input.addEventListener(type, paint));
  paint();
  if (error.textContent) rejectEmailCode(form, error.textContent);
}

function rejectEmailCode(form, message) {
  const row = form.querySelector('.otp-inputs');
  const input = row.querySelector('input');
  form.querySelector('#otp-error').textContent = message;
  input.setAttribute('aria-invalid', 'true');
  row.classList.remove('is-error');
  void row.offsetWidth;
  row.classList.add('is-error');
  input.focus();
  input.select();
}

function stampEmailCode(form) {
  const button = form.querySelector('[data-otp-submit]');
  button.classList.add('otp-verified');
  const stamp = document.createElement('span');
  stamp.setAttribute('role', 'status');
  stamp.textContent = '✓ Verified';
  button.replaceChildren(stamp);
  return new Promise(resolve => setTimeout(resolve, matchMedia('(prefers-reduced-motion: reduce)').matches ? 250 : 950));
}

(() => {
  const form = document.querySelector('[data-otp-form]');
  if (!form) return;
  setupEmailCode(form);
  const input = form.querySelector('[name=otp]');
  const submit = form.querySelector('[data-otp-submit]');
  const resend = document.querySelector('[data-resend-button]');
  if (window.fetch) form.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = input.readOnly = true;
    if (resend) resend.disabled = true;
    submit.textContent = 'Verifying…';
    try {
      const response = await fetch(location.href, {
        method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}
      });
      if (!response.ok || response.redirected) throw new Error();
      const result = await response.json();
      if (result.verified === true) {
        await stampEmailCode(form);
        location.replace('?step=password');
        return;
      }
      rejectEmailCode(form, result.error);
    } catch {
      form.querySelector('#otp-error').textContent = 'Could not confirm the code. Refresh the page to check your progress.';
    }
    submit.textContent = 'Verify code';
    submit.disabled = input.readOnly = false;
    if (resend) resend.disabled = Number(resend.dataset.resendAt) * 1000 > Date.now();
  });

  const timer = form.querySelector('[data-otp-timer]');
  const expiresAt = Number(form.dataset.expiresAt || 0) * 1000;
  if (timer && expiresAt) {
    const tick = () => {
      const remaining = Math.max(0, expiresAt - Date.now());
      const minutes = Math.floor(remaining / 60000);
      const seconds = Math.floor((remaining % 60000) / 1000);
      timer.textContent = remaining > 0
        ? `${minutes}:${String(seconds).padStart(2, '0')}`
        : 'expired';
      if (remaining <= 0) {
        timer.closest('.otp-hint')?.classList.add('is-expired');
        window.clearInterval(interval);
      }
    };
    const interval = window.setInterval(tick, 1000);
    tick();
  }
})();

// Resend cooldown so the button communicates when another code is available.
(() => {
  const button = document.querySelector('[data-resend-button]');
  if (!button) return;

  const availableAt = Number(button.dataset.resendAt || 0) * 1000;
  const update = () => {
    const remaining = Math.ceil((availableAt - Date.now()) / 1000);
    if (remaining > 0) {
      button.disabled = true;
      button.textContent = `Resend code in ${remaining}s`;
    } else {
      button.disabled = !!document.querySelector('[data-otp-form] [data-otp-submit]:disabled');
      button.textContent = 'Resend code';
    }
    return remaining;
  };

  update();
  if (availableAt > Date.now()) {
    const interval = window.setInterval(() => {
      if (update() <= 0) window.clearInterval(interval);
    }, 1000);
  }
})();



// Gentle password strength hint on the final reset step.
(() => {
  const input = document.querySelector('[data-strength-input]');
  const meter = document.querySelector('[data-strength]');
  if (!input || !meter) return;

  const bar = meter.querySelector('i');
  const label = meter.querySelector('.strength-label');
  const labels = ['Use 8+ characters', 'Weak', 'Fair', 'Good', 'Strong'];
  const widths = ['8%', '30%', '55%', '78%', '100%'];

  const update = () => {
    const value = input.value;
    let score = 0;
    if (value.length >= 8) score++;
    if (value.length >= 12) score++;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
    if (/\d/.test(value)) score++;
    if (/[^A-Za-z0-9]/.test(value)) score++;
    if (value.length < 8) score = 0;
    score = Math.max(0, Math.min(4, score));
    meter.dataset.score = String(score);
    bar.style.width = widths[score];
    label.textContent = labels[score];
  };

  input.addEventListener('input', update);
  update();
})();
