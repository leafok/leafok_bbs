<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";

//Log article operation into table bbs_article_log
function article_op_log(int $aid, int $uid, string $op_type, string $ip_addr, ?mysqli $db_conn = null) : mysqli_result | bool
{
	/*
		Type	Description
		A		Add article
		D		Delete article
		X		Delete article by Admin
		S		Restore article
		L		Lock article
		U		Unlock article
		M		Modify article
		T		Move article
		E		Set article as excerption
		O		Unset article as excerption
		F		Set article on top
		V		Unset article on top
		Z		Set article as trnasship
		C		Change attachment count
	*/

	$sql = "INSERT INTO bbs_article_op(AID, UID, type, op_dt, op_ip)
			VALUES(?, ?, ?, NOW(), ?)";

	// Callers test for false and report the driver error themselves, so the
	// failure keeps the shape mysqli_query had instead of escaping as an exception
	try
	{
		bbs_q_exec($db_conn, $sql, array($aid, $uid, $op_type, $ip_addr));

		return true;
	}
	catch (BbsDbError $e)
	{
		return false;
	}
}

//Add/Subtract user exp
function user_exp_change(int $uid, int $exp_change, ?mysqli $db_conn = null) : mysqli_result | bool
{
	$sql = "UPDATE user_pubinfo SET exp = exp + $exp_change WHERE UID = $uid";

	$ret = mysqli_query($db_conn, $sql);

	return $ret;
}
