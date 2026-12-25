<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/article_op.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	$data = json_decode(file_get_contents("php://input"), true);

	$aid = (isset($data["aid"]) ? intval($data["aid"]) : 0);

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	if (!isset($_SESSION["BBS_uid"]) || $_SESSION["BBS_uid"] == 0)
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有登录";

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

	// Check privilege
	$sql = "SELECT upload_file.UID, upload_file.ref_AID, upload_file.`check` AS checked, upload_file.deny,
			bbs.AID AS article_aid, bbs.SID, bbs.excerption FROM upload_file
			LEFT JOIN bbs ON upload_file.ref_AID = bbs.AID
			WHERE upload_file.AID = $aid AND upload_file.deleted = 0
			FOR UPDATE";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query upload_file error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$uid = $row["UID"];
		$checked = intval($row["checked"]);
		$denied = intval($row["deny"]);
		$article_aid = ($row["article_aid"] != null ? intval($row["article_aid"]) : 0);
		$sid = ($row["SID"] != null ? $row["SID"] : 0);
		$excerption = ($row["excerption"] != null ? $row["excerption"] : 0);
	}
	else
	{
		$result_set["return"]["code"] = 1;
		$result_set["return"]["message"] = "附件不存在";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}
	mysqli_free_result($rs);

	if (!($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) &&
		($_SESSION["BBS_priv"]->checkpriv($sid, S_MAN_S) || $_SESSION["BBS_uid"] == $uid)
		&& (!$excerption)))
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有权限";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$sql = "UPDATE upload_file SET deleted = 1 WHERE AID = $aid AND deleted = 0";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update data error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if (mysqli_affected_rows($db_conn) > 0 && $checked == 1 && $denied == 0 && $article_aid > 0)
	{
		$sql = "UPDATE bbs SET attachment_count = attachment_count - 1
				WHERE AID = $article_aid AND attachment_count > 0";

		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Update attachment count error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if (mysqli_affected_rows($db_conn) == 1)
		{
			$rs = article_op_log($article_aid, $_SESSION["BBS_uid"], "C", client_addr(), $db_conn);
			if ($rs == false)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Add log error: ", mysqli_error($db_conn));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}
		}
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

	mysqli_close($db_conn);
	exit(json_encode($result_set));
?>
