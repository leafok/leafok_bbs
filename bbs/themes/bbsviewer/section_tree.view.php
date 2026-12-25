<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	$data = $result_set["data"];

	$classes = array();
	foreach ($data["classes"] as $class)
	{
		$sections = array();
		foreach ($class["sections"] as $section)
		{
			array_push($sections, array(
				"sid" => intval($section["sid"]),
				"title" => $section["title"],
				"comment" => $section["comment"],
				"favorite" => (bool) $section["favorite"],
			));
		}

		array_push($classes, array(
			"cid" => intval($class["cid"]),
			"title" => $class["title"],
			"sections" => $sections,
		));
	}

	$out = array(
		"return" => $result_set["return"],
		"data" => array(
			"site_name" => isset($BBS_name) ? $BBS_name : "",
			"logged_in" => (bool) $data["logged_in"],
			"uid" => intval($data["uid"]),
			"username" => $data["username"],
			"classes" => $classes,
		),
	);

	header("Content-Type: application/json; charset=utf-8");
	echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
