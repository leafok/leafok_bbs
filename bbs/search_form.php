<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/section_list_gen.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	force_login();

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$sid = (isset($_GET["sid"]) ? intval($_GET["sid"]) : 0);

	$section_select_options = section_list_gen($db_conn);

	mysqli_close($db_conn);

	$result_set["data"] = array(
		"sid" => $sid,
		"section_select_options" => $section_select_options,
		"begin_dt" => (new DateTimeImmutable("-1 month", $_SESSION["BBS_user_tz"]))->format("Y-m-d"),
		"end_dt" => (new DateTimeImmutable("1 day", $_SESSION["BBS_user_tz"]))->format("Y-m-d"),
		"manager" => $_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S | P_MAN_M | P_MAN_S),
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/search_form", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
