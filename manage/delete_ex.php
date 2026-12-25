<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/dir.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// This empties every generated excerpt on the site, so it arrives as a form
	// with the visitor's confirmation instead of as a link any other page can load
	bbs_guard_write();

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		echo ("没有权限！");
		exit();
	}

	$sql = "SELECT section_config.SID, section_config.title AS s_title FROM section_config
			INNER JOIN section_class ON section_config.CID = section_class.CID
			WHERE section_config.enable AND section_class.enable
			ORDER BY section_class.sort_order, section_config.sort_order";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query section error: ", mysqli_error($db_conn)));
		exit();
	}
?>
<html>
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<title>删除精华</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
	</head>
	<body>
		<p>
<?php
	$sid_list = array(-1);

	while ($row = mysqli_fetch_array($rs))
	{
		echo ("[" . $row["SID"] . "]" . $row["s_title"] . "...");
		if (file_exists("../gen_ex/" . $row["SID"]))
		{
			delTree("../gen_ex/" . $row["SID"]);
		}
		array_push($sid_list, $row["SID"]);
		echo ("OK<br />\n");
		flush();
	}

	mysqli_free_result($rs);

	$sid_list_str = implode(",", $sid_list);

	$sql = "UPDATE bbs SET static = 0
			WHERE SID IN ($sid_list_str) AND TID = 0 AND visible AND gen_ex";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update static error: ", mysqli_error($db_conn)));
		exit();
	}

	$static_files = glob("../gen_ex/static/*.html");
	foreach ($static_files as $file)
	{
		unlink($file);
	}

	$sql = "UPDATE section_config SET ex_update = 1, ex_menu_update = 1
			WHERE SID IN ($sid_list_str)";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update section error: ", mysqli_error($db_conn)));
		exit();
	}

	mysqli_close($db_conn);

	if (file_exists("../gen_ex/index.html"))
	{
		unlink("../gen_ex/index.html");
	}
?>
		</p>
		<p><a href="gen_ex.php">返回</a></p>
	</body>
</html>
