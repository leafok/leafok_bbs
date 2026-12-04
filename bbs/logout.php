<?php
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";

	// A guest has to be sent to the login page, not to a 405 it can do nothing about, so the
	// login check comes first and the request shape check second: this page writes, and a link
	// to it is what every theme renders, so the clients post it through post_as_link()
	force_login();
	bbs_guard_write();

	// +1 exp for every 5 minutes online since last logout
	// but at most 1 hour worth of exp can be gained in Web session
	$sql = "UPDATE user_pubinfo SET exp = exp + FLOOR(LEAST(TIMESTAMPDIFF(
			SECOND, GREATEST(last_login_dt, IF(last_logout_dt IS NULL, last_login_dt, last_logout_dt)), NOW()
			) / 60 / 5, 12)), last_logout_dt = NOW()
			WHERE UID = ?";
	try
	{
		bbs_q_exec($db_conn, $sql, array(intval($_SESSION["BBS_uid"])));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Update user_pubinfo error: ", $e->getMessage(), $e->sql));
		exit();
	}

	$sql = "DELETE FROM user_online WHERE SID = ?";
	try
	{
		bbs_q_exec($db_conn, $sql, array(session_sid()));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Delete online user error: ", $e->getMessage(), $e->sql));
		exit();
	}

	mysqli_close($db_conn);

	session_unset();
	session_destroy();

	header("Location: index.php");
