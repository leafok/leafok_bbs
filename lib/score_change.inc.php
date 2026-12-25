<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . "/db_query.inc.php";

function score_change(int $uid, int $score_change, string $reason, mysqli $db_conn) : int
{
	$score_change = intval($score_change);

	if ($score_change == 0)
	{
		return 0; // OK if no change
	}

	$sql = "SELECT score FROM user_score WHERE UID = $uid FOR UPDATE";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		return -1; // Query error
	}

	// Free the locking read before returning on any failure path below
	$row = mysqli_fetch_array($rs);
	mysqli_free_result($rs);

	if ($row)
	{
		if ($score_change < 0 && $row["score"] + $score_change < 0)
		{
			return 1; // No enough balance
		}

		$sql = "UPDATE user_score SET score = score + ($score_change)
				WHERE UID = $uid";

		$ret = mysqli_query($db_conn, $sql);
		if ($ret == false)
		{
			return -2; // Update error
		}
	}
	else
	{
		$sql = "INSERT INTO user_score(UID, score) VALUES($uid, $score_change)";

		$ret = mysqli_query($db_conn, $sql);
		if ($ret == false)
		{
			return -3; // Insert error
		}
	}

	try
	{
		bbs_q_exec($db_conn, "INSERT INTO user_score_log(UID, score_change, reason, dt)
				VALUES(?, ?, ?, NOW())", array($uid, $score_change, $reason));
	}
	catch (BbsDbError $e)
	{
		bbs_db_error_logged("Add score log error: ", $e->getMessage(), $e->sql);

		return -4; // Add log error
	}

	return 0;
}
