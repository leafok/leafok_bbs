<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/section_list_gen.inc.php";
	require_once __DIR__ . "/message.inc.php";

	$result_set = bbs_result_set();

	// Keeps the message each step used to report for a driver failure
	$err_prefix = "Query data error: ";

	$redir = $_SERVER["SCRIPT_NAME"] .
		(isset($_SERVER["QUERY_STRING"]) ? "?" . urlencode($_SERVER["QUERY_STRING"]) : "");

	$sid = (isset($_GET["sid"]) ? intval($_GET["sid"]) : $BBS_default_sid);
	$ex = (isset($_GET["ex"]) && $_GET["ex"] == "1" ? 1 : 0);
	$reply = (isset($_GET["reply"]) && $_GET["reply"] == "1" ? 1 : 0);
	$use_nick = (isset($_GET["use_nick"]) && $_GET["use_nick"] == "0" ? 0 : 1);
	$sort = (isset($_GET["sort"]) ? $_GET["sort"] : "topic");
	$search_text = (isset($_GET["search_text"]) ? $_GET["search_text"] : "");
	$page = (isset($_GET["page"]) ? intval($_GET["page"]) : 1);
	$rpp = (isset($_GET["rpp"]) ? intval($_GET["rpp"]) : 20);

	if (!in_array($rpp, $BBS_list_rpp_options))
	{
		$rpp = $BBS_list_rpp_options[0];
	}

	if (!$_SESSION["BBS_priv"]->checkpriv($sid, S_LIST))
	{
		force_login();
	}

	switch($sort)
	{
		case "topic":
			$sort_sql = "sub_dt DESC"; //sub_dt
			break;
		case "reply":
			$sort_sql = "last_reply_dt DESC";
			break;
		case "hot":
			$sort_sql = "(view_count + reply_count) DESC";
			break;
		default:
			bbs_fail($result_set, -1, "不支持的排序方式");
	}

	// The list is filtered by flags and a title pattern, so the statement is
	// assembled here and its values are bound by the query layer
	$where = " WHERE SID = ? AND visible" .
		($reply ? "" : " AND TID = 0") .
		($ex ? " AND excerption" : "") .
		" AND title LIKE ?";
	$where_param = array($sid, "%" . $search_text . "%");

	try
	{
		$section = bbs_q_one($db_conn,
			"SELECT section_config.sname, section_config.title AS s_title,
				section_config.announcement, section_class.title AS c_title, section_class.cname
				FROM section_config INNER JOIN section_class ON section_config.CID = section_class.CID
				WHERE section_config.SID = ? AND section_config.enable AND section_class.enable",
			array($sid));
		if ($section === null)
		{
			bbs_fail($result_set, -1, "版块不存在");
		}

		$class_title = $section["c_title"];
		$class_name = $section["cname"];
		$section_name = $section["sname"];
		$section_title = $section["s_title"];
		$announcement = $section["announcement"];

		// The count has no order to exploit, only columns to test, and bbs_cover carries
		// visible and title, so the section is walked inside the index instead of row by
		// row. The planner prices that index from a sampled rows-per-key estimate which
		// reads 6000 for the 3318 rows of the busiest section even after ANALYZE TABLE,
		// and prefers bbs_list with one lookup per row: 4.5 ms against 1.0 ms. Every
		// other section picks bbs_cover on its own and forcing lost on none of the
		// shapes measured, the excerption filter and an absent keyword included
		$toa = bbs_q_value($db_conn, "SELECT count(*) AS article_count FROM bbs FORCE INDEX (bbs_cover)" . $where, $where_param);

		$page_total = ceil($toa / $rpp);
		if ($page > $page_total)
		{
			$page = $page_total;
		}

		if ($page <= 0)
		{
			$page = 1;
		}

		if ($_SESSION["BBS_uid"] > 0 && time() - $_SESSION["BBS_last_msg_check"] >= $BBS_check_msg_interval)
		{
			$_SESSION["BBS_new_msg"] = check_new_msg($_SESSION["BBS_uid"], $db_conn);
			$_SESSION["BBS_last_msg_check"] = time();
		}

		$section_select_options = section_list_gen($db_conn);

		// Fill up result data
		$result_set["data"] = array(
			"redir" => $redir,
			"sid" => $sid,
			"ex" => $ex,
			"reply" => $reply,
			"use_nick" => $use_nick,
			"sort" => $sort,
			"search_text" => $search_text,
			"page" => $page,
			"rpp" => $rpp,
			"page_total" => $page_total,

			"class_title" => $class_title,
			"class_name" => $class_name,
			"section_name" => $section_name,
			"section_title" => $section_title,
			"announcement" => $announcement,
			"section_masters" => array(),

			"section_select_options" => $section_select_options,

			"articles" => array(),
		);

		// Query section master
		$err_prefix = "Query section master error: ";
		$master_list = bbs_q($db_conn,
			"SELECT user_list.UID, user_list.username, section_master.major FROM section_master
				INNER JOIN user_list ON section_master.UID = user_list.UID
				WHERE SID = ? AND section_master.enable AND (NOW() BETWEEN begin_dt AND end_dt)
				ORDER BY major DESC",
			array($sid));

		foreach ($master_list as $row)
		{
			array_push($result_set["data"]["section_masters"], array(
				"uid" => $row["UID"],
				"username" => $row["username"],
				"major" => $row["major"],
			));
		}

		// Query articles. $page_total comes from ceil() and so is a float, while
		// LIMIT only takes integers
		$err_prefix = "Query article list error: ";

		// The reply listing has no TID to anchor bbs_list on, so bbs_mixed is the
		// only index that can hand the rows over in the order asked for. The planner
		// walks away from it once the offset grows and reads and sorts the whole
		// section instead - 7.3 ms against 1.9 ms at offset 200. The hint cannot
		// change which rows and in which order they come, only how they are found
		$article_list = bbs_q($db_conn,
			"SELECT * FROM bbs" . ($reply ? " FORCE INDEX (bbs_mixed)" : "") . $where .
			" ORDER BY ontop DESC, " .
			($reply ? "sub_dt DESC" : $sort_sql) .
			" LIMIT ?, ?",
			array_merge($where_param, array((int) (($page - 1) * $rpp), $rpp)));
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	$visited_aid_list = array();

	if ($_SESSION["BBS_uid"] > 0)
	{
		$aid_list = array(-1);

		foreach ($article_list as $row)
		{
			if ((new DateTimeImmutable("-" . $BBS_new_article_period . " day")) < (new DateTimeImmutable($row["sub_dt"])))
			{
				array_push($aid_list, intval($row["AID"]));
			}
			else
			{
				array_push($visited_aid_list, $row["AID"]);
			}
		}

		if (count($aid_list) > 1)
		{
			$aid_placeholders = implode(", ", array_fill(0, count($aid_list), "?"));

			try
			{
				$err_prefix = "Query view_article_log error: ";
				$view_log_list = bbs_q($db_conn,
					"SELECT AID FROM view_article_log WHERE AID IN ($aid_placeholders) AND UID = ?",
					array_merge($aid_list, array($_SESSION["BBS_uid"])));
			}
			catch (BbsDbError $e)
			{
				bbs_fail_db($result_set, $err_prefix, $e);
			}

			foreach ($view_log_list as $row_view)
			{
				array_push($visited_aid_list, $row_view["AID"]);
			}
		}
	}

	$author_list = array();

	foreach ($article_list as $row)
	{
		// Rewrite title with "Re: Re: " prefix into "Re: ... "
		$title = $row["title"];
		if ($row["TID"] != 0)
		{
			$j = 0;
			while (substr_compare($row["title"], "Re: ", $j, strlen("Re: ")) == 0)
			{
				$j += strlen("Re: ");
			}
			if ($j >= strlen("Re: Re: "))
			{
				$title = "Re: ... " . substr($row["title"], $j);
			}
		}

		array_push($result_set["data"]["articles"], array(
			"aid" => $row["AID"],
			"tid" => $row["TID"],
			"title" => $title,
			"sub_dt" => (new DateTimeImmutable($row["sub_dt"]))->setTimezone($_SESSION["BBS_user_tz"]),
			"length" => $row["length"],
			"icon" => $row["icon"],
			"uid" => $row["UID"],
			"username" => $row["username"],
			"nickname" => $row["nickname"],
			"reply_count" => $row["reply_count"],
			"view_count" => $row["view_count"],
			"transship" => $row["transship"],
			"lock" => $row["lock"],
			"ontop" => $row["ontop"],
			"excerption" => $row["excerption"],
			"gen_ex" => $row["gen_ex"],
			"last_reply_dt" => (new DateTimeImmutable($row["last_reply_dt"]))->setTimezone($_SESSION["BBS_user_tz"]),
			"last_reply_uid" => $row["last_reply_UID"],
			"last_reply_username" => $row["last_reply_username"],
			"last_reply_nickname" => $row["last_reply_nickname"],
			"visited" => (($_SESSION["BBS_uid"] > 0 && ($row["UID"] == $_SESSION["BBS_uid"] || in_array($row["AID"], $visited_aid_list))) ? 1 : 0),
		));

		if (!isset($author_list[$row["UID"]]))
		{
			$author_list[$row["UID"]] = true;
		}
		if (!isset($author_list[$row["last_reply_UID"]]))
		{
			$author_list[$row["last_reply_UID"]] = true;
		}

		unset($title);
	}

	$uid_list = array(-1);
	foreach ($author_list as $uid => $status)
	{
		array_push($uid_list, intval($uid));
	}
	unset($author_list);

	$author_list = array();

	$uid_placeholders = implode(", ", array_fill(0, count($uid_list), "?"));

	try
	{
		$err_prefix = "Query user list error: ";
		$enable_list = bbs_q($db_conn,
			"SELECT UID FROM user_list WHERE UID IN ($uid_placeholders) AND enable",
			$uid_list);
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	foreach ($enable_list as $row)
	{
		$author_list[$row["UID"]] = true;
	}

	$result_set["data"]["author_list"] = $author_list;
	unset($author_list);

	// Cleanup
	unset($redir);
	unset($sid);
	unset($ex);
	unset($reply);
	unset($use_nick);
	unset($sort);
	unset($search_text);
	unset($where);
	unset($where_param);
	unset($article_list);
	unset($visited_aid_list);
	unset($page);
	unset($rpp);
	unset($page_total);

	unset($class_title);
	unset($class_name);
	unset($section_name);
	unset($section_title);
	unset($announcement);

	unset($section_select_options);

	// Output with theme view
	include bbs_render("view/list", $result_set);
