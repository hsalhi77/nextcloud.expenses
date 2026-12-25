<?php
$jsFile = \OC::$server->get(\OCP\IURLGenerator::class)->linkTo('expenses', 'js/expenses.js');
$jsPath = __DIR__ . '/../js/expenses.js';
$mtime = is_file($jsPath) ? filemtime($jsPath) : '1';
emit_script_tag($jsFile . '?v=' . $mtime);
?>
<div id="app"></div>