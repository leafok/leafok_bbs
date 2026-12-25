<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/section_list.inc.php";
	require_once __DIR__ . "/user_section_favor.inc.php";

	$result_set = bbs_result_set();

	$s_favor = new section_favorite($_SESSION["BBS_uid"], $db_conn);

	$section_hierarchy = array();
	$ret = load_section_list($section_hierarchy,
		function (array $section, array $filter_param) : bool
		{
			return $_SESSION["BBS_priv"]->checkpriv($section["SID"], S_LIST);
		},
		function (array $section, array $filter_param) : mixed
		{
			return $filter_param["s_favor"]->is_in($section["SID"]);
		},
		$db_conn,
		array(
			"s_favor" => $s_favor,
		)
	);

	if ($ret == false)
	{
		bbs_fail($result_set, -2, "Query section list error");
	}

	$classes = array();
	foreach ($section_hierarchy as $section_class)
	{
		$sections = array();
		foreach ($section_class["sections"] as $section)
		{
			array_push($sections, array(
				"sid" => intval($section["sid"]),
				"title" => $section["title"],
				"comment" => $section["comment"],
				"favorite" => (bool) $section["udf_values"],
			));
		}

		array_push($classes, array(
			"cid" => intval($section_class["cid"]),
			"title" => $section_class["title"],
			"sections" => $sections,
		));
	}

	$result_set["data"] = array(
		"site_name" => $BBS_name,
		"logged_in" => ($_SESSION["BBS_uid"] > 0),
		"uid" => intval($_SESSION["BBS_uid"]),
		"username" => $_SESSION["BBS_username"],
		"classes" => $classes,
	);

	// Output with theme view
	include bbs_render("view/section_tree", $result_set);
