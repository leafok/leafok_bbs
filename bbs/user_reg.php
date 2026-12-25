<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/lml.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$year_current = intval(date("Y", time()));

	$result_set["data"] = array(
		"year_min" => $year_current - 80,
		"year_max" => $year_current - 16, // Accept registrant of 16+ only
		"year_selected" => $year_current - 25,
		"month_selected" => 1,
		"day_selected" => 1,
		"eula" => LML(file_get_contents(__DIR__ . "/doc/eula.txt"), 1024, false),
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/user_reg", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
