<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . "/../lib/db_query.inc.php";
require_once __DIR__ . "/../lib/db_open.inc.php";
require_once __DIR__ . "/../lib/common.inc.php";
require_once __DIR__ . "/../lib/client_addr.inc.php";
require_once __DIR__ . "/user_login.inc.php";

if (!defined("_BBS_SESSION_INIT_"))
{
	define("_BBS_SESSION_INIT_", 1);

	// The session id is concatenated into quoted SQL strings below. PHP only accepts
	// ids built from the characters allowed by session.sid_bits_per_character, so an
	// id cannot carry a quote today - but that safety comes from php.ini, not from
	// this code, so restrict it here instead of inheriting the assumption.
	function session_sid() : string
	{
		return preg_replace("/[^0-9a-zA-Z,-]/", "", session_id());
	}

	function force_login($msg = 1)
	{
		if (!isset($_SESSION["BBS_uid"]) || $_SESSION["BBS_uid"] == 0)
		{
			// The bbsviewer client names its JSON views explicitly with tn=; a redirect to
			// the HTML login page has no meaning there, so answer in the page envelope
			$client_theme = "";
			if (isset($_GET["tn"]) && is_string($_GET["tn"]))
			{
				$client_theme = trim($_GET["tn"]);
			}

			if ($client_theme == "bbsviewer")
			{
				$msg_text = ($msg == 2 ? "您已被强制退出，请重新登陆" :
					($msg == 3 ? "会话已过期，请重新登陆" : "你需要登录才能访问该页面"));

				header("Content-Type: application/json; charset=utf-8");
				exit(json_encode(array(
					"return" => array(
						"code" => -1,
						"message" => $msg_text,
						"errorFields" => array(),
					),
				)));
			}

			$redir = $_SERVER["SCRIPT_NAME"] .
				(isset($_SERVER["QUERY_STRING"]) ? "?" . $_SERVER["QUERY_STRING"] : "");
			header ("Location: ../bbs/index.php?msg=$msg&redir=" . urlencode($redir));
			exit();
		}
	}

	function keep_alive($db_conn)
	{
		try
		{
			$row = bbs_q_one($db_conn, "SELECT current_action FROM user_online WHERE SID = ?",
				array(session_sid()));
		}
		catch (BbsDbError $e)
		{
			return false;
		}

		if ($row != null)
		{
			switch($row["current_action"])
			{
				case "exit":
					try
					{
						bbs_q_exec($db_conn, "DELETE FROM user_online WHERE SID = ?", array(session_sid()));
					}
					catch (BbsDbError $e)
					{
						// The row is dropped by the retention job if this fails, and the
						// session ends either way, so the request must not change shape
						error_log("bbs: Delete online user error: " . $e->getMessage());
					}

					session_unset();
					session_destroy();
					force_login(2);
					break;
				case "reload":
					load_user_info($_SESSION["BBS_uid"], $db_conn);
					break;
			}
		}
		else
		{
			session_unset();
			session_destroy();
			force_login(3);
		}

		//Update user_online status
		$sql = "UPDATE user_online SET UID = ?, ip = ?, current_action = 'WWW', login_tm = ?, " .
				"last_tm = NOW() WHERE SID = ?";

		try
		{
			bbs_q_exec($db_conn, $sql, array(intval($_SESSION["BBS_uid"]), client_addr(),
				date("Y-m-d H:i:s", $_SESSION["BBS_login_tm"]), session_sid()));
		}
		catch (BbsDbError $e)
		{
			return false;
		}

		$_SESSION["BBS_last_action_tm"] = time();

		return true;
	}

	// Initiate Session
	session_name("BBS");

	// HttpOnly keeps the session id out of reach of JavaScript,
	// SameSite=Lax blocks it from being sent on cross-site requests
	$BBS_session_cookie_params = array(
		"lifetime"	=> $BBS_session_lifetime,
		"path"		=> "/",
		"secure"	=> (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] != "" && $_SERVER["HTTPS"] != "off"),
		"httponly"	=> true,
		"samesite"	=> "Lax",
	);

	// A returning visitor carries the cookie already, so session_start() leaves it
	// untouched and the refresh below keeps the expiry sliding. For a new visitor
	// session_start() sends it with these same attributes, where a second copy
	// would only be a duplicate header.
	$BBS_cookie_returning = (string) ($_COOKIE[session_name()] ?? "") !== "";

	session_set_cookie_params($BBS_session_cookie_params);
	session_cache_limiter("nocache");
	session_start();

	if ($BBS_cookie_returning)
	{
		setcookie(session_name(), session_id(), array(
			"expires"	=> time() + $BBS_session_lifetime,
			"path"		=> "/",
			"secure"	=> $BBS_session_cookie_params["secure"],
			"httponly"	=> true,
			"samesite"	=> "Lax",
		));
	}

	if (!isset($_SESSION["BBS_uid"]))
	{
		$_SESSION["BBS_uid"] = 0;
		$_SESSION["BBS_priv"] = new user_priv(0, $db_conn);
		$_SESSION["BBS_username"] = "";
		$_SESSION["BBS_user_tz"] = new DateTimeZone($BBS_timezone);
		// empty means "not chosen yet", which is what lets the device guess below apply;
		// storing "default" here would outvote it on a visitor's first request
		$_SESSION["BBS_theme_name"] = "";
		$_SESSION["BBS_login_tm"] = time();
		$_SESSION["BBS_last_action_tm"] = time();
		$_SESSION["BBS_last_sub_tm"] = 0;
		$_SESSION["BBS_last_msg_check"] = 0;
		$_SESSION["BBS_new_msg"] = 0;

		// Recover session from user_online table
		$sql = "SELECT user_online.UID, user_list.username, login_tm, last_tm
				FROM user_online INNER JOIN user_list ON user_online.UID = user_list.UID
				WHERE SID = ?";
		try
		{
			$row = bbs_q_one($db_conn, $sql, array(session_sid()));
		}
		catch (BbsDbError $e)
		{
			echo (bbs_db_error_logged("Query user_online error: ", $e->getMessage(), $e->sql));
			exit();
		}

		if ($row != null)
		{
			//Load User Information
			if (load_user_info($row["UID"], $db_conn) == 0)
			{
				$_SESSION["BBS_uid"] = intval($row["UID"]);
				$_SESSION["BBS_username"] = $row["username"];
				$_SESSION["BBS_login_tm"] = strtotime($row["login_tm"]);
				$_SESSION["BBS_last_action_tm"] = strtotime($row["last_tm"]);
			}
		}

		if (client_addr() != "")
		{
			try
			{
				bbs_q_exec($db_conn, "INSERT INTO visit_log(dt, IP) VALUES(NOW(), ?)", array(client_addr()));
			}
			catch (BbsDbError $e)
			{
				echo (bbs_db_error_logged("Add visit log error: ", $e->getMessage(), $e->sql));
				exit();
			}

			try
			{
				bbs_q_exec($db_conn, "DELETE FROM user_online WHERE SID = ?", array(session_sid()));
			}
			catch (BbsDbError $e)
			{
				echo (bbs_db_error_logged("Delete online user error: ", $e->getMessage(), $e->sql));
				exit();
			}

			try
			{
				bbs_q_exec($db_conn, "INSERT INTO user_online(SID, UID, ip, login_tm, last_tm) VALUES(?, ?, ?, NOW(), NOW())",
					array(session_sid(), intval($_SESSION["BBS_uid"]), client_addr()));
			}
			catch (BbsDbError $e)
			{
				echo (bbs_db_error_logged("Add online user error: ", $e->getMessage(), $e->sql));
				exit();
			}
		}
	}

	// Which theme this request renders, decided after session_start() because the call above
	// repopulates $_SESSION: a ?theme= naming no registered theme is ignored rather than stored,
	// so a typo cannot leave a visitor on a theme with no views, and the device guess only
	// applies until the visitor or a link has chosen one.
	require_once __DIR__ . "/theme.inc.php";

	$BBS_theme_wanted = (isset($_GET["theme"]) ? trim((string) $_GET["theme"]) : "");
	$BBS_theme_saved = (isset($_SESSION["BBS_theme_name"]) ? $_SESSION["BBS_theme_name"] : "");

	if ($BBS_theme_saved == "" && isset($_COOKIE["BBS_theme"]))
	{
		$BBS_theme_saved = trim((string) $_COOKIE["BBS_theme"]);
	}

	$BBS_theme_choice = theme_select($BBS_theme_wanted, $BBS_theme_saved,
		(isset($_SERVER["HTTP_USER_AGENT"]) ? (string) $_SERVER["HTTP_USER_AGENT"] : ""));

	if ($BBS_theme_choice != "")
	{
		$_SESSION["BBS_theme_name"] = $BBS_theme_choice;

		if ((string) ($_COOKIE["BBS_theme"] ?? "") !== $BBS_theme_choice)
		{
			setcookie("BBS_theme", $BBS_theme_choice, array(
				"expires"	=> time() + 60 * 60 * 24 * 30,
				"path"		=> "/",
				"secure"	=> $BBS_session_cookie_params["secure"],
				"httponly"	=> true,
				"samesite"	=> "Lax",
			));
		}
	}

	//Keep alive
	if (time() - $_SESSION["BBS_last_action_tm"] >= $BBS_keep_alive_interval)
	{
		if (!keep_alive($db_conn))
		{
			exit();
		}
	}
}
