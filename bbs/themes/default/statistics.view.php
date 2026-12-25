<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!isset($result_set))
	{
		exit();
	}
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>论坛流量分析</title>
<style>
TR
{
	height:30px;
}
TD
{
	font-size:12px;
	text-align:center;
}
-->
</style>
</head>
<body bgcolor="#f8f8f0" style="margin:10px;">
	<p align="center" style="FONT-WEIGHT: bold; FONT-SIZE: 14px; COLOR: #ff0000">
		论坛流量分析
	</p>
	<center>
		<TABLE WIDTH="98%" BORDER="1" CELLSPACING="1" CELLPADDING="1" style="color:green;">
			<TR>
				<TD width="25%">统计类别</TD>
				<TD width="25%">全部</TD>
				<TD width="25%">最近7天</TD>
				<TD width="25%">最近24小时</TD>
			</TR>
			<TR>
				<TD>注册用户数</TD>
				<TD><?= $result_set["data"]["c_user_all"]; ?></TD>
				<TD><?= $result_set["data"]["c_user_week"]; ?></TD>
				<TD><?= $result_set["data"]["c_user_day"]; ?></TD>
			</TR>
			<TR>
				<TD>当前主题数</TD>
				<TD><?= $result_set["data"]["c_topic_all"]; ?></TD>
				<TD><?= $result_set["data"]["c_topic_week"]; ?></TD>
				<TD><?= $result_set["data"]["c_topic_day"]; ?></TD>
			</TR>
			<TR>
				<TD>当前文章数</TD>
				<TD><?= $result_set["data"]["c_article_all"]; ?></TD>
				<TD><?= $result_set["data"]["c_article_week"]; ?></TD>
				<TD><?= $result_set["data"]["c_article_day"]; ?></TD>
			</TR>
			<TR>
				<TD>登陆人次数</TD>
				<TD><?= $result_set["data"]["c_login_all"]; ?></TD>
				<TD><?= $result_set["data"]["c_login_week"]; ?></TD>
				<TD><?= $result_set["data"]["c_login_day"]; ?></TD>
			</TR>
			<TR>
				<TD>访问人次数</TD>
				<TD><?= $result_set["data"]["c_visit_all"]; ?><br>（2002年11月4日以来）</TD>
				<TD><?= $result_set["data"]["c_visit_week"]; ?></TD>
				<TD><?= $result_set["data"]["c_visit_day"]; ?></TD>
			</TR>
		</TABLE>
		<TABLE WIDTH="98%" BORDER="1" CELLSPACING="1" CELLPADDING="1">
			<TR>
				<TD colspan="2" style="text-align:left; color:brown;">
					*登陆人次数按注册用户计算，不包含游客。当前主题/文章数不包含已删除文章。
				</TD>
			</TR>
		</TABLE>
		<TABLE WIDTH="98%" BORDER="1" CELLSPACING="1" CELLPADDING="1" style="color:orange;">
			<TR>
				<TD colspan="8">版块统计结果（全部/最近7天）</TD>
			</TR>
			<TR style="height:0">
				<TD width="20%"></TD>
				<TD width="14%"></TD>
				<TD width="12%"></TD>
				<TD width="10%"></TD>
				<TD width="12%"></TD>
				<TD width="10%"></TD>
				<TD width="12%"></TD>
				<TD width="10%"></TD>
			</TR>
			<TR>
				<TD>版块名称</TD>
				<TD>奖励/推荐</TD>
				<TD colspan="2">当前主题数</TD>
				<TD colspan="2">当前文章数</TD>
				<TD colspan="2">浏览文章数</TD>
			</TR>
<?php
	$c_topic_all = $result_set["data"]["c_topic_all"];
	$c_article_all = $result_set["data"]["c_article_all"];
	$s_view_all = $result_set["data"]["s_view_all"];
	$c_topic_week = $result_set["data"]["c_topic_week"];
	$c_article_week = $result_set["data"]["c_article_week"];
	$s_view_week = $result_set["data"]["s_view_week"];

	foreach ($result_set["data"]["sections"] as $row_section)
	{
		$c_topic = $row_section["c_topic"];
		$c_article = $row_section["c_article"];
		$s_view = $row_section["s_view"];
		$c_topic_p = $row_section["c_topic_p"];
		$c_article_p = $row_section["c_article_p"];
		$s_view_p = $row_section["s_view_p"];
?>
			<TR>
				<TD><?= $row_section["t_class"]." / ".$row_section["t_section"]; ?></TD>
				<TD><img src="images/<?= ($row_section["exp_get"]?"tick":"cross"); ?>.gif">&nbsp;<img src="images/<?= ($row_section["recommend"]?"tick":"cross"); ?>.gif"></TD>
				<TD><?= $c_topic; ?>(<?= ($c_topic_all?round($c_topic/$c_topic_all*100,1)."%":"-"); ?>)</TD>
				<TD style="color:<?= ($c_topic_week?($c_topic_p/$c_topic_week>$c_topic/$c_topic_all?"red":"green"):"orange"); ?>"><?= $c_topic_p; ?>(<?= ($c_topic_week?round($c_topic_p/$c_topic_week*100,1)."%":"-"); ?>)</TD>
				<TD><?= $c_article; ?>(<?= ($c_article_all?round($c_article/$c_article_all*100,1)."%":"-"); ?>)</TD>
				<TD style="color:<?= ($c_topic_week?($c_article_p/$c_article_week>$c_article/$c_article_all?"red":"green"):"orange"); ?>"><?= $c_article_p; ?>(<?= ($c_article_week?round($c_article_p/$c_article_week*100,1)."%":"-"); ?>)</TD>
				<TD><?= $s_view; ?>(<?= ($s_view_all?round($s_view/$s_view_all*100,1)."%":"-"); ?>)</TD>
				<TD style="color:<?= ($c_topic_week?($s_view_p/$s_view_week>$s_view/$s_view_all?"red":"green"):"orange"); ?>"><?= $s_view_p; ?>(<?= ($s_view_week?round($s_view_p/$s_view_week*100,1)."%":"-"); ?>)</TD>
			</TR>
<?php
	}
?>
			<TR>
				<TD colspan=8 style="text-align:left; color:brown;">
					“奖励”指在该版块发帖可以获得经验值<br>
					“推荐”指该版块为被推荐阅读的版块
				</TD>
			<TR>
		</TABLE>
		<TABLE WIDTH="98%" BORDER="1" CELLSPACING="1" CELLPADDING="1">
			<TR>
				<TD colspan="2" style="text-align:left; color:gray;">
					本分析报告于 <?= date("Y-m-d H:i:s"); ?> 更新。
				</TD>
			</TR>
		</TABLE>
	</center>
</body>
</html>
