<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/lml.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	force_login();

	$uid = (isset($_GET["uid"]) ? intval($_GET["uid"]) : 0);
	$sent = (isset($_GET["sent"]) && $_GET["sent"] == "1");
	$page = (isset($_GET["page"]) ? intval($_GET["page"]) : 1);
	$rpp = (isset($_GET["rpp"]) ? intval($_GET["rpp"]) : 10);

	if (!in_array($rpp, $BBS_msg_rpp_options))
	{
		$rpp = $BBS_msg_rpp_options[0];
	}

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$nickname = "";
	if ($uid > 0)
	{
		if (!$_SESSION["BBS_priv"]->checkpriv(0, S_MSG) || $uid == $BBS_sys_uid)
		{
			$uid = 0;
		}
		else
		{
			$sql = "SELECT nickname FROM user_pubinfo WHERE UID = $uid";

			$rs = mysqli_query($db_conn, $sql);
			if ($rs == false)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Query user error: ", mysqli_error($db_conn));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}

			if ($row = mysqli_fetch_array($rs))
			{
				$nickname = $row["nickname"];
			}
			else
			{
				$result_set["return"]["code"] = -1;
				$result_set["return"]["message"] = "用户不存在";
			}
			mysqli_free_result($rs);
		}
	}

	$unread_msg_count = 0;
	if (!$sent)
	{
		$sql = "SELECT COUNT(MID) AS msg_count FROM bbs_msg WHERE " . ($sent ? "fromUID" : "toUID") .
				" = " .	$_SESSION["BBS_uid"] . " AND new AND " . ($sent ? "s_deleted" : "deleted") . " = 0";

		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query msg count error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($row = mysqli_fetch_array($rs))
		{
			$unread_msg_count = $row["msg_count"];
		}
		mysqli_free_result($rs);
	}


	$sql = "SELECT COUNT(MID) AS msg_count FROM bbs_msg WHERE " . ($sent ? "fromUID" : "toUID") .
			" = " . $_SESSION["BBS_uid"] . " AND " . ($sent ? "s_deleted" : "deleted") . " = 0";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query msg count error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$toa = 0;
	if ($row = mysqli_fetch_array($rs))
	{
		$toa = $row["msg_count"];
	}
	mysqli_free_result($rs);

	$page_total = ceil($toa / $rpp);
	if ($page > $page_total)
	{
		$page = $page_total;
	}

	if ($page <= 0)
	{
		$page = 1;
	}

	// Fill up result data
	$result_set["data"] = array(
		"uid" => $uid,
		"nickname" => $nickname,
		"sent" => $sent,
		"page" => $page,
		"rpp" => $rpp,
		"page_total" => $page_total,
		"msg_count" => $toa,
		"unread_msg_count" => $unread_msg_count,

		"messages" => array(),
	);

	// A letter outlives whichever side of it is purged, so the counterpart on the far side of
	// this join may have no row to name it by
	$sql = "SELECT bbs_msg.*,
			(SELECT username FROM user_list WHERE user_list.UID = bbs_msg.fromUID) AS sender_username,
			(SELECT IFNULL(nickname, '（已升天用户）') AS nickname FROM user_pubinfo WHERE user_pubinfo.UID = bbs_msg.fromUID) AS sender_nickname,
			IFNULL(nickname, '（已升天用户）') AS nickname FROM bbs_msg LEFT JOIN user_pubinfo ON " .
			($sent ? "toUID" : "fromUID") . " = user_pubinfo.UID WHERE " .
			($sent ? "fromUID" : "toUID") . " = " . $_SESSION["BBS_uid"] .
			" AND " . ($sent ? "s_deleted" : "deleted") .
			" = 0 ORDER BY MID DESC LIMIT " .
			(($page - 1) * $rpp) . ", $rpp";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query message error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$unread_mid_list = array(-1);
	while ($row = mysqli_fetch_array($rs))
	{
		array_push($result_set["data"]["messages"], array(
			"mid" => $row["MID"],
			"uid" => ($sent ? $row["toUID"] : $row["fromUID"]),
			"subject" => $row["subject"],
			"content" => $row["content"],
			"send_dt" => (new DateTimeImmutable($row["send_dt"]))->setTimezone($_SESSION["BBS_user_tz"]),
			"new" => $row["new"],
			"nickname" => $row["nickname"],
			"sender_username" => (string) ($row["sender_username"] ?? ""),
			"sender_nickname" => ($row["sender_nickname"] ?? $row["nickname"]),
		));

		if (!$sent && $row["new"])
		{
			array_push($unread_mid_list, $row["MID"]);
		}

	}
	mysqli_free_result($rs);

	// Clearing the page is the only write this page does, and it stays a GET
	// because the page is a listing. A request whose source names another host, an
	// image tag on somebody else's site, shows the messages but leaves them unread
	if (!$sent && count($unread_mid_list) > 1 && !bbs_source_mismatch())
	{
		$sql = "UPDATE bbs_msg SET new = 0 WHERE MID IN (" .
				implode(",", $unread_mid_list) .
				")";

		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Update message error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}

	mysqli_close($db_conn);

	// Cleanup
	unset($uid);
	unset($nickname);
	unset($sent);
	unset($page);
	unset($rpp);
	unset($page_total);
	unset($toa);
	unset($unread_msg_count);
	unset($unread_mid_list);

	// Output with theme view
	$theme_view_file = get_theme_file("view/msg_read", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
