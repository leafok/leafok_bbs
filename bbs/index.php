<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/../lib/vn_gif.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$msg_list = array(
		0	=> "",
		1	=> "你需要登录才能访问该页面",
		2	=> "您已被强制退出，请重新登陆",
		3	=> "会话已过期，请重新登陆",
	);

	$mfa = (isset($_GET["mfa"]) && $_GET["mfa"] == "1" ? 1 : 0);
	$ch_passwd = (isset($_GET["ch_passwd"]) && $_GET["ch_passwd"] == "1" ? 1 : 0);
	$redir = (isset($_GET["redir"]) ? $_GET["redir"] : "main.php");
	$msg = (isset($_GET["msg"]) ? intval($_GET["msg"]) : 0);

	// Only accept plain relative locations, otherwise an attacker could turn this
	// page into an open redirect or inject scripts through the "redir" parameter.
	// Allowed characters cover the URL-encoded query strings produced by
	// force_login(), list.php, etc. ":" is rejected, so schemes such as
	// "javascript:" and "https://" cannot be used.
	if (strlen($redir) > 1024 ||
		!preg_match("/^[A-Za-z0-9_.%+=&?#\/-]+$/", $redir) ||
		str_contains($redir, "//"))
	{
		$redir = "main.php";
	}

	if ($_SESSION["BBS_uid"] > 0 && $ch_passwd == 0 && $msg == 0)
	{
		header ("Location: $redir");
		exit();
	}

	$result_set["data"] = array(
		"redir" => $redir,
		"mfa" => $mfa,
		"ch_passwd" => $ch_passwd,
		"msg_text" => (isset($msg_list[$msg]) ? $msg_list[$msg] : ""),
		"username" => $_SESSION["BBS_username"],
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/index", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
