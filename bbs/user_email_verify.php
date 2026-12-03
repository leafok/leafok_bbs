<?php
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

	$sql = "SELECT email FROM user_modify_email_verify WHERE UID = " .
			$_SESSION["BBS_uid"] . " AND complete = 0 AND verify_code = '$verify_code'";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query data error: ", mysqli_error($db_conn)));
		mysqli_close($db_conn);
		exit();
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$email = $row["email"];
	}
	else
	{
		echo ("确认码和当前用户不匹配\n");
		mysqli_close($db_conn);
		exit();
	}
	mysqli_free_result($rs);

	$sql = "UPDATE user_pubinfo SET email = '" . mysqli_real_escape_string($db_conn, $email) . "' WHERE UID = " . $_SESSION["BBS_uid"];

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update email error: ", mysqli_error($db_conn)));
		mysqli_close($db_conn);
		exit();
	}

	$sql = "UPDATE user_modify_email_verify set complete = 1
			WHERE verify_code = '$verify_code' AND UID = " . intval($_SESSION["BBS_uid"]);

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update verify code error: ", mysqli_error($db_conn)));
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
