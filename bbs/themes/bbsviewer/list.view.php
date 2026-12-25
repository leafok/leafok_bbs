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

	require_once __DIR__ . "/../../../lib/lml.inc.php";
	require_once __DIR__ . "/../../../lib/str_process.inc.php";

	$data = $result_set["data"];

	$articles = array();
	foreach ($data["articles"] as $article)
	{
		array_push($articles, array(
			"aid" => intval($article["aid"]),
			"tid" => intval($article["tid"]),
			"title" => $article["title"],
			"sub_dt" => $article["sub_dt"]->format("Y-m-d H:i:s"),
			"length" => intval($article["length"]),
			"icon" => $article["icon"],
			"uid" => intval($article["uid"]),
			"username" => $article["username"],
			"nickname" => $article["nickname"],
			"reply_count" => intval($article["reply_count"]),
			"view_count" => intval($article["view_count"]),
			"transship" => intval($article["transship"]),
			"lock" => intval($article["lock"]),
			"ontop" => intval($article["ontop"]),
			"excerption" => intval($article["excerption"]),
			"gen_ex" => intval($article["gen_ex"]),
			"last_reply_dt" => $article["last_reply_dt"]->format("Y-m-d H:i:s"),
			"last_reply_uid" => intval($article["last_reply_uid"]),
			"last_reply_username" => $article["last_reply_username"],
			"last_reply_nickname" => $article["last_reply_nickname"],
			"visited" => intval($article["visited"]),
			"author_visible" => isset($data["author_list"][$article["uid"]]),
			"last_reply_author_visible" => isset($data["author_list"][$article["last_reply_uid"]]),
		));
	}

	$masters = array();
	foreach ($data["section_masters"] as $master)
	{
		array_push($masters, array(
			"uid" => intval($master["uid"]),
			"username" => $master["username"],
			"major" => intval($master["major"]),
		));
	}

	$out = array(
		"return" => $result_set["return"],
		"data" => array(
			"site_name" => isset($BBS_name) ? $BBS_name : "",
			"sid" => intval($data["sid"]),
			"ex" => intval($data["ex"]),
			"reply" => intval($data["reply"]),
			"use_nick" => intval($data["use_nick"]),
			"sort" => $data["sort"],
			"search_text" => $data["search_text"],
			"page" => intval($data["page"]),
			"rpp" => intval($data["rpp"]),
			"page_total" => intval($data["page_total"]),
			"class_title" => $data["class_title"],
			"class_name" => $data["class_name"],
			"section_name" => $data["section_name"],
			"section_title" => $data["section_title"],
			"announcement_html" => LML((string) $data["announcement"], 100),
			"section_masters" => $masters,
			"articles" => $articles,
		),
	);

	header("Content-Type: application/json; charset=utf-8");
	echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
