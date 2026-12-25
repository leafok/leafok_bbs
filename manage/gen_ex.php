<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		echo ("没有权限！");
		exit();
	}

	set_time_limit(3600);

	$sql = "SELECT section_config.SID, section_config.title AS s_title,
			ex_gen_tm, ex_update, section_class.title AS c_title FROM section_config
			INNER JOIN section_class ON	section_config.CID = section_class.CID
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
		<title>精华生成</title>
		<link rel="stylesheet" href="css/default.css" type="text/css">
		<script src="js/bbs_post.js"></script>
	</head>
	<body>
		<p>
<?php
	while ($row = mysqli_fetch_array($rs))
	{
		echo ("[" . $row["SID"] . "]" . $row["s_title"] .
			($row["ex_update"] ? "<font color=red>[需要更新]</font>" : "") .
			"(" . $row["ex_gen_tm"] . ")...");
?>
			<a href="#" onclick="return bbs_post('gen_ex_section.php', {sid: <?= intval($row["SID"]); ?>});">生成</a>
			<a href="#" onclick="return bbs_post('gen_ex_pack_section.php', {sid: <?= intval($row["SID"]); ?>});">打包</a><br />
<?php
	}
	mysqli_free_result($rs);

	mysqli_close($db_conn);
?>
			目录...<a href="#" onclick="return bbs_post('gen_ex_context.php', {});">生成</a><br>
			下载包...<a href="#" onclick="return bbs_post('gen_ex_pack_all.php', {}, '重新打包全部精华区下载包？');">打包</a><br>
		</p>
		<p><a href="#" onclick="return bbs_post('delete_ex.php', {}, '真的要删除全部精华吗？');">删除精华</a><br>
		<a href="#" onclick="return bbs_post('reset_ex_menu.php', {});">重置精华区目录</a></p>
	</body>
</html>
