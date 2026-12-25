<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/score_change.inc.php";
	require_once __DIR__ . "/../lib/send_mail.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/../lib/passwd.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/user_reg_check.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	force_login();

	$data = json_decode(file_get_contents("php://input"), true);

	$nickname = (isset($data["nickname"]) ? trim($data["nickname"]) : "");
	$realname = (isset($data["realname"]) ? trim($data["realname"]) : "");
	$gender = (isset($data["gender"]) ? $data["gender"] : "");
	$gender_public = (isset($data["gender_public"]) && $data["gender_public"] == "1" ? 1 : 0);
	$email = (isset($data["email"]) ? trim($data["email"]) : "");
	$year = (isset($data["year"]) ? intval($data["year"]) : 0);
	$month = (isset($data["month"]) ? intval($data["month"]) : 0);
	$day = (isset($data["day"]) ? intval($data["day"]) : 0);
	$qq = (isset($data["qq"]) ? trim($data["qq"]) : "");

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	// Validate input data
	if ($nickname == "" || preg_match("/[[:space:]]/", $nickname) || str_length($nickname) > 20)
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "nickname",
			"errMsg" => "不符合格式要求",
		));
	}
	else if (!check_str($nickname) && !$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "nickname",
			"errMsg" => "昵称不可用",
		));
	}

	if ($realname == "" || preg_match("/[\t\r\n]/", $realname) || str_length($realname) > 10)
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "realname",
			"errMsg" => "不符合格式要求",
		));
	}

	if ($gender != "M" && $gender != "F")
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "gender",
			"errMsg" => "未指定性别",
		));
	}

	if (!preg_match("/^[A-Za-z0-9_.-]+@([A-Za-z0-9-]+[.])+[A-Za-z0-9-]+$/", $email))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "email",
			"errMsg" => "不符合格式要求",
		));
	}

	if (!checkdate($month, $day, $year))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "birthday",
			"errMsg" => "非法日期",
		));
	}
	else if ((new DateTimeImmutable("$year-$month-$day")) > (new DateTimeImmutable("-16 year")))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "birthday",
			"errMsg" => "需年满16周岁才能使用本站服务",
		));
	}

	if ($qq != "" && !preg_match("/^[0-9]{5,11}$/", $qq))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "qq",
			"errMsg" => "不符合格式要求",
		));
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

	try
	{
		$row = bbs_q_one($db_conn, "SELECT nickname, email FROM user_pubinfo WHERE UID = ?
				FOR UPDATE", array($_SESSION["BBS_uid"]));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query user info error: ",
			$e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row != null)
	{
		$old_nickname = $row["nickname"];
		$old_email = $row["email"];
	}
	else
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = "个人资料不存在";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Update nickname
	if ($old_nickname != $nickname)
	{
		try
		{
			// The first row decides, as before: the history table can name the
			// nickname twice when the visitor held it earlier
			$holder = bbs_q_one($db_conn,
				"SELECT DISTINCT UID FROM user_nickname WHERE nickname = ?", array($nickname));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query nickname error: ",
				$e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$free_change = false;
		if ($holder != null)
		{
			if ($holder["UID"] == $_SESSION["BBS_uid"]) // Re-use old nickname
			{
				$free_change = true;
			}
			else // Unavailable nickname
			{
				$result_set["return"]["code"] = -1;
				array_push($result_set["return"]["errorFields"], array(
					"id" => "nickname",
					"errMsg" => "昵称已存在",
				));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
		}

		if (!$free_change)
		{
			$ret = score_change($_SESSION["BBS_uid"], -abs($BBS_nickname_change_fee), "更改昵称", $db_conn);
			if ($ret < 0)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Query score error: ", mysqli_error($db_conn));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
			else if ($ret > 0)
			{
				$result_set["return"]["code"] = -1;
				array_push($result_set["return"]["errorFields"], array(
					"id" => "nickname",
					"errMsg" => "积分不足",
				));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
		}

		try
		{
			bbs_q_exec($db_conn, "UPDATE user_nickname SET end_dt = NOW(), end_reason = 'C'
					WHERE UID = ? AND end_dt IS NULL", array($_SESSION["BBS_uid"]));

			bbs_q_exec($db_conn, "INSERT INTO user_nickname(UID, nickname, begin_dt, begin_reason)
					VALUES(?, ?, NOW(), 'C')", array($_SESSION["BBS_uid"], $nickname));

			bbs_q_exec($db_conn, "UPDATE user_pubinfo SET nickname = ? WHERE UID = ?",
				array($nickname, $_SESSION["BBS_uid"]));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Update nickname error: ",
				$e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}

	// Update email
	if ($old_email != $email)
	{
		try
		{
			$same_email = count(bbs_q($db_conn,
				"SELECT UID FROM user_pubinfo WHERE email = ? FOR SHARE", array($email)));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query user email error: ",
				$e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($same_email >= $BBS_max_user_per_email)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "email",
				"errMsg" => "该邮箱的使用次数已超过限制",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		// Generate verify code
		$verify_code = gen_passwd(10);

		try
		{
			bbs_q_exec($db_conn, "INSERT INTO user_modify_email_verify (UID, email, verify_code, dt, ip)
					VALUES(?, ?, ?, NOW(), ?)",
				array($_SESSION["BBS_uid"], $email, $verify_code, client_addr()));
		}
		catch (BbsDbError $e)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Update email error: ",
				$e->getMessage(), $e->sql);

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		//Send mail
		$from = "";
		$fromname = $BBS_name;
		$to = $email;
		$toname = $_SESSION["BBS_username"];
		$subject = $BBS_name . "修改邮件地址确认";
		$body = $_SESSION["BBS_username"] . ":\n    您好！\n" .
				"    请访问以下链接确认更改注册邮件地址：\n" .
				"https://$BBS_host_name/bbs/user_email_verify.php?code=$verify_code\n\n" .
				"    感谢您的大力支持！\n\n" .
				$BBS_name . "\n" . date("Y年m月d日") . "\n";

		$ret = send_mail($from, $fromname, $to, $toname, $subject, $body, $db_conn);
		if ($ret == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Add email error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}

	try
	{
		bbs_q_exec($db_conn, "UPDATE user_reginfo SET name = ?,
				birthday = ?, signup_ip = ? WHERE UID = ?",
			array($realname, "$year-$month-$day", client_addr(), $_SESSION["BBS_uid"]));

		bbs_q_exec($db_conn, "UPDATE user_pubinfo SET gender = ?, gender_pub = ?,
				qq = ? WHERE UID = ?",
			array($gender, $gender_public, $qq, $_SESSION["BBS_uid"]));

		bbs_q_exec($db_conn, "INSERT INTO user_modify_log(UID, modify_dt, modify_ip, complete)
				VALUES(?, NOW(), ?, 1)", array($_SESSION["BBS_uid"], client_addr()));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update user profile error: ",
			$e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Send mail
	$from = "";
	$fromname = $BBS_name;
	$to = $old_email;
	$toname = $_SESSION["BBS_username"];
	$subject = $BBS_name . "用户资料更改通知";
	$body = $_SESSION["BBS_username"] . ":\n    您好！\n" .
			"    您在本站的注册资料已经于" . date("Y年m月d日 H:i:s") . "更改。\n" .
			"    为了您的个人资料的安全，如果此情况与事实不符，请立即与我们联系。\n\n" .
			$BBS_name . "\n" . date("Y年m月d日") . "\n";

	$ret = send_mail($from, $fromname, $to, $toname, $subject, $body, $db_conn);
	if ($ret == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Add email error: ", mysqli_error($db_conn));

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

	$rs = mysqli_query($db_conn, "SET autocommit=1");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if (send_mail_do($db_conn) < 0)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = "User updated, but send mail error";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);
	exit(json_encode($result_set));
