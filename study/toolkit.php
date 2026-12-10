<div class="panel">
    <h2>🧮 Subject-wise Study Toolkit</h2>
    <p class="muted small">Quick scientific calculator, unit &amp; number-base converter, core CS/Engineering formula sheets, and programming references.</p>
</div>

<div class="split">
    <div class="panel">
        <h3>Scientific Calculator</h3>
        <div class="split">
            <div><label>Number A</label><input id="tk-a" type="number" step="any" value="16"></div>
            <div><label>Number B</label><input id="tk-b" type="number" step="any" value="4"></div>
        </div>
        <div class="action-bar">
            <button type="button" class="mini-btn" data-op="+">A + B</button>
            <button type="button" class="mini-btn" data-op="-">A - B</button>
            <button type="button" class="mini-btn" data-op="*">A × B</button>
            <button type="button" class="mini-btn" data-op="/">A ÷ B</button>
            <button type="button" class="mini-btn secondary" data-op="pow">A^B</button>
            <button type="button" class="mini-btn secondary" data-op="sqrt">√A</button>
            <button type="button" class="mini-btn secondary" data-op="log10">log₁₀(A)</button>
            <button type="button" class="mini-btn secondary" data-op="ln">ln(A)</button>
            <button type="button" class="mini-btn secondary" data-op="sin">sin(A°)</button>
            <button type="button" class="mini-btn secondary" data-op="cos">cos(A°)</button>
        </div>
        <pre id="tk-calc-res" class="tool-result">Result appears here.</pre>
    </div>

    <div class="panel">
        <h3>Unit &amp; Number Base Converter</h3>
        <label>Data Storage (MB → KB, GB, Bytes)</label>
        <div class="input-with-btn">
            <input id="tk-mb" type="number" step="any" value="10">
            <button type="button" class="mini-btn" id="tk-conv-data">Convert</button>
        </div>
        <pre id="tk-data-res" class="tool-result" style="margin-bottom:12px">10 MB = 10,240 KB</pre>

        <label>Decimal Integer → Binary, Octal, Hexadecimal</label>
        <div class="input-with-btn">
            <input id="tk-dec" type="number" step="1" value="42">
            <button type="button" class="mini-btn" id="tk-conv-base">Convert</button>
        </div>
        <pre id="tk-base-res" class="tool-result">BIN: 101010 | OCT: 52 | HEX: 2A</pre>
    </div>
</div>

<div class="panel">
    <h3>Subject Formula &amp; Cheat-Sheet Collection</h3>
    <div class="grid">
        <div class="card">
            <h4>Data Structures &amp; Algorithms</h4>
            <p class="small">
                • Binary Search: <code>O(log n)</code><br>
                • Merge / Heap Sort: <code>O(n log n)</code><br>
                • Selection / Bubble Sort: <code>O(n²)</code><br>
                • Hash Table Lookup (avg): <code>O(1)</code>
            </p>
        </div>
        <div class="card">
            <h4>Theory of Computation</h4>
            <p class="small">
                • DFA: <code>M = (Q, Σ, δ, q₀, F)</code><br>
                • Pumping Lemma: <code>|xy| ≤ p</code>, <code>|y| ≥ 1</code><br>
                • Chomsky Normal Form: <code>A → BC | a</code>
            </p>
        </div>
        <div class="card">
            <h4>DBMS &amp; Computer Networks</h4>
            <p class="small">
                • ACID: Atomicity, Consistency, Isolation, Durability<br>
                • 3NF: No transitive dependency<br>
                • Bandwidth-Delay Product: <code>B × RTT</code><br>
                • Shannon Capacity: <code>B log₂(1 + SNR)</code>
            </p>
        </div>
        <div class="card">
            <h4>Programming Resources</h4>
            <p class="small">
                • <a href="study-hub.php?tab=coding-lab">Coding Practice Lab</a><br>
                • <a href="lab-programs.php">Shared Lab Programs</a><br>
                • <a href="lab.php">10 Web Tech Lab Demos</a>
            </p>
        </div>
    </div>
</div>

<script>
(() => {
    const aEl = document.getElementById('tk-a');
    const bEl = document.getElementById('tk-b');
    const resEl = document.getElementById('tk-calc-res');

    document.querySelectorAll('[data-op]').forEach(btn => {
        btn.addEventListener('click', () => {
            const a = parseFloat(aEl.value || '0');
            const b = parseFloat(bEl.value || '0');
            const op = btn.dataset.op;
            let r;
            if (op === '+') r = a + b;
            else if (op === '-') r = a - b;
            else if (op === '*') r = a * b;
            else if (op === '/') r = b === 0 ? 'Cannot divide by zero' : a / b;
            else if (op === 'pow') r = Math.pow(a, b);
            else if (op === 'sqrt') r = a < 0 ? 'Invalid input' : Math.sqrt(a);
            else if (op === 'log10') r = a <= 0 ? 'Invalid input' : Math.log10(a);
            else if (op === 'ln') r = a <= 0 ? 'Invalid input' : Math.log(a);
            else if (op === 'sin') r = Math.sin(a * Math.PI / 180).toFixed(6);
            else if (op === 'cos') r = Math.cos(a * Math.PI / 180).toFixed(6);
            resEl.textContent = 'Result: ' + r;
        });
    });

    document.getElementById('tk-conv-data')?.addEventListener('click', () => {
        const mb = parseFloat(document.getElementById('tk-mb').value || '0');
        document.getElementById('tk-data-res').textContent =
            `${mb} MB = ${(mb * 1024).toLocaleString()} KB | ${(mb * 1048576).toLocaleString()} Bytes | ${(mb / 1024).toFixed(4)} GB`;
    });

    document.getElementById('tk-conv-base')?.addEventListener('click', () => {
        const d = parseInt(document.getElementById('tk-dec').value || '0', 10);
        document.getElementById('tk-base-res').textContent =
            `BIN: ${d.toString(2)} | OCT: ${d.toString(8)} | HEX: ${d.toString(16).toUpperCase()}`;
    });
})();
</script>
