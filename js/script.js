let currentAuthMode = 'login';

// Replays a CSS animation class on an element (see the ANIMATIONS section of css/style.css)
function replayAnimation(el, className) {
  if (!el) return;
  el.classList.remove(className);
  void el.offsetWidth;   // restart
  el.classList.add(className);
}

function showView(viewName) {
  document.querySelectorAll('.view-container').forEach(el => el.classList.remove('active'));
  const activeEl = document.getElementById('view-' + viewName);
  if (activeEl) activeEl.classList.add('active');

  const backBtn = document.getElementById('globalBackBtn');
  backBtn.style.display = (viewName === 'auth' || viewName === 'welcome') ? 'none' : 'inline-flex';
}

function setAuthMode(mode) {
  currentAuthMode = mode;
  const isLogin = mode === 'login';

  const changed = document.getElementById('tabLogin').classList.contains('active') !== isLogin;
  document.getElementById('tabLogin').classList.toggle('active', isLogin);
  document.getElementById('tabSignup').classList.toggle('active', !isLogin);
  document.querySelector('.tab-switcher').classList.toggle('is-signup', !isLogin);   // slides the white pill
  const usernameGroup = document.getElementById('usernameGroup');
  usernameGroup.style.display = isLogin ? 'none' : 'block';
  if (!isLogin) replayAnimation(usernameGroup, 'sf-field-in');
  if (changed) {
    replayAnimation(document.getElementById('authHeading'), 'sf-swap');
    replayAnimation(document.getElementById('authSubtitle'), 'sf-swap');
  }
  document.getElementById('authHeading').textContent = isLogin ? 'Welcome back' : 'Welcome';   // new users haven't been here before
  document.getElementById('authSubtitle').textContent = isLogin
    ? 'Log in to continue to your account.' 
    : 'Sign up to continue to your account.';
  document.getElementById('forgotPasswordLink').style.display = isLogin ? 'inline-block' : 'none';
  document.getElementById('authSubmitBtn').textContent = isLogin ? 'Log in' : 'Sign up';
  document.getElementById('footerPrompt').textContent = isLogin ? "Don't have an account?" : 'Already have an account?';
  document.getElementById('footerActionBtn').textContent = isLogin ? 'Sign up' : 'Log in';
}

function toggleAuthMode() {
  setAuthMode(currentAuthMode === 'login' ? 'signup' : 'login');
}

function togglePasswordVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  const isPassword = input.type === 'password';
  input.type = isPassword ? 'text' : 'password';

  btn.innerHTML = isPassword
    ? `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
        <line x1="1" y1="1" x2="23" y2="23"></line>
       </svg>`
    : `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
        <circle cx="12" cy="12" r="3"></circle>
       </svg>`;
}

// ── Toast Notification ────────────────────────────────────────────
function showToast(message, type = 'success') {
  const toast = document.getElementById('toast');
  toast.textContent = message;
  toast.className = 'toast toast-' + type;
  toast.style.display = 'block';
  if (type === 'error') replayAnimation(document.querySelector('.form-card'), 'sf-shake');

  setTimeout(() => {
    toast.style.display = 'none';
  }, 4000);
}

// ── Helper: Send request to auth_handler.php ──────────────────────
async function sendAuthRequest(data) {
  try {
    const response = await fetch('api/auth_handler.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data)
    });
    return await response.json();
  } catch (error) {
    return { success: false, message: 'Network error. Please try again.' };
  }
}

const WEBMAIL_DOMAINS = new Set([
  // Major webmail providers
  'gmail.com', 'googlemail.com',
  'yahoo.com', 'ymail.com', 'rocketmail.com',
  'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
  'icloud.com', 'me.com', 'mac.com',
  'proton.me', 'protonmail.com', 'pm.me',
  'aol.com',
  'zoho.com', 'zohomail.com',
  'gmx.com', 'gmx.net', 'mail.com',
  'fastmail.com',
  'tuta.io', 'tuta.com', 'tutanota.com',
  // Major temp-mail providers (for demo/testing)
  'mailinator.com', 'mailinator.net', 'mailinator2.com',
  'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamail.biz', 'guerrillamail.de', 'guerrillamailblock.com', 'sharklasers.com', 'grr.la', 'pokemail.net', 'spam4.me',
  'yopmail.com', 'yopmail.fr', 'yopmail.net',
  '10minutemail.com', '10minutemail.net', '10minutemail.org',
  'temp-mail.org', 'tempmail.com', 'tempmail.net', 'tempmailo.com',
  'maildrop.cc', 'dispostable.com', 'getnada.com', 'nada.email',
  'trashmail.com', 'trashmail.net', 'mohmal.com', 'fakeinbox.com',
  '1secmail.com', '1secmail.org', '1secmail.net',
  'mail.tm', 'mail.gw', 'emailondeck.com', 'throwawaymail.com',
  'moakt.com', 'inboxbear.com', 'mintemail.com', 'mytemp.email'
]);
const WEBMAIL_REGIONAL_RE = /^(yahoo|outlook|hotmail|live)\.[a-z]{2,3}(\.[a-z]{2})?$/;
const WEBMAIL_ERROR = 'Only supported webmail or temp-mail addresses (e.g. @gmail.com, @yahoo.com, @outlook.com, @yopmail.com, @mailinator.com) are allowed.';

