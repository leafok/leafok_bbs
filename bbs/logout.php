<?php
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";

	// +1 exp for every 5 minutes online since last logout
	// but at most 1 hour worth of exp can be gained in Web session
	$sql = "UPDATE user_pubinfo SET exp = exp + FLOOR(LEAST(TIMESTAMPDIFF(
			SECOND, GREATEST(last_login_dt, IF(last_logout_dt IS NULL, last_login_dt, last_logout_dt)), NOW()
			) / 60 / 5, 12)), last_logout_dt = NOW()
			WHERE UID = " . $_SESSION["BBS_uid"];
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update user_pubinfo error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM user_online WHERE SID='" . session_sid() . "'";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete online user error: ", mysqli_error($db_conn)));
		exit();
	}

	mysqli_close($db_conn);

	session_unset();
	session_destroy();

	header("Location: index.php");
