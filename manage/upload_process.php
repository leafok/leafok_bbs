<?php
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// Approving or denying a file is a write, so it arrives from the list page as
	// a form rather than as a link any other site can point at
	bbs_guard_write();

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		),
	);

	$aid = (isset($_POST["aid"]) ? intval($_POST["aid"]) : 0);
	$enable = (isset($_POST["enable"]) && $_POST["enable"] == "1");

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有权限";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($enable)
	{
		$sql = "UPDATE upload_file SET `check` = 1 WHERE AID = $aid AND `check` = 0";
	}
	else
	{
		$sql = "UPDATE upload_file SET `check` = 1, deny = 1 WHERE AID = $aid AND `check` = 0";
	}

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update file status error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);

	header("Location: upload_list.php");
