<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	//All
	$rs = mysqli_query($db_conn, "SELECT COUNT(UID) AS c_user FROM user_list WHERE enable")
		or die("Query user error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_user_all = $row["c_user"];
	}
	else
	{
		$c_user_all = 0;
	}

	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_topic FROM bbs WHERE TID = 0 AND visible")
		or die("Query topic error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_topic_all = $row["c_topic"];
	}
	else
	{
		$c_topic_all = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_article FROM bbs WHERE visible")
		or die("Query article error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_article_all = $row["c_article"];
	}
	else
	{
		$c_article_all = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT SUM(view_count) AS s_view FROM bbs WHERE TID = 0")
		or die("Query view error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$s_view_all = intval($row["s_view"]);
	}
	else
	{
		$s_view_all = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT MAX(ID) AS c_login FROM user_login_log")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_login_all = $row["c_login"];
	}
	else
	{
		$c_login_all = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT MAX(VID) AS c_visit FROM visit_log")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_visit_all = $row["c_visit"];
	}
	else
	{
		$c_visit_all = 0;
	}
	mysqli_free_result($rs);

	//Week
	$rs = mysqli_query($db_conn, "SELECT COUNT(user_list.UID) AS c_user FROM user_list
		INNER JOIN user_reginfo ON user_list.UID = user_reginfo.UID
		WHERE enable AND signup_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query user error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_user_week = $row["c_user"];
	}
	else
	{
		$c_user_week = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_topic FROM bbs
		WHERE TID = 0 AND visible AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query topic error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_topic_week = $row["c_topic"];
	}
	else
	{
		$c_topic_week = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_article FROM bbs
		WHERE visible AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query article error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_article_week = $row["c_article"];
	}
	else
	{
		$c_article_week = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT SUM(view_count) AS s_view FROM bbs
		WHERE TID = 0 AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query view error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$s_view_week = intval($row["s_view"]);
	}
	else
	{
		$s_view_week = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(ID) AS c_login FROM user_login_log
		WHERE login_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_login_week = $row["c_login"];
	}
	else
	{
		$c_login_week = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(VID) AS c_visit FROM visit_log
		WHERE dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_visit_week = $row["c_visit"];
	}
	else
	{
		$c_visit_week = 0;
	}
	mysqli_free_result($rs);

	//Day
	$rs = mysqli_query($db_conn, "SELECT COUNT(user_list.UID) AS c_user FROM user_list
		INNER JOIN user_reginfo ON user_list.UID = user_reginfo.UID
		WHERE enable AND signup_dt > SUBDATE(NOW(), INTERVAL 1 DAY)")
		or die("Query user error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_user_day = $row["c_user"];
	}
	else
	{
		$c_user_day = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_topic FROM bbs
		WHERE TID = 0 AND visible AND sub_dt > SUBDATE(NOW(), INTERVAL 1 DAY)")
		or die("Query topic error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_topic_day = $row["c_topic"];
	}
	else
	{
		$c_topic_day = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_article FROM bbs
		WHERE visible AND sub_dt > SUBDATE(NOW(), INTERVAL 1 DAY)")
		or die("Query article error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_article_day = $row["c_article"];
	}
	else
	{
		$c_article_day = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(ID) AS c_login FROM user_login_log
		WHERE login_dt > SUBDATE(NOW(), INTERVAL 1 DAY)")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_login_day = $row["c_login"];
	}
	else
	{
		$c_login_day = 0;
	}
	mysqli_free_result($rs);

	$rs = mysqli_query($db_conn, "SELECT COUNT(VID) AS c_visit FROM visit_log
		WHERE dt > SUBDATE(NOW(), INTERVAL 1 DAY)")
		or die("Query login error!");
	if ($row = mysqli_fetch_array($rs))
	{
		$c_visit_day = $row["c_visit"];
	}
	else
	{
		$c_visit_day = 0;
	}
	mysqli_free_result($rs);

	//Section detail
	$sections = array();
	$rs_section = mysqli_query($db_conn, "SELECT SID, section_class.title AS t_class,
		section_config.title AS t_section, exp_get, recommend FROM section_class
		INNER JOIN section_config ON section_class.CID = section_config.CID
		WHERE section_class.enable AND section_config.enable
		ORDER BY section_class.sort_order, section_config.sort_order")
		or die("Query section error!");

	while ($row_section = mysqli_fetch_array($rs_section))
	{
		$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_topic FROM bbs
			WHERE TID = 0 AND SID = " . $row_section["SID"] . " AND visible")
			or die("Query topic error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$c_topic = $row["c_topic"];
		}
		else
		{
			$c_topic = 0;
		}
		mysqli_free_result($rs);

		$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_article FROM bbs
			WHERE SID = " . $row_section["SID"] . " AND visible")
			or die("Query article error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$c_article = $row["c_article"];
		}
		else
		{
			$c_article = 0;
		}
		mysqli_free_result($rs);

		$rs = mysqli_query($db_conn, "SELECT SUM(view_count) AS s_view FROM bbs
			WHERE TID = 0 AND SID = " . $row_section["SID"])
			or die("Query view error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$s_view = intval($row["s_view"]);
		}
		else
		{
			$s_view = 0;
		}
		mysqli_free_result($rs);

		$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_topic FROM bbs
			WHERE TID = 0 AND SID = " . $row_section["SID"] .
			" AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
			or die("Query topic error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$c_topic_p = $row["c_topic"];
		}
		else
		{
			$c_topic_p = 0;
		}
		mysqli_free_result($rs);

		$rs = mysqli_query($db_conn, "SELECT COUNT(AID) AS c_article FROM bbs
			WHERE SID = " . $row_section["SID"] .
			" AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
			or die("Query article error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$c_article_p = $row["c_article"];
		}
		else
		{
			$c_article_p = 0;
		}
		mysqli_free_result($rs);

		$rs = mysqli_query($db_conn, "SELECT SUM(view_count) AS s_view FROM bbs
			WHERE TID = 0 AND SID = " . $row_section["SID"] .
			" AND sub_dt > SUBDATE(NOW(), INTERVAL 7 DAY)")
			or die("Query view error!");
		if ($row = mysqli_fetch_array($rs))
		{
			$s_view_p = intval($row["s_view"]);
		}
		else
		{
			$s_view_p = 0;
		}
		mysqli_free_result($rs);

		$sections[] = array(
			"t_class" => $row_section["t_class"],
			"t_section" => $row_section["t_section"],
			"exp_get" => $row_section["exp_get"],
			"recommend" => $row_section["recommend"],
			"c_topic" => $c_topic,
			"c_article" => $c_article,
			"s_view" => $s_view,
			"c_topic_p" => $c_topic_p,
			"c_article_p" => $c_article_p,
			"s_view_p" => $s_view_p,
		);
	}
	mysqli_free_result($rs_section);

	mysqli_close($db_conn);

	$result_set["data"] = array(
		"c_user_all" => $c_user_all,
		"c_topic_all" => $c_topic_all,
		"c_article_all" => $c_article_all,
		"s_view_all" => $s_view_all,
		"c_login_all" => $c_login_all,
		"c_visit_all" => $c_visit_all,
		"c_user_week" => $c_user_week,
		"c_topic_week" => $c_topic_week,
		"c_article_week" => $c_article_week,
		"s_view_week" => $s_view_week,
		"c_login_week" => $c_login_week,
		"c_visit_week" => $c_visit_week,
		"c_user_day" => $c_user_day,
		"c_topic_day" => $c_topic_day,
		"c_article_day" => $c_article_day,
		"c_login_day" => $c_login_day,
		"c_visit_day" => $c_visit_day,
		"sections" => $sections,
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/statistics", $_SESSION["BBS_theme_name"] ?? "");
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
