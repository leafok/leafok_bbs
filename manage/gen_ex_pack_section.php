<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// Rebuilding a section package rewrites the published archive, so it arrives
	// from gen_ex.php as a form rather than as a link any other page can load
	bbs_guard_write();

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		echo ("没有权限！");
		exit();
	}

	if (!isset($_POST["sid"]))
	{
		echo ("Invalid SID!");
		exit();
	}

	$sid = intval($_POST["sid"]);
	set_time_limit(3600);
?>
<html>
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<title>精华打包</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
	</head>
	<body>
<?php
	echo ("Pack...<br />");
	$buffer = shell_exec($PHP_bin . " ./gen_ex_pack.php " . $sid . " 2>&1");
	if ($buffer === false || $buffer === null)
	{
		echo ("打包失败！");
		exit();
	}
	echo ("<pre>" . htmlspecialchars($buffer, ENT_QUOTES | ENT_HTML401, 'UTF-8') . "</pre>");
?>
		<p><a href="gen_ex.php">返回</a></p>
	</body>
</html>
