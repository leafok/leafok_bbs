<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/user_section_favor.inc.php";

	$result_set = bbs_result_set();

	force_login();
	bbs_check_write_origin($result_set);

	$data = json_decode(file_get_contents("php://input"), true);

	// An absent or malformed list must not be mistaken for "remove all favorites"
	$sid_list_given = isset($data["sid_list"]) && is_array($data["sid_list"]);
	$sid_list = ($sid_list_given ? array_map("intval", $data["sid_list"]) : array());

	if (!$sid_list_given)
	{
		bbs_fail($result_set, -1, "没有选中版块");
	}

	foreach ($sid_list as $index => $sid)
	{
		if (!$_SESSION["BBS_priv"]->checkpriv($sid, S_LIST))
		{
			unset($sid_list[$index]);
		}
	}

	try
	{
		bbs_tx_begin();

		$s_favor = new section_favorite();
		$s_favor->s_list = $sid_list;

		if ($s_favor->save_s_favor($_SESSION["BBS_uid"], $db_conn) != 0)
		{
			bbs_fail($result_set, -2, bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		}

		bbs_tx_commit();
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, "Mysqli error: ", $e);
	}

	// The favourites feed the section list, the section menu and the portal page,
	// all cached under this user
	bbs_cache_bump($_SESSION["BBS_uid"]);

	bbs_json($result_set);
