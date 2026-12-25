<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/lml.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/message.inc.php";
	require_once __DIR__ . "/section_menu_gen.inc.php";
	require_once __DIR__ . "/section_list_gen.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$sid = (isset($_GET["sid"]) ? intval($_GET["sid"]) : $BBS_default_sid);

	$sql = "SELECT CID FROM section_config WHERE SID = $sid AND enable";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query section error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$cid = $row["CID"];
	}
	else
	{
		$cid = $BBS_default_cid;
		$sid = $BBS_default_sid;
	}

	mysqli_free_result($rs);

	if ($_SESSION["BBS_uid"] > 0 && time() - $_SESSION["BBS_last_msg_check"] >= $BBS_check_msg_interval)
	{
		$_SESSION["BBS_new_msg"] = check_new_msg($_SESSION["BBS_uid"], $db_conn);
		$_SESSION["BBS_last_msg_check"] = time();
	}

	$section_menu = section_menu_gen($db_conn);

	$onshelf = array();
	$sql = "SELECT AID, title, sub_dt FROM bbs
			WHERE TID = 0 AND SID = 4 AND visible AND excerption
			AND (sub_dt >= SUBDATE(NOW(), INTERVAL 28 DAY))
			ORDER BY ontop DESC, sub_dt DESC";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query data error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	while ($row = mysqli_fetch_array($rs))
	{
		$onshelf[] = array(
			"dt" => (new DateTime($row["sub_dt"]))->format("Y-m-d"),
			"aid" => $row["AID"],
			"title" => htmlspecialchars($row["title"], ENT_HTML401, 'UTF-8'),
		);
	}
	mysqli_free_result($rs);

	$hotspots = array();
	$sql = "SELECT AID, bbs.title AS title, section_config.title as s_title
			FROM bbs INNER JOIN section_config ON bbs.SID = section_config.SID
			WHERE section_config.recommend AND TID = 0 AND visible AND view_count >= 10
			AND (sub_dt >= SUBDATE(NOW(), INTERVAL 7 DAY))
			ORDER BY excerption DESC, (view_count + reply_count) DESC, transship
			LIMIT 10";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query data error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	while ($row = mysqli_fetch_array($rs))
	{
		$hotspots[] = array(
			"aid" => $row["AID"],
			"s_title" => $row["s_title"],
			"title" => split_line(htmlspecialchars($row["title"], ENT_HTML401, 'UTF-8'), "", 70, 2),
		);
	}
	mysqli_free_result($rs);

	$latest = array();
	$sql = "SELECT AID, bbs.title AS title, section_config.title AS s_title
			FROM bbs INNER JOIN section_config ON bbs.SID = section_config.SID
			WHERE (section_config.recommend OR excerption) AND read_user_level <= " .
			$_SESSION["BBS_priv"]->level .
			" AND TID = 0 AND visible ORDER BY sub_dt DESC
			LIMIT 10";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query data error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	while ($row = mysqli_fetch_array($rs))
	{
		$latest[] = array(
			"aid" => $row["AID"],
			"s_title" => $row["s_title"],
			"title" => split_line(htmlspecialchars($row["title"], ENT_HTML401, 'UTF-8'), "", 70, 2),
		);
	}
	mysqli_free_result($rs);

	$section_select_options = section_list_gen($db_conn);

	mysqli_close($db_conn);

	$result_set["data"] = array(
		"sid" => $sid,
		"cid" => $cid,
		"logged_in" => ($_SESSION["BBS_uid"] > 0),
		"username" => $_SESSION["BBS_username"],
		"new_msg" => $_SESSION["BBS_new_msg"],
		"levelname" => $_SESSION["BBS_priv"]->levelname(),
		"can_post" => $_SESSION["BBS_priv"]->checkpriv(0, S_POST),
		"section_menu" => $section_menu,
		"section_select_options" => $section_select_options,
		"onshelf" => $onshelf,
		"hotspots" => $hotspots,
		"latest" => $latest,
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/main", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
