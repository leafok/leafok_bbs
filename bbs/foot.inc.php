<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The page footer. A theme may carry a copy of this file next to its own views; when the page
	// being rendered is in such a theme, that copy is the footer and nothing below is printed. The
	// views keep including this one, so the split costs them nothing.
	global $BBS_theme_set;
	global $BBS_theme_current;

	$foot_theme_file = "";

	// only a registered theme is looked for, because the name is what a request can influence
	if (isset($BBS_theme_set[$BBS_theme_current]))
	{
		$foot_theme_file = __DIR__ . "/themes/" . $BBS_theme_current . "/foot.inc.php";

		if (!is_file($foot_theme_file))
		{
			$foot_theme_file = "";
		}
	}

	if ($foot_theme_file != "")
	{
		include $foot_theme_file;

		return;
	}

	echo <<<HTML
	<p align="center">
	HTML;

	// which layout this page is being read in, and the link to the other one
	$theme_links = theme_switch_links();

	echo <<<HTML
		| {$theme_links}
	HTML;

	if ($_SESSION["BBS_uid"]>0)
	{
		echo <<<HTML
			| <a class="s4" href="update_pref.php" target=_blank>个人设定</a>
		HTML;
	}
	else
	{
		echo <<<HTML
			| <a class="s4" href="user_reg.php">用户注册</a>
			| <a class="s4" href="user_reset_pass.php">密码重置</a>
		HTML;
	}

	echo <<<HTML
		| <a class="s4" href="search_user.php?online=1" target=_blank>在线用户</a>
	HTML;

	if ($_SESSION["BBS_uid"] > 0)
	{
		echo <<<HTML
			| <a class="s4" href="msg_read.php" target=_blank>查看信件</a>
			| <a class="s4" href="upload_manage.php" target=_blank>上传管理</a>
		HTML;
	}

	if (isset($result_set) && isset($result_set["data"]["sid"]) && $_SESSION["BBS_priv"]->checkpriv($result_set["data"]["sid"], S_MAN_S))
	{
		echo <<<HTML
			| <a class="s4" href="section_setting.php?sid={$result_set["data"]["sid"]}" target=_blank>版块设定</a>
		HTML;
	}

	if ($_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		echo <<<HTML
			| <a class="s4" href="/manage/" target=_blank>系统管理</a>
		HTML;
	}

	$user_tz = (new DateTimeImmutable("", $_SESSION["BBS_user_tz"]))->format("e (\U\T\C P)");

	// Calculate executing durations
	$page_exec_duration = round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000, 2);
	$lml_exec_duration = (defined("_BBS_LML_LIB_") && $lml_total_exec_duration > 0) ?
							 ("，LML渲染使用" . round($lml_total_exec_duration * 1000 * 1000, 0) . "微秒") : "";

	echo <<<HTML
		| <a class="s4" href="view_article.php?id=472080" target=_blank>常见问题</a> |
	</p>
	<p align="center" style="color:gray;">
		Copyright &copy; {$BBS_copyright_duration} <a class="s8" href="/" target=_blank>{$BBS_name}({$BBS_host_name})</a> All Rights Reserved<br />
		时间显示基于用户时区设置：<a class="s8" href="update_pref.php" target=_blank>{$user_tz}</a><br />
		页面运行使用{$page_exec_duration}毫秒{$lml_exec_duration}
	</p>
	HTML;
