document.addEventListener('DOMContentLoaded', () => {
  // Confirmation dialogs
  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', e => {
      if (!confirm(el.dataset.confirm)) {
        e.preventDefault();
      }
    });
  });

  // Upload file size validation
  document.querySelectorAll('input[type="file"][data-max-bytes]').forEach(input => {
    input.addEventListener('change', () => {
      const maxBytes = parseInt(input.dataset.maxBytes || '0', 10);
      const file = input.files && input.files[0];
      if (file && maxBytes > 0 && file.size > maxBytes) {
        const fileMb = (file.size / (1024 * 1024)).toFixed(1);
        const maxMb = (maxBytes / (1024 * 1024)).toFixed(0);
        alert(`Selected file is ${fileMb} MB, which exceeds the ${maxMb} MB limit.`);
        input.value = '';
      }
    });
  });

  // Dark mode toggle
  const themeBtn = document.getElementById('theme-toggle');
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    if (themeBtn) themeBtn.textContent = theme === 'dark' ? '☀️' : '🌙';
  }
  const savedTheme = localStorage.getItem('notenest_theme') || 'light';
  applyTheme(savedTheme);
  themeBtn?.addEventListener('click', () => {
    const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    localStorage.setItem('notenest_theme', next);
    applyTheme(next);
  });

  // Adjustable font size
  let fontScale = parseFloat(localStorage.getItem('notenest_font_scale') || '1');
  function applyFontScale() {
    fontScale = Math.max(0.85, Math.min(1.25, fontScale));
    document.documentElement.style.fontSize = Math.round(fontScale * 15) + 'px';
    localStorage.setItem('notenest_font_scale', String(fontScale));
  }
  applyFontScale();
  document.getElementById('font-inc')?.addEventListener('click', () => { fontScale += 0.08; applyFontScale(); });
  document.getElementById('font-dec')?.addEventListener('click', () => { fontScale -= 0.08; applyFontScale(); });

  // Voice-based search
  const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
  document.querySelectorAll('.voice-search-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-voice-target');
      const input = document.getElementById(targetId);
      if (!SpeechRec || !input) {
        alert('Voice search is supported in Chrome / Edge browsers.');
        return;
      }
      const rec = new SpeechRec();
      rec.lang = document.documentElement.lang === 'kn' ? 'kn-IN' : 'en-US';
      btn.textContent = '🎙️...';
      rec.onresult = ev => {
        const transcript = ev.results?.[0]?.[0]?.transcript || '';
        if (transcript) {
          input.value = transcript;
          input.form?.submit();
        }
      };
      rec.onerror = () => { btn.textContent = '🎤'; };
      rec.onend = () => { btn.textContent = '🎤'; };
      rec.start();
    });
  });
});
