<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// Rebuilding the index rewrites the published files, so it arrives from
	// gen_ex.php as a form rather than as a link any other page can load
	bbs_guard_write();

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S) && PHP_SAPI != "cli")
	{
		echo ("没有权限！");
		exit();
	}
?>
<html>
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<title>精华生成</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
	</head>
	<body>
<?php
	echo("Index...");
	$buffer = shell_exec($PHP_bin . " gen_ex_index.php");
	if (!$buffer || file_put_contents("../gen_ex/index.html", $buffer) == false)
	{
		echo ("Open output error #2!");
		exit();
	}
	echo("OK<br>\n");
?>
		<p><a href="gen_ex.php">返回</a></p>
	</body>
</html>
