<?php require_once 'config.php';$pageTitle='HTML Basics';require 'header.php';?>
<div class="panel"><marquee>Basic HTML Tags – NoteNest Lab</marquee><h1>Experiment 01: HTML Basics</h1><?php for($i=1;$i<=6;$i++)echo "<h$i>This is Heading $i</h$i>";?><p>This paragraph demonstrates the paragraph tag.</p><hr><p>Line one<br>Line two after a line break.</p><blockquote>Knowledge grows when it is shared.</blockquote><pre>Preformatted text
  preserves spaces
    and line breaks.</pre><p><b>Bold</b> · <i>Italic</i> · <u>Underline</u> · H<sub>2</sub>O · x<sup>2</sup> · <strong>Strong</strong></p></div>
<?php require 'footer.php';?>
