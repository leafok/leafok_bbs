<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/passwd.inc.php";
	require_once __DIR__ . "/../lib/client_addr.inc.php";
	require_once __DIR__ . "/../lib/send_mail.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	$data = json_decode(file_get_contents("php://input"), true);

	$username = (isset($data["username"]) ? trim($data["username"]) : "");
	$email = (isset($data["email"]) ? trim($data["email"]) : "");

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

	if (!preg_match("/^[A-Za-z0-9_.-]+@([A-Za-z0-9-]+[.])+[A-Za-z0-9-]+$/", $email))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "email",
			"errMsg" => "不符合格式要求",
		));
	}

	if ($result_set["return"]["code"] != 0)
	{
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// A reset mails a password, so one submission is worth a request to a stranger's
	// inbox. The login page escalates repeated failures to a captcha; this form has no
	// captcha field and adding one would change the page, so a burst is refused instead.
	// send_pass_log is written by every reset that reaches the mail, so the counters need
	// nothing new.
	$sql = "SELECT COUNT(*) AS sent_count FROM send_pass_log
			WHERE dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE) AND ip LIKE ?";

	try
	{
		$sent_count = bbs_q_value($db_conn, $sql, array(client_addr(1)));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query reset log error: ", $e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Five resets from one /24 in ten minutes is a script, not a user who forgot a password
	if ($sent_count >= 5)
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "username",
			"errMsg" => "操作过于频繁，请稍后再试",
		));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Begin transaction
	$rs = mysqli_query($db_conn, "SET autocommit=0") && mysqli_query($db_conn, "BEGIN");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	try
	{
		$row = bbs_q_one($db_conn, "SELECT user_list.UID, username, email FROM user_list
				INNER JOIN user_pubinfo ON user_list.UID = user_pubinfo.UID
				WHERE user_list.enable AND username = ? and email = ?",
			array($username, $email));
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
		$uid = $row["UID"];
		$username = $row["username"];
		$email = $row["email"];
	}
	else
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "username",
			"errMsg" => "用户名和邮件地址不匹配",
		));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Two resets to one account in ten minutes also stops the account owner from using
	// their own mail, so the account gets a tighter limit than the source
	$sql = "SELECT COUNT(*) AS sent_count FROM send_pass_log
			WHERE UID = ? AND dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)";

	try
	{
		$sent_count = bbs_q_value($db_conn, $sql, array($uid));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query reset log error: ", $e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($sent_count >= 2)
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "username",
			"errMsg" => "操作过于频繁，请稍后再试",
		));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$temp_password = gen_passwd(10);

	try
	{
		bbs_q_exec($db_conn, "UPDATE user_list SET temp_password = SHA2(?, 256)
				WHERE UID = ?", array($temp_password, $uid));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update password error: ",
			$e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Add Log
	try
	{
		bbs_q_exec($db_conn, "INSERT INTO send_pass_log(UID, dt, ip) VALUES(?, NOW(), ?)",
			array($uid, client_addr()));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Add log error: ",
			$e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Send mail
	$from = "";
	$fromname = $BBS_name;
	$to = $email;
	$toname = $username;
	$subject = $BBS_name . "重置密码";
	$body = $username.":\n    您好！\n".
			"    您的临时密码是：  $temp_password  （区分大小写）\n".
			"    请访问以下链接并在登录时修改密码：\n".
			"https://$BBS_host_name/bbs/\n\n".
			$BBS_name . "\n" . date("Y年m月d日") . "\n";

	$ret = send_mail($from, $fromname, $to, $toname, $subject, $body, $db_conn);
	if ($ret == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Add email error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Commit transaction and restore autocommit
	$rs = mysqli_query($db_conn, "COMMIT") && mysqli_query($db_conn, "SET autocommit=1");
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
		$result_set["return"]["message"] = "Send mail error";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);
	exit(json_encode($result_set));
