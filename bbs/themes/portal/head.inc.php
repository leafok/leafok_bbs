<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	echo <<<HTML
	<table width="1050" border="0" cellpadding="0" cellspacing="0">
		<tr height=5>
			<td></td>
		</tr>
		<tr>
		<td width="20">&nbsp;</td>
		<td width="150" align="left">
			<img src="/images/logo/fenglinonline.gif" width="130" height="50">
		</td>
		<td width="450" align="center">
		</td>
		<td width="100" align="right">
	HTML;

	if ($_SESSION["BBS_uid"] > 0)
	{
		$username = htmlspecialchars($_SESSION["BBS_username"], ENT_HTML401, 'UTF-8');

		echo <<<HTML
			当前用户：{$username}<br />
			[<a href="/bbs/logout.php">退出登录</a>]
		HTML;
	}
	else
	{
		echo <<<HTML
			[<a href="/bbs/">用户登录</a>]<br />
			[<a href="/bbs/user_reg.php">我要注册</a>]
		HTML;
	}

	$current_time = (new DateTimeImmutable("", $_SESSION["BBS_user_tz"]))->format("Y-m-d H:i");

	echo <<<HTML
		</td>
		<td width="20">
		</td>
		</tr>
		<tr height=5>
			<td></td>
		</tr>
	</table>
	<table width="1050" border="0" cellpadding="0" cellspacing="0">
		<tr class="guide_bar">
			<td width="20">&nbsp;</td>
			<td width="500"><a href="home.php" class="guide">首 页</a>
				| <a href="excerption.php" class="guide">精品荟萃</a>
				| <a href="about_us.php" class="guide">关于我们</a>
			</td>
			<td width="220" align="right">
				<a href="" class="guide" onclick="return false">{$current_time}</a>
			</td>
			<td width="20">&nbsp;</td>
		</tr>
	</table>
	HTML;
