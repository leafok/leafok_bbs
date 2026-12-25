<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!isset($result_set))
	{
		exit();
	}

	$css_file = get_theme_file('css/default');
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>欢迎光临<?= $BBS_name; ?></title>
<link rel="stylesheet" href="<?= $css_file; ?>" type="text/css">
<style type="text/css">
TR.t1
{
	background-color: #f0f5f5;
}
</style>
<script type="text/javascript">
cur_cid=0;

function ch_cid(cid)
{
	if (cur_cid != cid)
	{
		old_cid = cur_cid;
		cur_cid = cid;
		// the IE-only all() accessor is not a function outside internet explorer, so the
		// class folding below looks its elements up by id
		if (old_cid != 0)
		{
			old_class = document.getElementById("class_" + old_cid);
			if (old_class != null)
				old_class.style.display="none";
		}
		if (cur_cid != 0)
		{
			cur_class = document.getElementById("class_" + cur_cid);
			if (cur_class != null)
				cur_class.style.display="block";
		}
	}
	return false;
}

window.addEventListener("load", () => {
	ch_cid(<?= $result_set["data"]["cid"]; ?>);
});

</script>
</head>
<body>
<center>
<table cols="3" cellSpacing="1" cellPadding="1" width="1050" border="0">
	<tr class="t1" height="25">
		<td colspan="3" align="left" style="color:green;">
<?php
	if (!$result_set["data"]["logged_in"])
	{
?>
		<?= $BBS_name; ?>&gt;&gt;欢迎光临
		[<a class="s2" href="index.php">登录</a>]
<?php
	}
	else
	{
?>
		<?= $BBS_name; ?>&gt;&gt;欢迎回来 <font color=blue><?= htmlspecialchars($result_set["data"]["username"], ENT_HTML401, 'UTF-8'); ?></font>
<?php
		if ($result_set["data"]["new_msg"] > 0)
		{
?>
		[<a class="s6" href="msg_read.php" target=_blank><?= $result_set["data"]["new_msg"]; ?>封新信件</a>]
<?php
		}
?>
    	[<a class="s6" href="logout.php">退出</a>]
<?php
	}
?>
		</td>
	</tr>
	<tr height="1">
    	<td colspan="3">
    	</td>
	</tr>
	<tr class="t1">
    	<td width="15%" align="center" valign="top">
			<table cellSpacing="1" cellPadding="1" width="100%" border="0">
				<tr>
		   			<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" height="2" bgcolor="#bdb76b"></td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
<?= $result_set["data"]["section_menu"]; ?>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" height="2" bgcolor="#bdb76b"></td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
			</table>
		</td>
		<td width="70%" align="center" valign="top">
			<table cellSpacing="0" cellPadding="3" width="90%" border="0">
				<tr class="t1">
					<td align="left" style="color: blue;">
						<marquee direction="left" height="25" scrollamount="2" scrolldelay="10" onmouseover="stop()" onmouseout="start()">
<?php
	foreach ($result_set["data"]["onshelf"] as $row)
	{
?>
							[<?= $row["dt"]; ?>]
							<a class="s2" href="view_article.php?id=<?= $row["aid"]; ?>" target=_blank><?= $row["title"]; ?></a>&nbsp;&nbsp;
<?php
	}
?>
    					</marquee>
					</td>
				</tr>
				<tr height="10">
					<td></td>
				</tr>
				<tr class="t1">
					<td align="left" style="font-family:楷体; font-size:14px; color:orange;">
						本站热点<img src="images/hotclosed.gif">
					</td></tr>
<?php
	foreach ($result_set["data"]["hotspots"] as $row)
	{
?>
				<tr class="t1">
					<td align="left" style="color:blue;">
						[<?= $row["s_title"]; ?>]
						<a class="s2" href="view_article.php?id=<?= $row["aid"]; ?>" target=_blank>
							<?= $row["title"]; ?>
						</a>
					</td>
				</tr>
<?php
	}
?>
				<tr height="10">
					<td></td>
				</tr>
				 <tr class="t1">
					<td align="left" width="80%" style="font-family:楷体; font-size:14px; color:orange;">
						最新发帖<img src="images/new1.gif">
					</td>
				</tr>
<?php
	foreach ($result_set["data"]["latest"] as $row)
	{
?>
				<tr class="t1">
					<td colspan=2 align="left" style="color:blue;">
						[<?= $row["s_title"]; ?>]
						<a class="s2" href="view_article.php?id=<?= $row["aid"]; ?>" target=_blank>
							<?= $row["title"]; ?>
						</a>
					</td>
				</tr>
<?php
	}
?>
				<tr height="5">
					<td></td>
				</tr>
			</table>
		</td>
    	<td width="15%" align="center" valign="top">
			<table cellSpacing="1" cellPadding="1" width="90%" border="0">
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" height="2" bgcolor="#bdb76b"></td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
						用户状态
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<font color=blue><?= $result_set["data"]["levelname"]; ?></font><br>
						<?= ($result_set["data"]["can_post"] ? "" : "仅限浏览"); ?>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
						管理团队
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="section_master_list.php" target="_blank">版主</a><br>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
						本站站规
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="doc/management.xml" target="_blank">论坛管理章程</a><br>
						<a class="s2" href="doc/bbs_master.xml" target="_blank">版主管理条例</a><br>
						<a class="s2" href="doc/board_manage.xml" target="_blank">版面管理条例</a><br>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
		    			站内搜索
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="search_user.php" target=_blank>用户</a> <a class="s2" href="search_user.php?friend=1" target=_blank>好友</a> <a class="s2" href="search_form_v2.php" target="_blank">文章</a>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
		    			精华区
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="../gen_ex/" target=_blank>浏览</a> <a class="s2" href="../gen_ex/pack/bbs_ex.chm">下载</a>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
		    			访问统计
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="statistics.php" target="_blank">综合分析</a><br>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" bgcolor="#ececec" style="color:orange;font-size:14px;font-family:楷体;">
		    			怀旧经典
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center">
						<a class="s2" href="/term" target="_blank">Web终端</a><img src="images/new1.gif"><br>
					</td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
				<tr>
					<td align="center" height="2" bgcolor="#bdb76b"></td></tr>
				<tr>
					<td align="center" height="10"></td></tr>
			</table>
		</td>
	</tr>
	<tr colspan="3" height="10">
    	<td></td>
	</tr>
</table>
</center>
<?php
	include __DIR__ . "/../../foot.inc.php";
?>
</body>
</html>
