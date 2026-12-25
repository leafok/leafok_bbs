<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/check_sub.inc.php";

	$result_set = bbs_result_set();

	$data = json_decode(file_get_contents("php://input"), true);

	$sid = (isset($data["sid"]) ? intval($data["sid"]) : 0);
	$op = (isset($data["op"]) ? intval($data["op"]) : 0);
	$username = (isset($data["username"]) ? trim($data["username"]) : "");
	$type = (isset($data["type"]) && $data["type"] == "1" ? 1 : 0);

	// Keeps the message each step used to report for a driver failure
	$err_prefix = "Query user error: ";

	bbs_check_write_origin($result_set);

	// Validate input data
	if (!preg_match("/^[A-Za-z][A-Za-z0-9_]{2,11}$/", $username))
	{
		bbs_fail_field($result_set, -1, "username", "用户名不符合格式要求");
	}

	if (!$_SESSION["BBS_priv"]->checkpriv($sid, S_MAN_M)
		|| ($type == 1 && (!$_SESSION["BBS_priv"]->checkpriv($sid, S_ADMIN))))
	{
		bbs_fail_field($result_set, -1, "master", "没有权限");
	}

	try
	{
		bbs_tx_begin();

		// Check user status
		$row = bbs_q_one($db_conn, "SELECT UID FROM user_list WHERE username = ? AND verified", array($username));
		if ($row === null)
		{
			bbs_fail_field($result_set, -1, "username", "用户不存在或尚未验证");
		}
		$uid = intval($row["UID"]);

		// Check section status
		$err_prefix = "Query section master error: ";
		$section_found = bbs_q_value($db_conn,
			"SELECT 1 FROM section_config INNER JOIN section_class
				ON section_config.CID = section_class.CID
				WHERE SID = ? AND section_config.enable AND section_class.enable",
			array($sid));
		if ($section_found === null)
		{
			bbs_fail_field($result_set, -1, "master", "版块不存在");
		}

		// Check existing section master
		$has_major = false;
		$user_found = false;
		$user_type = 0;

		$master_list = bbs_q($db_conn,
			"SELECT UID, major FROM section_master
				WHERE SID = ? AND enable AND (NOW() BETWEEN begin_dt AND end_dt)
				FOR UPDATE",
			array($sid));

		foreach ($master_list as $row)
		{
			if ($uid == intval($row["UID"]))
			{
				$user_found = true;
				$user_type = intval($row["major"]);
			}

			if (!$has_major && $row["major"])
			{
				$has_major = true;
			}
		}

		if ($user_found && $op == 1)
		{
			bbs_fail_field($result_set, -1, "master", "用户已经是版主");
		}

		if ($op == 2 || $op == 3)
		{
			if (!$user_found)
			{
				bbs_fail_field($result_set, -1, "master", "未找到记录");
			}

			if ($user_type == 1 && (!$_SESSION["BBS_priv"]->checkpriv($sid, S_ADMIN)))
			{
				bbs_fail_field($result_set, -1, "master", "没有管理员权限");
			}
		}

		switch($op)
		{
			case 1: // Appoint
				if ($type == 1 && $has_major)
				{
					bbs_fail_field($result_set, -1, "master", "只能有一位正版主");
				}

				$err_prefix = "Add section master error: ";
				bbs_q_exec($db_conn,
					"INSERT INTO section_master(UID, SID, begin_dt, end_dt, enable, major)
						VALUES(?, ?, NOW(), ADDDATE(NOW(), INTERVAL 6 MONTH), 1, ?)",
					array($uid, $sid, $type));

				break; // case 1: Appoint
			case 2: // Dismiss
				$err_prefix = "Update section master error: ";
				bbs_q_exec($db_conn,
					"UPDATE section_master SET enable = 0, end_dt = NOW()
						WHERE UID = ? AND SID = ? AND enable
						AND (NOW() BETWEEN begin_dt AND end_dt)",
					array($uid, $sid));

				break; // case 2: Dismiss
			case 3: // Renew
				$err_prefix = "Update section master error: ";
				bbs_q_exec($db_conn,
					"UPDATE section_master SET end_dt = ADDDATE(end_dt, INTERVAL 6 MONTH)
						WHERE UID = ? AND SID = ? AND enable
						AND (NOW() BETWEEN begin_dt AND end_dt)",
					array($uid, $sid));

				break; // case 3 : Renew
			default: // Invalid Op
				bbs_fail_field($result_set, -1, "master", "非法操作");

				break; // default: Invalid Op
		}

		bbs_tx_commit();
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	// Notify after the commit so a failed signal cannot roll the privilege change
	// back. begin_transaction() leaves autocommit restored on close, so unlike the
	// "SET autocommit=0" it replaced this needs no second commit.
	$err_prefix = "Update user online error: ";
	try
	{
		bbs_q_exec($db_conn, "UPDATE user_online SET current_action = 'reload' WHERE UID = ?", array($uid));
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	// The privileges reach the section list, the section menu and the portal page
	bbs_cache_bump($uid);

	bbs_json($result_set);
