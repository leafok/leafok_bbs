<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>论坛版主名单</title>
<style>
TR
{
	height: 30px;
}
TD
{
	font-size: 14px;
	text-align: center;
}
</style>
</head>
<body bgcolor="#ccffcc">
<center>
	<p style="FONT-WEIGHT: bold; FONT-SIZE: 14px; COLOR: #ff0000">
		论坛版主名单
	</p>
	<TABLE WIDTH="1050" BORDER="1" CELLSPACING="0" CELLPADDING="10">
		<TR>
			<TD>
				昵称
			</TD>
			<TD>
				版块及职务
			</TD>
			<TD>
				任职时间
			</TD>
			<TD>
				上次上线时间
			</TD>
		</TR>
<?php
	$last_user = "";

	foreach ($result_set["data"]["masters"] as $master)
	{
		if ($master["days_left"] <= 3)
		{
			$status = "<font color=green>很勤快</font>";
		}
		else if ($master["days_left"] <= 7)
		{
			$status = "<font color=orange>比较勤快</font>";
		}
		else if ($master["days_left"] <= 15)
		{
			$status = "<font color=blue>有点偷懒</font>";
		}
		else if ($master["days_left"] <= 30)
		{
			$status = "<font color=red>失职</font>";
		}
		else
		{
			$status = "<font color=white>严重失职</font>";
		}
?>
		<TR>
			<TD>
				<?= ($last_user == $master["username"] ? "&nbsp;" : htmlspecialchars($master["username"], ENT_HTML401, 'UTF-8')); ?>
			</TD>
			<TD>
				<?= htmlspecialchars($master["section_title"], ENT_HTML401, 'UTF-8') . "/" . ($master["major"] ? "正版主" : "副版主"); ?>
			</TD>
			<TD>
				<?= $master["begin_dt"]; ?>--<?= $master["end_dt"]; ?>
			</TD>
			<TD>
				<?= $master["days_left"]; ?>天前(<?= $status; ?>)
			</TD>
		</TR>
<?php
		$last_user = $master["username"];
	}
?>
	</TABLE>
</center>
<?php
	include __DIR__ . "/../../foot.inc.php";
?>
</body>
</html>
