<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (isset($_SERVER["argv"]))
	{
		chdir(dirname($_SERVER["argv"][0]));
	}

	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../bbs/article_op.inc.php";

	if (PHP_SAPI != "cli")
	{
		require_once __DIR__ . "/../bbs/session_init.inc.php";

		force_login();

		if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
		{
			echo ("没有权限！");
			exit();
		}
	}
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>数据清理</title>
<link rel="stylesheet" href="css/default.css" type="text/css">
</head>
<body>
<?php
	$sql = "DELETE FROM email WHERE complete AND set_dt < SUBDATE(NOW(), INTERVAL 180 DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete mail error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "UPDATE email SET complete = 0, error = 0
			WHERE error = 1 AND set_dt > SUBDATE(NOW(), INTERVAL 7 DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update email status error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM visit_log WHERE dt < SUBDATE(NOW(), INTERVAL $BBS_normal_log_retention DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete visit_log error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM user_online WHERE last_tm < SUBDATE(NOW(), INTERVAL $BBS_session_lifetime SECOND)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete online user error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM user_login_log WHERE login_dt < SUBDATE(NOW(), INTERVAL $BBS_critical_log_retention DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete user_login_log error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM user_err_login_log WHERE login_dt < SUBDATE(NOW(), INTERVAL $BBS_normal_log_retention DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete user_err_login_log error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM bbs_article_op WHERE op_dt < SUBDATE(NOW(), INTERVAL $BBS_critical_log_retention DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete bbs_article_op error: ", mysqli_error($db_conn)));
		exit();
	}

	$sql = "DELETE FROM view_article_log WHERE dt < SUBDATE(NOW(), INTERVAL $BBS_new_article_period DAY)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete view_article_log error: ", mysqli_error($db_conn)));
		exit();
	}

	//Cleanup out-of-date non-excerptional topic
	$sql = "SELECT SID, topic_retention FROM section_config
			WHERE enable AND topic_retention > 0";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query section info error: ", mysqli_error($db_conn)));
		exit();
	}

	while ($row = mysqli_fetch_array($rs))
	{
		$sql = "SELECT AID FROM bbs WHERE TID = 0 AND SID = " . $row["SID"] .
				" AND visible = 1 AND excerption = 0 AND sub_dt < SUBDATE(NOW(), INTERVAL " .
				$row["topic_retention"] . " DAY)";

		$rs_topic = mysqli_query($db_conn, $sql);
		if ($rs_topic == false)
		{
			echo (bbs_db_error_logged("Query expired topic error: ", mysqli_error($db_conn)));
			exit();
		}

		$aid_list = array(-1);
		while ($row_topic = mysqli_fetch_array($rs_topic))
		{
			array_push($aid_list, $row_topic["AID"]);
		}
		mysqli_free_result($rs_topic);

		if (count($aid_list) > 1)
		{
			$aid_list_str = implode(",", $aid_list);

			// Reserve excerption reply as topic
			$sql = "UPDATE bbs SET TID = 0 WHERE TID IN ($aid_list_str) AND excerption = 1";
			$ret = mysqli_query($db_conn, $sql);
			if ($ret == false)
			{
				echo (bbs_db_error_logged("Update reply error: ", mysqli_error($db_conn)));
				exit();
			}

			echo ("Convert " . mysqli_affected_rows($db_conn) . " replies to topics in section [" .
					$row["SID"] . "]<br />\n");

			$sql = "UPDATE bbs SET visible = 0, reply_count = 0
					WHERE AID IN ($aid_list_str) OR TID IN ($aid_list_str)";
			$ret = mysqli_query($db_conn, $sql);
			if ($ret == false)
			{
				echo (bbs_db_error_logged("Update expired article error: ", mysqli_error($db_conn)));
				exit();
			}

			echo ("Set " . mysqli_affected_rows($db_conn) . " articles in section [" .
				$row["SID"] . "] as invisible<br />\n");
		}
	}
	mysqli_free_result($rs);

	//Purge out-of-date deleted article
	$sql = "SELECT bbs.AID FROM bbs LEFT JOIN bbs_article_op
			ON bbs.AID = bbs_article_op.AID
			WHERE visible = 0 AND bbs_article_op.AID IS NULL
			AND sub_dt < SUBDATE(NOW(), INTERVAL $BBS_article_purge_duration DAY)";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query article to be purged error: ", mysqli_error($db_conn)));
		exit();
	}

	$aid_list = array(-1);
	while ($row = mysqli_fetch_array($rs))
	{
		array_push($aid_list, $row["AID"]);
	}
	mysqli_free_result($rs);

	if (count($aid_list) > 1)
	{
		$aid_list_str = implode(",", $aid_list);

		$sql = "DELETE FROM bbs_content WHERE AID IN ($aid_list_str)";
		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			echo (bbs_db_error_logged("Delete content error: ", mysqli_error($db_conn)));
			exit();
		}

		$sql = "DELETE FROM bbs WHERE AID IN ($aid_list_str)";
		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			echo (bbs_db_error_logged("Delete article error: ", mysqli_error($db_conn)));
			exit();
		}

		echo ("Purged " . mysqli_affected_rows($db_conn) . " articles<br />\n");
	}

	// The upload_file cleanup and the article attachment counts/logs it drives must move
	// together, and files are removed only after the commit so a rollback never leaves a
	// row pointing at a file that is already gone
	$rs = mysqli_query($db_conn, "SET autocommit=0");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		exit();
	}

	$rs = mysqli_query($db_conn, "BEGIN");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Begin transaction error: ", mysqli_error($db_conn)));
		exit();
	}

	//Delete expired upload file
	$sql = "SELECT upload_file.AID FROM upload_file
			INNER JOIN bbs ON upload_file.ref_AID = bbs.AID
			WHERE upload_file.deleted = 0 AND upload_file.deny = 0 AND bbs.visible = 1";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query upload_file error: ", mysqli_error($db_conn)));
		mysqli_rollback($db_conn);
		exit();
	}

	$upload_reserve_list = array(-1);
	$file_reserved = array();
	while ($row = mysqli_fetch_array($rs))
	{
		array_push($upload_reserve_list, $row["AID"]);
		array_push($file_reserved, $row["AID"]);
	}
	mysqli_free_result($rs);

	// Lock the live rows this pass removes (and their article rows) so a concurrent
	// approval cannot slip between this snapshot and the update below
	$sql = "SELECT upload_file.AID, upload_file.ref_AID, upload_file.`check` AS checked, upload_file.deny
			FROM upload_file
			INNER JOIN bbs ON upload_file.ref_AID = bbs.AID
			WHERE upload_file.deleted = 0 AND upload_file.AID NOT IN (" .
			implode(",", $upload_reserve_list) .
			") FOR UPDATE";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query deleted attachment error: ", mysqli_error($db_conn)));
		mysqli_rollback($db_conn);
		exit();
	}

	$attachment_ref_aid_list = array();
	while ($row = mysqli_fetch_array($rs))
	{
		if (intval($row["checked"]) == 1 && intval($row["deny"]) == 0)
		{
			array_push($attachment_ref_aid_list, intval($row["ref_AID"]));
		}
	}
	mysqli_free_result($rs);

	$sql = "UPDATE upload_file SET deleted = 1 WHERE deleted = 0 AND AID NOT IN (" .
			implode(",", $upload_reserve_list) .
			")";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Update upload_file error: ", mysqli_error($db_conn)));
		mysqli_rollback($db_conn);
		exit();
	}

	foreach ($attachment_ref_aid_list as $ref_aid)
	{
		$sql = "UPDATE bbs SET attachment_count = attachment_count - 1
				WHERE AID = $ref_aid AND attachment_count > 0";
		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			echo (bbs_db_error_logged("Update attachment count error: ", mysqli_error($db_conn)));
			mysqli_rollback($db_conn);
			exit();
		}

		if (mysqli_affected_rows($db_conn) == 1)
		{
			$rs = article_op_log($ref_aid, $BBS_sys_uid, "C", "127.0.0.1", $db_conn);
			if ($rs == false)
			{
				echo (bbs_db_error_logged("Add log error: ", mysqli_error($db_conn)));
				mysqli_rollback($db_conn);
				exit();
			}
		}
	}

	$rs = mysqli_query($db_conn, "COMMIT");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Commit transaction error: ", mysqli_error($db_conn)));
		mysqli_rollback($db_conn);
		exit();
	}

	$rs = mysqli_query($db_conn, "SET autocommit=1");
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn)));
		exit();
	}

	if (file_exists("../bbs/upload"))
	{
		$handle = opendir("../bbs/upload");
		while (false !== ($file = readdir($handle)))
		{
			if ($file != "." && $file != ".." && !in_array($file, $file_reserved))
			{
				unlink("../bbs/upload/$file");
			}
		}
		closedir($handle);
	}

	//Delete expired upload photo
	$sql = "SELECT UID, photo_ext FROM user_pubinfo
			WHERE photo = 999 AND photo_enable = 1";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query user photo error: ", mysqli_error($db_conn)));
		exit();
	}

	$file_reserved = array();
	while ($row = mysqli_fetch_array($rs))
	{
		array_push($file_reserved, "face_" . $row["UID"] . "." . $row["photo_ext"]);
	}
	mysqli_free_result($rs);

	if (file_exists("../bbs/images/face/upload_photo"))
	{
		$handle = opendir("../bbs/images/face/upload_photo");
		while (false !== ($file = readdir($handle)))
		{
			if ($file != "." && $file != ".." && !in_array($file, $file_reserved))
			{
				unlink("../bbs/images/face/upload_photo/$file");
			}
		}
		closedir($handle);
	}

	//Purge dead ID
	$life_list = array(-1);
	foreach ($BBS_life_immortal as $life)
	{
		array_push($life_list, $life);
	}

	$sql = "SELECT UID FROM user_pubinfo WHERE life NOT IN (" .
			implode(",", $life_list) .
			") AND last_login_dt < SUBDATE(NOW(), INTERVAL (life + $BBS_user_purge_duration) DAY)
			ORDER BY UID";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query user_pubinfo error: ", mysqli_error($db_conn)));
		exit();
	}

	$uid_list = array(-1);
	while ($row = mysqli_fetch_array($rs))
	{
		array_push($uid_list, $row["UID"]);
	}
	mysqli_free_result($rs);

	if (count($uid_list) > 1)
	{
		$uid_list_str = implode(",", $uid_list);

		echo ("Purge UID in list ($uid_list_str)<br />\n");

		// A table can name several of its own account columns: friend_list holds the
		// relation twice over, once for each side of it. bbs_msg is not here at all: a letter
		// outlives whichever account goes, and only the sweep above, on both sides having
		// trashed it, removes one
		$user_db = array(
			"article_favorite" => "UID",
			"friend_list" => array("UID", "fUID"),
			"section_favorite" => "UID",
			"user_pubinfo" => "UID",
			"user_list" => "UID",
			"user_nickname" => "UID",
			"user_modify_log" => "UID",
			"user_reginfo" => "UID",
			"user_score" => "UID",
			"user_score_log" => "UID",
			"user_modify_email_verify" => "UID",
			"view_article_log" => "UID",
			// Nothing else removes these, so an account that leaves took its own history
			// with it and left the log rows behind for good
			"user_life_log" => "UID",
			"send_pass_log" => "UID",
		);

		foreach($user_db as $table => $columns)
		{
			foreach ((array) $columns as $column)
			{
				$sql = "DELETE FROM $table WHERE $column IN ($uid_list_str)";

				$rs = mysqli_query($db_conn, $sql);
				if ($rs == false)
				{
					echo (bbs_db_error_logged("Delete $table.$column error: ", mysqli_error($db_conn)));
					exit();
				}
			}
		}
	}

	// A letter is read by both sides, so it is dropped only once each side has let go of it: a
	// side keeps its claim while its account exists and it has not trashed the letter. Whether it
	// was read is not a claim on either side, so it plays no part here. Run after the purge above
	// so an account deleted by this same pass counts as gone.
	$sql = "DELETE bbs_msg FROM bbs_msg
			LEFT JOIN user_list AS sender ON sender.UID = bbs_msg.fromUID
			LEFT JOIN user_list AS recipient ON recipient.UID = bbs_msg.toUID
			WHERE bbs_msg.send_dt < SUBDATE(NOW(), INTERVAL $BBS_user_msg_retention DAY)
			AND (sender.UID IS NULL OR bbs_msg.s_deleted)
			AND (recipient.UID IS NULL OR bbs_msg.deleted)";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Delete bbs_msg error: ", mysqli_error($db_conn)));
		exit();
	}

	mysqli_close($db_conn);
?>
<P>数据库整理完毕！</P>
</body>
</html>
