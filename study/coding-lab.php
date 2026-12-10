<?php
$problems = db()->query("SELECT * FROM coding_problems ORDER BY (language = 'Python') DESC, id ASC")->fetchAll();
$selectedId = (int)($_GET['prob_id'] ?? ($problems[0]['id'] ?? 0));
$activeProb = null;
foreach ($problems as $pr) {
    if ((int)$pr['id'] === $selectedId) {
        $activeProb = $pr;
        break;
    }
}
if (!$activeProb && $problems) {
    $activeProb = $problems[0];
    $selectedId = (int)$activeProb['id'];
}

$subsStmt = db()->prepare("
    SELECT cs.*, cp.title AS problem_title
    FROM coding_submissions cs
    JOIN coding_problems cp ON cp.id = cs.problem_id
    WHERE cs.user_id = ?
    ORDER BY cs.created_at DESC
    LIMIT 12
");
$subsStmt->execute([$uid]);
$subs = $subsStmt->fetchAll();
?>
<div class="panel">
    <div class="section-head" style="margin-top:0">
        <div>
            <h2>💻 Coding Practice Lab (C, C++, Java, Python)</h2>
            <p class="muted small">Untrusted code is never executed on the main web server: Python runs isolated inside your browser WebAssembly sandbox (Pyodide), and C/C++/Java require an external isolated sandbox URL (<code>CODE_SANDBOX_URL</code>).</p>
        </div>
    </div>

    <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
        <input type="hidden" name="tab" value="coding-lab">
        <div style="flex:1;min-width:260px">
            <label>Select Coding Problem</label>
            <select name="prob_id" style="margin:0">
                <?php foreach ($problems as $pr): ?>
                    <option value="<?= (int)$pr['id'] ?>" <?= $selectedId === (int)$pr['id'] ? 'selected' : '' ?>>
                        [<?= e($pr['language']) ?> · <?= e($pr['difficulty']) ?>] <?= e($pr['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn">Load Problem</button>
    </form>
</div>

<?php if ($activeProb): ?>
    <?php $cases = json_decode((string)$activeProb['test_cases_json'], true) ?: []; ?>
    <div class="split">
        <div class="panel">
            <span class="tag lang-tag"><?= e($activeProb['language']) ?></span>
            <span class="tag"><?= e($activeProb['difficulty']) ?></span>
            <h3 style="margin-top:10px"><?= e($activeProb['title']) ?></h3>
            <p><?= nl2br(e($activeProb['description'])) ?></p>

            <h4>Test Cases (<?= count($cases) ?>)</h4>
            <?php foreach ($cases as $ci => $tc): ?>
                <div class="comment-item small" style="margin-bottom:8px">
                    <b>Case <?= $ci + 1 ?></b> — Input: <code><?= e($tc['input']) ?></code> · Expected: <code><?= e($tc['expected']) ?></code>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="panel">
            <label for="code-editor">Source Code (<?= e($activeProb['language']) ?>)</label>
            <textarea id="code-editor" class="code-input"><?= e($activeProb['starter_code']) ?></textarea>

            <div class="action-bar">
                <button type="button" class="btn" id="run-code-btn">▶ Run &amp; Test in Isolated Sandbox</button>
                <span id="code-runtime-status" class="small muted"></span>
            </div>

            <pre id="code-test-output" class="tool-result">Click "Run &amp; Test in Isolated Sandbox" to check test cases.</pre>
        </div>
    </div>

    <script id="coding-meta" type="application/json"><?= json_encode([
        'problem_id' => $selectedId,
        'language' => $activeProb['language'],
        'cases' => $cases,
    ], JSON_UNESCAPED_UNICODE) ?></script>
    <script>
    (() => {
        const meta = JSON.parse(document.getElementById('coding-meta').textContent);
        const editor = document.getElementById('code-editor');
        const runBtn = document.getElementById('run-code-btn');
        const statusEl = document.getElementById('code-runtime-status');
        const outEl = document.getElementById('code-test-output');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        let pyodideInstance = null;

        async function loadPyodideSandbox() {
            if (pyodideInstance) return pyodideInstance;
            statusEl.textContent = 'Loading isolated browser Python sandbox...';
            if (!window.loadPyodide) {
                await new Promise((resolve, reject) => {
                    const sc = document.createElement('script');
                    sc.src = 'https://cdn.jsdelivr.net/pyodide/v0.25.1/full/pyodide.js';
                    sc.onload = resolve;
                    sc.onerror = () => reject(new Error('Could not load browser Python sandbox (check internet).'));
                    document.head.appendChild(sc);
                });
            }
            pyodideInstance = await window.loadPyodide();
            return pyodideInstance;
        }

        runBtn?.addEventListener('click', async () => {
            const code = editor.value;
            runBtn.disabled = true;

            if (meta.language === 'Python') {
                try {
                    const py = await loadPyodideSandbox();
                    statusEl.textContent = 'Running test cases...';
                    let passed = 0;
                    const lines = [];

                    for (let i = 0; i < meta.cases.length; i++) {
                        const tc = meta.cases[i];
                        py.globals.set('_user_code', code);
                        py.globals.set('_stdin_data', String(tc.input || ''));
                        const res = await py.runPythonAsync(`
import sys, io
_buf = io.StringIO()
_old_in, _old_out = sys.stdin, sys.stdout
sys.stdin = io.StringIO(_stdin_data)
sys.stdout = _buf
_err = ""
try:
    exec(compile(_user_code, "<student>", "exec"), {})
except Exception as ex:
    _err = str(ex)
finally:
    sys.stdin, sys.stdout = _old_in, _old_out
(_buf.getvalue().strip(), _err)
`);
                        const actual = String(res.get(0) || '').trim();
                        const err = String(res.get(1) || '').trim();
                        const expected = String(tc.expected || '').trim();
                        const ok = !err && actual === expected;
                        if (ok) passed++;
                        lines.push(`Case ${i + 1}: ${ok ? 'PASS' : 'FAIL'} | Expected: ${expected} | Actual: ${err || actual}`);
                    }

                    const summary = `Passed ${passed} / ${meta.cases.length} test cases\n\n` + lines.join('\n');
                    outEl.textContent = summary;
                    statusEl.textContent = 'Done (Browser WASM Sandbox)';

                    await fetch('study-hub-api.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'record_coding',
                            csrf,
                            problem_id: meta.problem_id,
                            language: 'Python',
                            code,
                            passed_count: passed,
                            total_count: meta.cases.length,
                            status: passed === meta.cases.length ? 'Passed All' : 'Partial / Failed',
                            output_text: summary
                        })
                    });
                } catch (err) {
                    outEl.textContent = err.message || 'Python sandbox failed.';
                    statusEl.textContent = 'Error';
                } finally {
                    runBtn.disabled = false;
                }
                return;
            }

            // C / C++ / Java -> remote isolated sandbox endpoint only
            statusEl.textContent = 'Submitting to isolated sandbox...';
            try {
                const r = await fetch('study-hub-api.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'run_sandbox_code',
                        csrf,
                        problem_id: meta.problem_id,
                        language: meta.language,
                        code
                    })
                });
                const d = await r.json();
                if (!d.ok) {
                    outEl.textContent = d.error || 'Sandbox execution failed.';
                    statusEl.textContent = 'Sandbox Notice';
                } else {
                    outEl.textContent = `Passed ${d.passed} / ${d.total}\n\n` + d.results.map(x => `Case ${x.case}: ${x.passed ? 'PASS' : 'FAIL'} | Expected: ${x.expected} | Actual: ${x.actual}`).join('\n');
                    statusEl.textContent = 'Completed';
                }
            } finally {
                runBtn.disabled = false;
            }
        });
    })();
    </script>
<?php endif; ?>

<div class="panel">
    <h3>Your Coding Progress &amp; Submissions</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Problem</th><th>Language</th><th>Test Cases</th><th>Status</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($subs as $sb): ?>
                    <tr>
                        <td><b><?= e($sb['problem_title']) ?></b></td>
                        <td><span class="tag lang-tag"><?= e($sb['language']) ?></span></td>
                        <td><?= (int)$sb['passed_count'] ?> / <?= (int)$sb['total_count'] ?></td>
                        <td><span class="tag <?= $sb['status'] === 'Passed All' ? 'tag-verified' : '' ?>"><?= e($sb['status']) ?></span></td>
                        <td class="small muted"><?= e(date('d M, h:i A', strtotime($sb['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$subs): ?><tr><td colspan="5">No coding submissions recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
