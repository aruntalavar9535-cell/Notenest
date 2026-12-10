<?php
require_once 'config.php';

$pageTitle = 'Student Study Chat';
$rooms = chat_rooms();
$activeRoom = (string)($_GET['room'] ?? 'general');
if (!array_key_exists($activeRoom, $rooms)) {
    $activeRoom = 'general';
}

require 'header.php';
?>
<div class="section-head">
    <div>
        <h1>💬 Student Study Chat Box</h1>
        <p class="muted">Interact with classmates across colleges, discuss notes, share study tips, and clear doubts in real time.</p>
    </div>
</div>

<div class="chat-layout">
    <aside class="panel chat-sidebar">
        <h3 style="margin-top:0">Study Rooms</h3>
        <div class="chat-room-list" id="chat-room-tabs">
            <?php foreach ($rooms as $slug => $label): ?>
                <button type="button"
                        class="chat-room-btn <?= $slug === $activeRoom ? 'active' : '' ?>"
                        data-room="<?= e($slug) ?>">
                    # <?= e($label) ?>
                </button>
            <?php endforeach; ?>
        </div>
        <p class="muted small" style="margin-top:14px">Auto-refreshes every 3 seconds when online.</p>
    </aside>

    <section class="panel chat-main">
        <div class="section-head" style="margin-top:0;border-bottom:1px solid #e2e8f0;padding-bottom:10px">
            <h2 id="chat-room-title" style="margin:0"># <?= e($rooms[$activeRoom]) ?></h2>
            <span class="tag" id="chat-poll-status">Live</span>
        </div>

        <div id="chat-feed" class="chat-feed">
            <p class="muted">Loading messages...</p>
        </div>

        <?php if (logged_in()): ?>
            <form id="chat-send-form" class="chat-input-bar">
                <textarea id="chat-msg-input" rows="2" maxlength="1000" placeholder="Type a message to students (Press Enter to send, Shift+Enter for new line)..." required></textarea>
                <button type="submit" class="btn" id="chat-send-btn">Send</button>
            </form>
        <?php else: ?>
            <div class="notice" style="margin-top:12px">
                <a href="login.php?next=chat.php">Login</a> to send messages in the student chat box.
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(() => {
    const feedEl = document.getElementById('chat-feed');
    const titleEl = document.getElementById('chat-room-title');
    const statusEl = document.getElementById('chat-poll-status');
    const formEl = document.getElementById('chat-send-form');
    const inputEl = document.getElementById('chat-msg-input');
    const sendBtn = document.getElementById('chat-send-btn');
    const roomBtns = document.querySelectorAll('#chat-room-tabs .chat-room-btn');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let currentRoom = <?= json_encode($activeRoom) ?>;
    let lastId = 0;

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function renderMessages(msgs, replaceAll = false) {
        if (replaceAll) {
            feedEl.innerHTML = '';
        }
        if (replaceAll && !msgs.length) {
            feedEl.innerHTML = '<p class="muted empty-chat-msg">No messages in this room yet. Say hello to start the conversation!</p>';
            return;
        }
        const emptyHint = feedEl.querySelector('.empty-chat-msg');
        if (emptyHint && msgs.length) {
            emptyHint.remove();
        }

        const wasNearBottom = feedEl.scrollHeight - feedEl.scrollTop - feedEl.clientHeight < 90;

        msgs.forEach(m => {
            if (feedEl.querySelector(`[data-msg-id="${m.id}"]`)) return;
            const wrap = document.createElement('div');
            wrap.className = 'chat-bubble ' + (m.is_self ? 'self' : 'other');
            wrap.dataset.msgId = String(m.id);

            const metaBits = [m.department ? `${m.department} Sem ${m.semester}` : ''];
            if (m.college_name) metaBits.push(m.college_name);
            const metaText = metaBits.filter(Boolean).join(' · ');

            wrap.innerHTML = `
                <div class="chat-bubble-head">
                    <b>${esc(m.sender_name)}</b>
                    ${m.role === 'admin' ? '<span class="tag">Admin</span>' : ''}
                    ${metaText ? `<span class="small muted">${esc(metaText)}</span>` : ''}
                </div>
                <div class="chat-bubble-body">${esc(m.message).replace(/\n/g, '<br>')}</div>
                <div class="chat-bubble-foot">
                    <span>${esc(m.time_label)}</span>
                    ${m.can_delete ? `<button type="button" class="link-danger chat-del-btn" data-id="${m.id}">Delete</button>` : ''}
                </div>
            `;

            const delBtn = wrap.querySelector('.chat-del-btn');
            if (delBtn) {
                delBtn.addEventListener('click', async () => {
                    if (!confirm('Delete this message?')) return;
                    const r = await fetch('chat-api.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'delete', csrf, id: m.id })
                    });
                    const d = await r.json();
                    if (d.ok) {
                        wrap.remove();
                    }
                });
            }

            feedEl.appendChild(wrap);
            if (m.id > lastId) lastId = m.id;
        });

        if (replaceAll || wasNearBottom) {
            feedEl.scrollTop = feedEl.scrollHeight;
        }
    }

    async function fetchMessages(reset = false) {
        if (!navigator.onLine) {
            statusEl.textContent = 'Offline';
            return;
        }
        try {
            const after = reset ? 0 : lastId;
            const res = await fetch(`chat-api.php?room=${encodeURIComponent(currentRoom)}&after_id=${after}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (data.ok) {
                statusEl.textContent = 'Live';
                renderMessages(data.messages || [], reset);
            }
        } catch (err) {
            statusEl.textContent = 'Reconnecting...';
        }
    }

    roomBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            roomBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            currentRoom = btn.dataset.room;
            lastId = 0;
            titleEl.textContent = btn.textContent.trim();
            fetchMessages(true);
        });
    });

    if (formEl && inputEl) {
        inputEl.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                formEl.requestSubmit();
            }
        });

        formEl.addEventListener('submit', async e => {
            e.preventDefault();
            const message = inputEl.value.trim();
            if (!message) return;
            sendBtn.disabled = true;
            try {
                const res = await fetch('chat-api.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'send', csrf, room: currentRoom, message })
                });
                const data = await res.json();
                if (!data.ok) {
                    alert(data.error || 'Could not send message.');
                } else {
                    inputEl.value = '';
                    await fetchMessages(false);
                    feedEl.scrollTop = feedEl.scrollHeight;
                }
            } finally {
                sendBtn.disabled = false;
                inputEl.focus();
            }
        });
    }

    fetchMessages(true);
    setInterval(() => fetchMessages(false), 3000);
})();
</script>

<?php require 'footer.php'; ?>