function isAllowedWebmailEmail(email) {
  const match = /^[^\s@]+@([^\s@]+\.[^\s@]+)$/.exec(email.trim().toLowerCase());
  if (!match) return false;
  const domain = match[1];
  return WEBMAIL_DOMAINS.has(domain) || WEBMAIL_REGIONAL_RE.test(domain);
}

// ── Sign Up / Log In ──────────────────────────────────────────────
async function handleAuthSubmit(e) {
  e.preventDefault();

  const email    = document.getElementById('authEmail').value.trim();
  const password = document.getElementById('authPassword').value;
  const btn      = document.getElementById('authSubmitBtn');

  if (currentAuthMode === 'signup' && !isAllowedWebmailEmail(email)) {
    showToast(WEBMAIL_ERROR, 'error');
    return;
  }

  // Disable button while processing
  btn.disabled = true;
  btn.textContent = currentAuthMode === 'login' ? 'Logging in…' : 'Signing up…';

  let payload = { action: currentAuthMode, email, password, next: window.SF_NEXT || '' };

  if (currentAuthMode === 'signup') {
    const username = document.getElementById('signupUsername').value;
    if (!username.trim()) {
      showToast('Username is required.', 'error');
      btn.disabled = false;
      btn.textContent = 'Sign up';
      return;
    }
    payload.username = username;
  }

  const result = await sendAuthRequest(payload);

  if (!result.success && result.suspended) {
    // Suspended: open Contact support with their email, ready to appeal
    btn.disabled = false;
    btn.textContent = 'Log in';
    openSupport('appeal', email);
    showSupportNotice(result.message);
    return;
  }

  if (result.success) {
    showToast(result.message, 'success');
    const targetUrl = result.redirect || 'home.php';
    setTimeout(() => {
      window.location.href = targetUrl;
    }, 800);
  } else {
    showToast(result.message, 'error');
    btn.disabled = false;
    btn.textContent = currentAuthMode === 'login' ? 'Log in' : 'Sign up';
  }
}

// ── Contact support (no login needed): appeal a suspension, can't log in, or anything else ──
function openSupport(topic, email) {
  showView('support');
  document.getElementById('supportForm').hidden = false;
  document.getElementById('supportDone').hidden = true;
  if (topic) document.getElementById('supportTopic').value = topic;
  const emailBox = document.getElementById('supportEmail');
  if (email) emailBox.value = email;
  else if (!emailBox.value) emailBox.value = document.getElementById('authEmail').value.trim();
  const notice = document.getElementById('supportNotice');
  if (notice) notice.remove();
  document.getElementById(emailBox.value ? 'supportName' : 'supportEmail').focus();
}
// The suspension message, shown above the form (it can include how their last appeal went)
function showSupportNotice(message) {
  const notice = document.createElement('div');
  notice.className = 'auth-notice';
  notice.id = 'supportNotice';
  notice.setAttribute('role', 'alert');
  notice.textContent = message;
  const view = document.getElementById('view-support');
  view.insertBefore(notice, view.firstChild);
}
async function handleSupportSubmit(e) {
  e.preventDefault();
  const data = {
    action: 'support',
    topic: document.getElementById('supportTopic').value,
    name: document.getElementById('supportName').value.trim(),
    email: document.getElementById('supportEmail').value.trim(),
    message: document.getElementById('supportMessage').value.trim()
  };
  if (!data.name) { showToast('Please enter your name.', 'error'); return; }
  if (!/^\S+@\S+\.\S+$/.test(data.email)) { showToast('Please enter a valid email address.', 'error'); return; }
  if (data.message.length < 20) { showToast('Please tell us a bit more (at least 20 characters).', 'error'); return; }

  const btn = e.target.querySelector('button[type="submit"]');
  btn.disabled = true;
  const result = await sendAuthRequest(data);
  btn.disabled = false;
  if (!result.success) { showToast(result.message, 'error'); return; }

  // Done: say what happens next, in place of the form
  e.target.reset();
  e.target.hidden = true;
  const done = document.getElementById('supportDone');
  done.textContent = result.message;
  done.hidden = false;
  showToast('Message sent.', 'success');
}

// ── Logout ───────────────────────────────────────────────────────
async function handleLogout() {
  const result = await sendAuthRequest({ action: 'logout' });
  if (result.success) {
    window.location.href = 'home.php';   // back to browsing as a guest
  }
}