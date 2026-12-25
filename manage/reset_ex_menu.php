<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// Resetting the excerpt menu marks sections for regeneration, so it arrives
	// as a form from gen_ex.php rather than as a link any other page can load
	bbs_guard_write();

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		echo ("没有权限！");
		exit();
	}

	$sql = "UPDATE section_config
			INNER JOIN section_class ON section_config.CID = section_class.CID
			SET section_config.ex_menu_update = 1
			WHERE section_config.enable AND section_class.enable";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update section error: ", mysqli_error($db_conn)));
		exit();
	}

	mysqli_close($db_conn);
?>
<html>
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<title>重置精华区目录</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
	</head>
	<body>
		<p>精华区目录已标记为待更新！</p>
		<p><a href="gen_ex.php">返回</a></p>
	</body>
</html>
