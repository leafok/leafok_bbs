<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php"; // absolute: the cli branch below changes the working directory
	if (PHP_SAPI == "cli")
	{
		if ($_SERVER["argc"] != 2)
		{
			echo ("Invalid usage");
			exit();
		}

		chdir(dirname($_SERVER["argv"][0]));

		$sid = intval($_SERVER["argv"][1]);
	}
	else
	{
		require_once __DIR__ . "/../lib/origin.inc.php";
		require_once __DIR__ . "/../bbs/session_init.inc.php";

		force_login();

		// Rebuilding a section's excerpts is a write, so through the web it arrives
		// as a form. The command line branch above is how gen_ex_daily.php drives it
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
	}

	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";

	set_time_limit(3600);

	$shared_dirs = array(
		"../gen_ex/static/",
		"../gen_ex/attachment/",
		"../gen_ex/pack/"
	);

	foreach($shared_dirs as $dir)
	{
		if (!file_exists($dir))
		{
			mkdir($dir, 0750)
				or die("Create dir error!");
		}
	}

	if (!file_exists("../gen_ex/$sid/"))
	{
		mkdir("../gen_ex/$sid/", 0750)
			or die("Create dir error!");
	}

	$buffer = shell_exec($PHP_bin . " ./gen_ex_list.php $sid");
	if (!$buffer || file_put_contents("../gen_ex/$sid/index.html", $buffer) == false)
	{
		echo ("Write ex_list error!");
		exit();
	}

	$buffer = shell_exec($PHP_bin . " ./gen_ex_section_index.php $sid");
	if (!$buffer || file_put_contents("../gen_ex/$sid/s_index.html", $buffer) == false)
	{
		echo ("Write ex_section_index error!");
		exit();
	}

	$sql = "UPDATE section_config SET ex_gen_tm = NOW(), ex_update = 0 WHERE SID = $sid";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update tm error: ", mysqli_error($db_conn)));
		exit();
	}

	mysqli_close($db_conn);

	// Refresh the desktop client package for the section just rebuilt. The "尚未生成" refusal
	// also prints the [sid] marker, so the success line ("[sid]title -> path") and the exit
	// code are what tell a finished pack from a refused one
	$pack_lines = array();
	$pack_status = -1;
	exec($PHP_bin . " ./gen_ex_pack.php " . intval($sid) . " 2>&1", $pack_lines, $pack_status);
	$pack_output = implode("\n", $pack_lines);
	if ($pack_status !== 0 || !str_contains($pack_output, "[" . intval($sid) . "]") ||
		!str_contains($pack_output, " -> "))
	{
		error_log("gen_ex_pack failed for section " . intval($sid) . " (status " . $pack_status . "): " .
			trim($pack_output));
	}
?>
<html>
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<title>精华生成</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
	</head>
	<body>
		<p>[<?= $sid; ?>]OK</p>
		<p><a href="gen_ex.php">返回</a></p>
	</body>
</html>
