<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-FileContributor: 2026 老黑噜 <51919849+ytht@users.noreply.github.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The H5 footer. bbs/foot.inc.php prefers a footer shipped next to the theme's
	// own views, so even a page that borrows a desktop view still tells the reader
	// which layout is in use and offers the way out. The account links of the shared
	// footer are not repeated here: the H5 pages carry their own navigation.

	$page_cost = round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000, 2);
	$lml_cost = (defined("_BBS_LML_LIB_") && isset($lml_total_exec_duration) && $lml_total_exec_duration > 0) ?
		("，LML渲染使用" . round($lml_total_exec_duration * 1000, 2) . "毫秒") : "";

	// The converted views set $h5_own_nav: they carry their own navigation, so the account links are
	// added only for a page that borrowed a desktop view and therefore has none. The switch bar, the
	// copyright and the run time are the same either way - one footer, not two places to keep in step.
	$own_nav = !empty($h5_own_nav);

	if ($own_nav)
	{
		$nav_row = "";
	}
	else
	{
		$account_links = ($_SESSION["BBS_uid"] > 0) ?
			'<a href="update_pref.php">个人设定</a> | <a href="msg_read.php">查看信件</a> | ' :
			'<a href="user_reg.php">用户注册</a> | <a href="user_reset_pass.php">密码重置</a> | ';

		$nav_row = '<p class="h5-links">' . $account_links .
			'<a href="search_user.php?online=1">在线用户</a> | <a href="main.php">首页</a></p>';
	}

	echo '<div class="bbs-theme-switch">' . theme_switch_links() . '</div>' . $nav_row .
		'<p class="h5-foot">' .
		'Copyright &copy; ' . htmlspecialchars((string) $BBS_copyright_duration, ENT_QUOTES, 'UTF-8') .
		' <a href="/">' . htmlspecialchars((string) $BBS_name, ENT_QUOTES, 'UTF-8') . '</a><br>' .
		'页面运行使用' . $page_cost . '毫秒' . $lml_cost . '</p>';
