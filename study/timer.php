<?php
$todayFocus = (int)db()->query("SELECT COALESCE(SUM(study_minutes), 0) FROM focus_sessions WHERE user_id = {$uid} AND DATE(completed_at) = CURDATE()")->fetchColumn();
$sessionsStmt = db()->prepare("SELECT * FROM focus_sessions WHERE user_id = ? ORDER BY completed_at DESC LIMIT 12");
$sessionsStmt->execute([$uid]);
$sessions = $sessionsStmt->fetchAll();
?>
<div class="split">
    <div class="panel" style="text-align:center">
        <h2>⏱️ Focus Study Timer (Pomodoro)</h2>
        <p class="muted small">Configure your study and break durations. Completed sessions save to your study streak automatically.</p>

        <div class="split" style="text-align:left">
            <div>
                <label>Subject</label>
                <input id="pom-subject" value="<?= e($ctxSubject ?: 'General Study') ?>">
            </div>
            <div>
                <label>Study (min)</label>
                <input id="pom-study-mins" type="number" min="1" max="120" value="25">
            </div>
            <div>
                <label>Break (min)</label>
                <input id="pom-break-mins" type="number" min="1" max="60" value="5">
            </div>
        </div>

        <div id="pom-phase" class="tag" style="font-size:14px;margin-top:8px">Study Session</div>
        <div id="pom-display" class="pomodoro-clock">25:00</div>

        <div class="action-bar" style="justify-content:center">
            <button type="button" class="btn" id="pom-start">▶ Start</button>
            <button type="button" class="btn secondary" id="pom-pause">⏸ Pause</button>
            <button type="button" class="btn secondary" id="pom-reset">↺ Reset</button>
            <button type="button" class="mini-btn" id="pom-complete-now" title="Finish and log current session">✓ Complete &amp; Log</button>
        </div>
        <p id="pom-status" class="small muted"></p>
    </div>

    <div class="panel">
        <h2>Daily Focus Statistics</h2>
        <div class="card" style="background:#eff6ff;color:#172554">
            <h3 style="margin:0">⏱️ <?= $todayFocus ?> Minutes Today</h3>
            <p class="small" style="margin:4px 0 0">Completed focus time recorded today</p>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Subject</th><th>Study</th><th>Break</th><th>Completed</th></tr></thead>
                <tbody>
                    <?php foreach ($sessions as $fs): ?>
                        <tr>
                            <td><b><?= e($fs['subject']) ?></b></td>
                            <td><?= (int)$fs['study_minutes'] ?>m</td>
                            <td><?= (int)$fs['break_minutes'] ?>m</td>
                            <td class="small muted"><?= e(date('d M, h:i A', strtotime($fs['completed_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$sessions): ?><tr><td colspan="4">No focus sessions completed yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(() => {
    const studyEl = document.getElementById('pom-study-mins');
    const breakEl = document.getElementById('pom-break-mins');
    const subEl = document.getElementById('pom-subject');
    const dispEl = document.getElementById('pom-display');
    const phaseEl = document.getElementById('pom-phase');
    const statusEl = document.getElementById('pom-status');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let mode = 'study';
    let remaining = (parseInt(studyEl.value || '25', 10)) * 60;
    let timer = null;

    function render() {
        const m = String(Math.floor(remaining / 60)).padStart(2, '0');
        const s = String(remaining % 60).padStart(2, '0');
        dispEl.textContent = `${m}:${s}`;
        phaseEl.textContent = mode === 'study' ? 'Study Session' : 'Break Time';
    }

    async function logCompletedStudy() {
        await fetch('study-hub-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'log_focus',
                csrf,
                subject: subEl.value.trim(),
                study_minutes: parseInt(studyEl.value || '25', 10),
                break_minutes: parseInt(breakEl.value || '5', 10)
            })
        });
        statusEl.textContent = 'Focus session logged to your daily streak!';
    }

    function resetTimer() {
        clearInterval(timer);
        timer = null;
        mode = 'study';
        remaining = Math.max(1, parseInt(studyEl.value || '25', 10)) * 60;
        render();
    }

    document.getElementById('pom-start')?.addEventListener('click', () => {
        if (timer) return;
        timer = setInterval(async () => {
            if (remaining > 0) {
                remaining--;
                render();
            } else {
                clearInterval(timer);
                timer = null;
                if (mode === 'study') {
                    await logCompletedStudy();
                    mode = 'break';
                    remaining = Math.max(1, parseInt(breakEl.value || '5', 10)) * 60;
                    render();
                    alert('Study session complete! Time for a short break.');
                } else {
                    resetTimer();
                    alert('Break complete! Ready for the next study session.');
                }
            }
        }, 1000);
    });

    document.getElementById('pom-pause')?.addEventListener('click', () => {
        clearInterval(timer);
        timer = null;
    });
    document.getElementById('pom-reset')?.addEventListener('click', resetTimer);
    studyEl?.addEventListener('change', resetTimer);

    document.getElementById('pom-complete-now')?.addEventListener('click', async () => {
        await logCompletedStudy();
        location.reload();
    });

    render();
})();
</script>
