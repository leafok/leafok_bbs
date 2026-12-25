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

	$id = (isset($data["id"]) ? intval($data["id"]) : 0);
	$set = (isset($data["set"]) && $data["set"] == "1" ? 1 : 0);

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

	$sql = "SELECT SID FROM bbs WHERE AID = $id AND TID = 0 AND visible";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query article error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if($row = mysqli_fetch_array($rs))
	{
		$sid = $row["SID"];
	}
	else
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "文章不存在";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}
	mysqli_free_result($rs);

	if (!$_SESSION["BBS_priv"]->checkpriv($sid, S_LIST))
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有权限";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$sql = "";
	if ($set)
	{
		$sql = "SELECT AID FROM article_favorite WHERE UID = " . $_SESSION["BBS_uid"] .
				" AND AID = $id FOR UPDATE";

		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Query favorite error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$favorited = (mysqli_fetch_array($rs) !== null);
		mysqli_free_result($rs);

		if (!$favorited)
		{
			$sql = "SELECT COUNT(*) AS favorite_count FROM article_favorite
					WHERE UID = " . $_SESSION["BBS_uid"] . " FOR UPDATE";

			$rs = mysqli_query($db_conn, $sql);
			if ($rs == false)
			{
				$result_set["return"]["code"] = -2;
				$result_set["return"]["message"] = bbs_db_error_logged("Query favorite count error: ", mysqli_error($db_conn));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}

			$row_count = mysqli_fetch_array($rs);
			$favorite_count = ($row_count ? intval($row_count["favorite_count"]) : 0);
			mysqli_free_result($rs);

			if ($favorite_count >= $BBS_article_favorite_count_limit)
			{
				$result_set["return"]["code"] = -1;
				$result_set["return"]["message"] = "收藏数量已达上限";

				mysqli_close($db_conn);
				exit(json_encode($result_set));
			}

			$sql = "INSERT IGNORE INTO article_favorite(UID, AID) VALUES(" .
					$_SESSION["BBS_uid"] . ", $id)";
		}
	}
	else
	{
		$sql = "DELETE FROM article_favorite WHERE UID = " . $_SESSION["BBS_uid"] .
				" AND AID = $id";
	}

	if ($sql != "")
	{
		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Set favorite error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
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
