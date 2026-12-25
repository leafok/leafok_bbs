<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The phone footer: which layout is in use and the link out of it, who owns the software, and
	// what this request cost. The account links the shared footer prints (注册, 密码重置, 在线用户,
	// 查看信件, 上传管理, 版块设定, 系统管理, 常见问题) are not repeated here - the phone pages carry
	// the navigation their own headers offer.

	$theme_switch_links = theme_switch_links();

	$user_tz_name = (new DateTimeImmutable("", $_SESSION["BBS_user_tz"]))->format("e (\U\T\C P)");
	$page_cost = round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000, 2);
	$lml_cost = (defined("_BBS_LML_LIB_") && isset($lml_total_exec_duration) && $lml_total_exec_duration > 0) ?
		("，LML渲染使用" . round($lml_total_exec_duration * 1000, 2) . "毫秒") : "";

	echo <<<HTML
	<footer class="m_foot">
		<p class="m_switch">{$theme_switch_links}</p>
		<p class="m_copy">Copyright &copy; {$BBS_copyright_duration} <a class="s8" href="/">{$BBS_name}({$BBS_host_name})</a> All Rights Reserved</p>
		<p class="m_cost">页面运行使用{$page_cost}毫秒{$lml_cost}</p>
	</footer>
	HTML;
