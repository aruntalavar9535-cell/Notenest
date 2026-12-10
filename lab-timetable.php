<?php require_once 'config.php';$pageTitle='Timetable';require 'header.php';?>
<div class="panel"><h1>Experiment 02: Class Time Table</h1><div class="table-wrap"><table><thead><tr><th colspan="7">Class Time Table</th></tr><tr><th>Time</th><th>Monday</th><th>Tuesday</th><th>Wednesday</th><th>Thursday</th><th>Friday</th><th>Saturday</th></tr></thead><tbody>
<tr><td>9–10</td><td>Math</td><td>English</td><td>Science</td><td>History</td><td>Geography</td><td rowspan="6">No Classes</td></tr>
<tr><td>10–11</td><td>Physics</td><td>Chemistry</td><td>Biology</td><td style="background:#d1fae5">Computer Science</td><td style="background:#d1fae5">Elective</td></tr>
<tr><td>11–12</td><td colspan="2" style="background:#fecaca">Physics Lab</td><td colspan="2" style="background:#fecaca">Web Technology Lab</td><td style="background:#fecaca">Biology Lab</td></tr>
<tr><td>12–1</td><td colspan="5" style="background:#fde68a">Lunch Break</td></tr>
<tr><td>1–2</td><td>Literature</td><td>Math</td><td>English</td><td>Physics</td><td>Chemistry</td></tr>
<tr><td>2–3</td><td style="background:#d1fae5">Music</td><td style="background:#d1fae5">Elective</td><td colspan="3" style="background:#fecaca">Computer Lab</td></tr>
</tbody><tfoot><tr><td colspan="7">Pink: Lab hours · Green: Elective hours · Yellow: Lunch</td></tr></tfoot></table></div></div><?php require 'footer.php';?>
