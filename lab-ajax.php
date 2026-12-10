<?php require_once 'config.php';$pageTitle='AJAX Demo';require 'header.php';?>
<div class="panel"><h1>Experiment 10: AJAX Operations</h1><p class="muted">These examples request real local text and JSON files from the ajax folder.</p><h3>a. Fetch text without jQuery</h3><button id="fetch-native">Load text using Fetch API</button><pre id="result-a" class="tool-result"></pre><h3>b. AJAX with jQuery</h3><button id="fetch-jquery">Load text using jQuery AJAX</button><pre id="result-b" class="tool-result"></pre><h3>c. jQuery getJSON()</h3><button id="get-json">Get JSON</button><pre id="result-c" class="tool-result"></pre><h3>d. Parse JSON string</h3><button id="parse-json">Parse JSON</button><pre id="result-d" class="tool-result"></pre></div>
<script>
document.getElementById('fetch-native').onclick=async()=>{try{let r=await fetch('ajax/sample.txt');if(!r.ok)throw Error('Request failed');document.getElementById('result-a').textContent=await r.text()}catch(e){document.getElementById('result-a').textContent=e.message}};
$('#fetch-jquery').click(()=>{$.ajax({url:'ajax/sample.txt',dataType:'text'}).done(t=>$('#result-b').text(t)).fail(()=>$('#result-b').text('AJAX request failed'))});
$('#get-json').click(()=>{$.getJSON('ajax/sample.json').done(d=>$('#result-c').text(JSON.stringify(d,null,2))).fail(()=>$('#result-c').text('Could not load JSON'))});
$('#parse-json').click(()=>{const raw='{"name":"NoteNest","lab":"BCSL504","active":true}';try{$('#result-d').text(JSON.stringify(JSON.parse(raw),null,2))}catch(e){$('#result-d').text(e.message)}});
</script><?php require 'footer.php';?>
