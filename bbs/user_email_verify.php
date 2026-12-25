<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/send_mail.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	force_login();

	$verify_code = (isset($_GET["code"]) ? trim($_GET["code"]) : "");

	if (!preg_match("/^[A-Za-z0-9]{10}$/", $verify_code))
	{
		echo ("确认码格式错误！\n");
		exit();
	}

	// Begin transaction
	$rs = mysqli_query($db_conn, "SET autocommit=0");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		mysqli_close($db_conn);
		exit();
	}

	$rs = mysqli_query($db_conn, "BEGIN");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		mysqli_close($db_conn);
		exit();
	}

	$sql = "SELECT email FROM user_modify_email_verify WHERE UID = ? AND complete = 0 AND verify_code = ?";

	try
	{
		$row = bbs_q_one($db_conn, $sql, array(intval($_SESSION["BBS_uid"]), $verify_code));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Query data error: ", $e->getMessage(), $e->sql));
		mysqli_close($db_conn);
		exit();
	}

	if ($row != null)
	{
		$email = $row["email"];
	}
	else
	{
		echo ("确认码和当前用户不匹配\n");
		mysqli_close($db_conn);
		exit();
	}

	try
	{
		bbs_q_exec($db_conn, "UPDATE user_pubinfo SET email = ? WHERE UID = ?",
			array($email, intval($_SESSION["BBS_uid"])));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Update email error: ", $e->getMessage(), $e->sql));
		mysqli_close($db_conn);
		exit();
	}

	$sql = "UPDATE user_modify_email_verify set complete = 1
			WHERE verify_code = ? AND UID = ?";

	try
	{
		bbs_q_exec($db_conn, $sql, array($verify_code, intval($_SESSION["BBS_uid"])));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Update verify code error: ", $e->getMessage(), $e->sql));
		mysqli_close($db_conn);
		exit();
	}

	// Commit transaction
	$rs = mysqli_query($db_conn, "COMMIT");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		mysqli_close($db_conn);
		exit();
	}

	mysqli_close($db_conn);

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		),
		"data" => array(
			"message" => "修改邮件地址成功",
		),
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/user_email_verify", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
