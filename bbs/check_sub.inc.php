<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . "/../lib/db_query.inc.php";
function check_badwords(string $str_check, string $bw_replace = "", ?int & $bw_count = null) : string | null
{
	$badwords_dict = "../conf/badwords.conf";

	$contents = file_get_contents($badwords_dict);
	if ($contents == false)
	{
		// echo ("Load bad words dict failed!\n");
		return null;
	}

	// Builds the ban words array
	$word_list = explode("\n", str_replace("\r\n", "\n", $contents));

	$bw_patterns = array();

	// Do the checking
	foreach ($word_list as $word)
	{
	    if ($word != "")
	    {
			array_push($bw_patterns, "/" . $word . "/i");
		}
	}

	$str_check = preg_replace($bw_patterns, $bw_replace, $str_check, -1, $bw_count);

	return $str_check;
}

function check_post_count(int $count_limit, int $sid, bool $topic_only, mysqli $db_conn) : bool | null
{
	$s_topic_count = 0;

	$sql = "SELECT COUNT(*) AS cc FROM (
			SELECT AID, UID FROM bbs WHERE SID = $sid " .
			($topic_only ? "AND TID = 0 " : "") .
			"AND sub_dt >= SUBDATE(NOW(), INTERVAL 1 DAY)
			ORDER BY AID DESC LIMIT $count_limit
			) AS s1 WHERE UID = " . $_SESSION["BBS_uid"];

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Query recent topic error: ", mysqli_error($db_conn)));
		return null;
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$s_topic_count = $row["cc"];
	}
	mysqli_free_result($rs);

	return ($s_topic_count < $count_limit);
}
