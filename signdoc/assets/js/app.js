/* ── SignDoc app.js ── */

/* password strength */
function checkStrength(val) {
  let score = 0;
  if (val.length >= 8) score++;
  if (val.length >= 12) score++;
  if (/[A-Z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;
  return score;
}

function updateStrength(inputId, barId) {
  const val = document.getElementById(inputId)?.value || '';
  const bar = document.getElementById(barId);
  if (!bar) return;
  const score = checkStrength(val);
  const colors = ['#e2e8e0','#c0392b','#e67e22','#f1c40f','#52b788','#2d6a4f'];
  const widths = ['0%','20%','40%','60%','80%','100%'];
  bar.style.width = val ? widths[score] : '0%';
  bar.style.background = colors[score];
}

/* toggle password visibility */
function togglePass(id, btnId) {
  const inp = document.getElementById(id);
  const btn = document.getElementById(btnId);
  if (!inp) return;
  if (inp.type === 'password') {
    inp.type = 'text';
    btn.innerHTML = `<svg viewBox="0 0 24 24"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;
  } else {
    inp.type = 'password';
    btn.innerHTML = `<svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`;
  }
}

/* copy to clipboard */
function copyText(text, btnEl) {
  navigator.clipboard.writeText(text).then(() => {
    const orig = btnEl.textContent;
    btnEl.textContent = 'tersalin!';
    btnEl.style.background = 'var(--accent)';
    btnEl.style.color = '#fff';
    setTimeout(() => {
      btnEl.textContent = orig;
      btnEl.style.background = '';
      btnEl.style.color = '';
    }, 1800);
  }).catch(() => {
    /* fallback */
    const ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
  });
}

/* file upload — drag & drop */
function initDropzone(zoneId, inputId, infoId, nameId, onFile) {
  const zone  = document.getElementById(zoneId);
  const input = document.getElementById(inputId);
  if (!zone || !input) return;

  /* Drag events */
  zone.addEventListener('dragover', e => {
    e.preventDefault();
    zone.classList.add('drag');
  });
  zone.addEventListener('dragleave', e => {
    if (!zone.contains(e.relatedTarget)) zone.classList.remove('drag');
  });
  zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('drag');
    const f = e.dataTransfer.files[0];
    if (f) handleFile(f);
  });

  /* Klik zone buka file dialog — input sudah di luar zone di HTML */
  zone.addEventListener('click', () => input.click());

  input.addEventListener('change', () => {
    if (input.files[0]) handleFile(input.files[0]);
  });

  function handleFile(f) {
    const info   = document.getElementById(infoId);
    const nameEl = document.getElementById(nameId);
    if (info)   info.style.display = 'flex';
    if (nameEl) nameEl.textContent = f.name;
    if (onFile) onFile(f);
  }
}

/* simulate SHA-256 display (real hashing in PHP; this is just UI feedback) */
function showHashPlaceholder(elId) {
  const el = document.getElementById(elId);
  if (!el) return;
  el.classList.remove('hash-placeholder');
  el.textContent = 'menghitung...';
  setTimeout(() => {
    el.textContent = '(hash akan dihitung server saat form dikirim)';
    el.style.color = 'var(--muted)';
  }, 600);
}

/* flash auto-dismiss */
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.flash').forEach(el => {
    setTimeout(() => {
      el.style.transition = 'opacity 0.4s';
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 400);
    }, 4000);
  });

  /* active nav highlight */
  const path = window.location.pathname.split('/').pop();
  document.querySelectorAll('.nav-item').forEach(a => {
    if (a.getAttribute('href') === path) a.classList.add('active');
  });
});
