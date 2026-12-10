(() => {
  document.addEventListener('DOMContentLoaded', () => {
    const path = window.location.pathname;
    if (path.endsWith('/chat.php') || path.endsWith('/offline-notes.php')) {
      return;
    }

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const fab = document.createElement('button');
    fab.type = 'button';
    fab.id = 'chat-fab-btn';
    fab.className = 'chat-fab';
    fab.textContent = '💬 Student Chat';

    const drawer = document.createElement('div');
    drawer.id = 'chat-mini-drawer';
    drawer.className = 'chat-drawer hidden';
    drawer.innerHTML = `
      <div class="chat-drawer-head">
        <div>
          <b>💬 Student Chat</b>
          <a href="chat.php" class="small" style="color:#bfdbfe;margin-left:8px">Full View ↗</a>
        </div>
        <button type="button" class="mini-btn secondary" id="chat-drawer-close">✕</button>
      </div>
      <div id="mini-chat-feed" class="chat-drawer-feed">
        <p class="muted small">Open chat to see messages...</p>
      </div>
      <form id="mini-chat-form" class="chat-drawer-form">
        <input id="mini-chat-input" type="text" maxlength="1000" placeholder="Message students...">
        <button type="submit" class="mini-btn">Send</button>
      </form>
      <div id="mini-chat-login" class="chat-drawer-login hidden">
        <a href="login.php">Login</a> to send messages in Student Chat.
      </div>
    `;

    document.body.appendChild(fab);
    document.body.appendChild(drawer);

    const feed = drawer.querySelector('#mini-chat-feed');
    const form = drawer.querySelector('#mini-chat-form');
    const input = drawer.querySelector('#mini-chat-input');
    const loginHint = drawer.querySelector('#mini-chat-login');
    let isOpen = false;
    let lastId = 0;
    let pollTimer = null;

    function esc(s) {
      return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    async function loadMini(reset = false) {
      if (!isOpen || !navigator.onLine) return;
      try {
        const after = reset ? 0 : lastId;
        const r = await fetch(`chat-api.php?room=general&after_id=${after}`, { credentials: 'same-origin' });
        const d = await r.json();
        if (!d.ok) return;

        form.classList.toggle('hidden', !d.logged_in);
        loginHint.classList.toggle('hidden', !!d.logged_in);

        if (reset) feed.innerHTML = '';
        const msgs = d.messages || [];
        if (reset && !msgs.length) {
          feed.innerHTML = '<p class="muted small empty-mini">No messages yet. Say hi!</p>';
          return;
        }
        const empty = feed.querySelector('.empty-mini');
        if (empty && msgs.length) empty.remove();

        msgs.forEach(m => {
          if (feed.querySelector(`[data-mini-id="${m.id}"]`)) return;
          const div = document.createElement('div');
          div.className = 'mini-chat-item ' + (m.is_self ? 'self' : '');
          div.dataset.miniId = String(m.id);
          div.innerHTML = `
            <div class="small"><b>${esc(m.sender_name)}</b> <span class="muted">${esc(m.time_label)}</span></div>
            <div>${esc(m.message)}</div>
          `;
          feed.appendChild(div);
          if (m.id > lastId) lastId = m.id;
        });
        feed.scrollTop = feed.scrollHeight;
      } catch (e) {}
    }

    fab.addEventListener('click', () => {
      isOpen = !isOpen;
      drawer.classList.toggle('hidden', !isOpen);
      if (isOpen) {
        lastId = 0;
        loadMini(true);
        if (!pollTimer) pollTimer = setInterval(() => loadMini(false), 3500);
      }
    });

    drawer.querySelector('#chat-drawer-close').addEventListener('click', () => {
      isOpen = false;
      drawer.classList.add('hidden');
    });

    form.addEventListener('submit', async e => {
      e.preventDefault();
      const message = input.value.trim();
      if (!message) return;
      const r = await fetch('chat-api.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send', csrf, room: 'general', message })
      });
      const d = await r.json();
      if (d.ok) {
        input.value = '';
        loadMini(false);
      } else {
        alert(d.error || 'Could not send message.');
      }
    });
  });
})();
