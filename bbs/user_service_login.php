<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/lml.inc.php";
	require_once __DIR__ . "/../lib/passwd.inc.php";
	require_once __DIR__ . "/../lib/vn_gif.inc.php";
	require_once __DIR__ . "/../lib/client_addr.inc.php";
	require_once __DIR__ . "/../lib/ip_mask.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/user_login.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	$data = json_decode(file_get_contents("php://input"), true);

	$username = (isset($data["username"]) ? trim($data["username"]) : "");
	$password = (isset($data["password"]) ? trim($data["password"]) : "");
	$ch_passwd = (isset($data["ch_passwd"]) && $data["ch_passwd"] == "1" ? 1 : 0);
	$password_new = (isset($data["password_new"]) ? trim($data["password_new"]) : "");
	$agreement = (isset($data["agreement"]) && $data["agreement"] == "1");
	$mfa = (isset($data["mfa"]) && $data["mfa"] == "1" ? 1 : 0);
	$vn_str = (isset($data["vn_str"]) ? trim($data["vn_str"]) : "");

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	// Validate input data
	if (!preg_match("/^[A-Za-z][A-Za-z0-9_]{2,11}$/", $username))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "username",
			"errMsg" => "不符合格式要求",
		));
	}

	if (!preg_match("/^[A-Za-z0-9]{5,12}$/", $password))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "password",
			"errMsg" => "不符合格式要求",
		));
	}

	if ($ch_passwd)
	{
		if (!preg_match("/^[A-Za-z0-9]{6,12}$/", $password_new))
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "password_new",
				"errMsg" => "不符合格式要求",
			));
		}

		if (!verify_pass_complexity($password_new, $username, 6))
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "password_new",
				"errMsg" => "不符合复杂性要求",
			));
		}
	}

	if ($mfa)
	{
		if ((!isset($_SESSION["BBS_vn_str"])) || $_SESSION["BBS_vn_str"] == "" || strcasecmp($_SESSION["BBS_vn_str"], $vn_str) != 0)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "vn_str",
				"errMsg" => "验证码错误",
			));
		}
	}

	if ($result_set["return"]["code"] != 0)
	{
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Begin transaction
	$rs = mysqli_query($db_conn, "SET autocommit=0");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$rs = mysqli_query($db_conn, "BEGIN");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if (!$mfa)
	{
		// Failed login attempts from the same source (subnet /24) during certain time period
		$sql = "SELECT COUNT(*) AS err_count FROM user_err_login_log
				WHERE login_dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)
				AND login_ip LIKE ?";

		try
		{
			$err_count = bbs_q_value($db_conn, $sql, array(client_addr(1)));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query login log error: ", $e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($err_count >= 10)
		{
			$result_set["return"]["code"] = 1;
			$result_set["return"]["message"] = "来源存在多次失败登陆尝试，请输入验证码";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Failed login attempts against the current username since last successful login
		$sql = "SELECT COUNT(*) AS err_count FROM user_err_login_log
				LEFT JOIN user_list ON user_err_login_log.username = user_list.username
				LEFT JOIN user_pubinfo ON user_list.UID = user_pubinfo.UID
				WHERE user_err_login_log.username = ?
				AND (user_err_login_log.login_dt >= user_pubinfo.last_login_dt
				OR user_pubinfo.last_login_dt IS NULL)";

		try
		{
			$err_count = bbs_q_value($db_conn, $sql, array($username));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query login log error: ", $e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($err_count >= 3)
		{
			$result_set["return"]["code"] = 1;
			$result_set["return"]["message"] = "账户存在多次失败登陆尝试，请输入验证码";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}

	// Every path that stores a temp password stores it hashed (user_service_reset_pass.php:165,
	// user_service_reg.php:230) and a used one is cleared to '' again, so the column never holds
	// the submitted text. Comparing against the clear value was a second, weaker way in.
	$sql = "SELECT UID, username, p_login, verified, temp_password,
			password = MD5(?) AS old_pass,
			temp_password = SHA2(?, 256) AS temp_pass
			FROM user_list WHERE username = ? AND
			(password = MD5(?) OR password = SHA2(?, 256) OR temp_password = SHA2(?, 256))
			AND enable FOR UPDATE";

	// The five credential placeholders repeat the submitted password in the old-hash, new-hash
	// and temp-hash tests, with the name in between
	try
	{
		$login_rows = bbs_q($db_conn, $sql, array($password, $password, $username,
			$password, $password, $password));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query user list error: ", $e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$uid = 0;

	if (count($login_rows) > 0)
	{
		$row = $login_rows[0];
		$uid = intval($row["UID"]);
		$username = $row["username"];

		if ($row["temp_pass"] && !$ch_passwd)
		{
			$result_set["return"]["code"] = 2;
			$result_set["return"]["message"] = "使用临时密码登录需设置新密码";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($ch_passwd)
		{
			if ($row["temp_pass"]) // Login with temp password
			{
				$verified = 1;

				// Set life = 150 for verified user without special life value
				$sql = "UPDATE user_pubinfo SET life = GREATEST(150, life) WHERE UID = $uid";
				$rs_life = mysqli_query($db_conn, $sql);
				if ($rs_life == false)
				{
					$result_set["return"]["code"] = -2;
					$result_set["return"]["message"] = bbs_db_error_logged("Update user life error: ", mysqli_error($db_conn));

					mysqli_close($db_conn);
					exit(json_encode($result_set));
				}
			}
			else
			{
				$verified = $row["verified"];
			}

			$sql = "UPDATE user_list SET password = SHA2(?, 256),
					temp_password = '', verified = ? WHERE UID = ?";
			try
			{
				bbs_q_exec($db_conn, $sql, array($password_new, intval($verified), $uid));
			}
			catch (BbsDbError $e)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Update password error: ", $e->getMessage(), $e->sql);

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
		}
		else if ($row["old_pass"])
		{
			$sql = "UPDATE user_list SET password = SHA2(?, 256) WHERE UID = ?";
			try
			{
				bbs_q_exec($db_conn, $sql, array($password, $uid));
			}
			catch (BbsDbError $e)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Upgrade password error: ", $e->getMessage(), $e->sql);

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
		}

		// Add user login log
		$sql = "INSERT INTO user_login_log(uid, login_dt, login_ip) VALUES(?, NOW(), ?)";
		try
		{
			bbs_q_exec($db_conn, $sql, array($uid, client_addr()));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Write log error: ", $e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Commit transaction
		$rs = mysqli_query($db_conn, "COMMIT");
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Change password, need to re-login
		if ($ch_passwd)
		{
			$result_set["return"]["code"] = 5;
			$result_set["return"]["message"] = "密码已修改，请重新登陆";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Forbidden user
		if (!$row["p_login"])
		{
			$result_set["return"]["code"] = 3;
			$result_set["return"]["message"] = "您已被封禁全站登陆权限！";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}
	else
	{
		// Log login failure
		$sql = "INSERT INTO user_err_login_log(username, password, login_dt, login_ip)
				VALUES(?, ?, NOW(), ?)";

		try
		{
			bbs_q_exec($db_conn, $sql, array($username, $password, client_addr()));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Write log error: ", $e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Commit transaction
		$rs = mysqli_query($db_conn, "COMMIT");
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$_SESSION["BBS_vn_str"] = ""; // Force change vn_str

		$result_set["return"]["code"] = 3;
		$result_set["return"]["message"] = "用户名或密码不正确";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// SET AUTOCOMMIT = 1
	$rs = mysqli_query($db_conn, "SET autocommit=1");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Load User Information
	$ret = load_user_info($uid, $db_conn);
	switch($ret)
	{
		case -1:
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("User data not found: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		case -2:
			if (!$agreement)
			{
				$buffer = file_get_contents(__DIR__ . "/doc/eula.txt");

				$result_set["return"]["code"] = 4;
				$result_set["return"]["message"] = LML($buffer, 1024, false);

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
			break;
		case -3:
			$result_set["return"]["code"] = 3;
			$result_set["return"]["message"] = "很遗憾，您已经永远离开了我们的世界……";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
	}

	$sql = "UPDATE user_pubinfo SET visit_count = visit_count + 1,
			last_login_dt = NOW() WHERE UID = $uid";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update login info error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$_SESSION["BBS_uid"] = $uid;
	$_SESSION["BBS_username"] = $username;
	$_SESSION["BBS_login_tm"] = time();
	$_SESSION["BBS_vn_str"] = "";

	// The id is only replaced once the login has nothing left to ask for: every step
	// that makes the client submit again - the temp password prompt, the new password
	// round, the EULA - exits above, so those rounds keep the id they arrived with.
	$sid_last = session_sid();

	if (session_regenerate_id(true) == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = "刷新会话标识失败";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// keep_alive() ends any session whose online row is missing, so the row has to
	// carry the new id before it runs. SID is the primary key, so both ids are
	// cleared first: that way the row left by a previous session under the new id
	// cannot collide with the insert.
	$sql = "DELETE FROM user_online WHERE SID IN (?, ?)";
	try
	{
		bbs_q_exec($db_conn, $sql, array($sid_last, session_sid()));

		$sql = "INSERT INTO user_online(SID, UID, ip, login_tm, last_tm) VALUES(?, ?, ?, NOW(), NOW())";
		bbs_q_exec($db_conn, $sql, array(session_sid(), $uid, client_addr()));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Move online user error: ", $e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if (!keep_alive($db_conn))
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Keep alive error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);
	exit(json_encode($result_set));
