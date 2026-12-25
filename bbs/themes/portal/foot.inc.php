<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	$theme_links = theme_switch_links();
	$user_tz = (new DateTimeImmutable("", $_SESSION["BBS_user_tz"]))->format("e (\U\T\C P)");

	// Log end time
	$page_exec_duration = round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000, 2);

	echo <<<HTML
	<table width="1050" border="0" cellpadding="0" cellspacing="0">
		<tr>
			<td height=5></td>
		</tr>
		<tr>
			<td height=1 bgcolor=gray></td>
		</tr>
		<tr>
			<td height=5></td>
		</tr>
		<tr height="20">
			<td align="center">
				Copyright &copy; {$BBS_copyright_duration} {$BBS_name}({$BBS_host_name}), All rights reserved.<br />
				用户时区设置：<a href="/bbs/update_pref.php" target=_blank>{$user_tz}</a><br />
				{$theme_links}<br />
				页面运行使用{$page_exec_duration}毫秒
			</td>
		</tr>
	</table>
	HTML;
