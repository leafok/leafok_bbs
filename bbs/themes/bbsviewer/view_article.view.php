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
	require_once __DIR__ . "/../../user_level.inc.php";

	$data = $result_set["data"];

	$articles = array();
	foreach ($data["articles"] as $article)
	{
		$attachments = array();
		foreach ($article["attachments"] as $attachment)
		{
			array_push($attachments, array(
				"aid" => intval($attachment["aid"]),
				"filename" => $attachment["filename"],
				"size" => intval($attachment["size"]),
				"check" => intval($attachment["check"]),
				"url" => "dl_file.php?aid=" . intval($attachment["aid"]),
			));
		}

		array_push($articles, array(
			"tid" => intval($article["tid"]),
			"aid" => intval($article["aid"]),
			"uid" => intval($article["uid"]),
			"icon" => $article["icon"],
			"visible" => intval($article["visible"]),
			"exp" => intval($article["exp"]),
			"rank" => user_level($article["exp"]),
			"m_del" => intval($article["m_del"]),
			"excerption" => intval($article["excerption"]),
			"transship" => intval($article["transship"]),
			"title" => $article["title"],
			"content_html" => LML($article["content"], 130),
			"length" => intval($article["length"]),
			"username" => $article["username"],
			"nickname" => $article["nickname"],
			"photo_path" => $article["photo_path"],
			"sub_dt" => $article["sub_dt"]->format("Y-m-d H:i:s"),
			"sub_ip" => $article["sub_ip"],
			"attachments" => $attachments,
		));
	}

	$out = array(
		"return" => $result_set["return"],
		"data" => array(
			"site_name" => isset($BBS_name) ? $BBS_name : "",
			"id" => intval($data["id"]),
			"ex" => intval($data["ex"]),
			"trash" => intval($data["trash"]),
			"tid" => intval($data["tid"]),
			"uid" => intval($data["uid"]),
			"sid" => intval($data["sid"]),
			"title" => $data["title"],
			"section_title" => $data["section_title"],
			"excerption" => intval($data["excerption"]),
			"ontop" => intval($data["ontop"]),
			"lock" => intval($data["lock"]),
			"gen_ex" => intval($data["gen_ex"]),
			"visible" => intval($data["visible"]),
			"view_count" => intval($data["view_count"]),
			"reply_count" => intval($data["reply_count"]),
			"page" => intval($data["page"]),
			"rpp" => intval($data["rpp"]),
			"page_total" => intval($data["page_total"]),
			"fid" => intval($data["fid"]),
			"ex_dir" => $data["ex_dir"],
			"ex_name" => $data["ex_name"],
			"topic_favorite" => (bool) $data["topic_favorite"],
			"previous_id" => (isset($previous_id) ? intval($previous_id) : 0),
			"next_id" => (isset($next_id) ? intval($next_id) : 0),
			"articles" => $articles,
		),
	);

	header("Content-Type: application/json; charset=utf-8");
	echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
