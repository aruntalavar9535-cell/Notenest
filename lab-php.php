<?php
require_once 'config.php';$pageTitle='PHP and Database';
$count=(int)@file_get_contents(__DIR__.'/visitor_count.txt');
$rows=db()->query("SELECT id,name,email,semester FROM users")->fetchAll();
for($i=0;$i<count($rows)-1;$i++){ $min=$i;for($j=$i+1;$j<count($rows);$j++){if((int)$rows[$j]['semester']<(int)$rows[$min]['semester'])$min=$j;}if($min!==$i){$tmp=$rows[$i];$rows[$i]=$rows[$min];$rows[$min]=$tmp;}}
require 'header.php';?>
<div class="panel"><h1>Experiment 08: PHP and Database</h1><h2>Visitor counter</h2><p class="tool-result">Website visits recorded: <b><?=number_format($count)?></b></p><h2>Student records – Selection Sort by semester</h2><p class="muted">The records below are retrieved from MySQL and sorted in PHP using Selection Sort.</p><div class="table-wrap"><table><tr><th>ID</th><th>Name</th><th>Email</th><th>Semester</th></tr><?php foreach($rows as $r):?><tr><td><?=e($r['id'])?></td><td><?=e($r['name'])?></td><td><?=e($r['email'])?></td><td><?=e($r['semester'])?></td></tr><?php endforeach;?></table></div></div>
<?php require 'footer.php';?>
