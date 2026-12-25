<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/theme.inc.php";

	$pagen = 20;
	$total_face = 318;

	$first = (isset($_GET["first"]) ? intval($_GET["first"]) : 1);

	if ($first < 1 || $first > $total_face)
	{
		$first = 1;
	}

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		),
		"data" => array(
			"first" => $first,
			"pagen" => $pagen,
			"total_face" => $total_face,
		),
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/facelist",
		(isset($_SESSION["BBS_theme_name"]) ? $_SESSION["BBS_theme_name"] : ""));
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set));
	}
	include $theme_view_file;
