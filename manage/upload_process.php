<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/article_op.inc.php";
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

	if ($enable)
	{
		$sql = "UPDATE upload_file SET `check` = 1 WHERE AID = $aid AND `check` = 0 AND deleted = 0";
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

	$updated = mysqli_affected_rows($db_conn);

	if ($enable && $updated > 0)
	{
		$sql = "SELECT ref_AID FROM upload_file WHERE AID = $aid";
		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query upload_file error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$ref_aid = 0;
		if ($row = mysqli_fetch_array($rs))
		{
			$ref_aid = intval($row["ref_AID"]);
		}
		mysqli_free_result($rs);

		if ($ref_aid > 0)
		{
			$sql = "UPDATE bbs SET attachment_count = attachment_count + 1 WHERE AID = $ref_aid";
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
				$rs = article_op_log($ref_aid, $_SESSION["BBS_uid"], "C", client_addr(), $db_conn);
				if ($rs == false)
				{
					$result_set["return"]["code"] = -2;
					$result_set["return"]["message"] = bbs_db_error_logged("Add log error: ", mysqli_error($db_conn));

					mysqli_close($db_conn);
					exit(json_encode($result_set));
				}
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

	header("Location: upload_list.php");
	exit();
