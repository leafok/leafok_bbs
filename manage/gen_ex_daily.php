<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI != "cli")
	{
		http_response_code(403);
		echo ("Invalid usage");
		exit();
	}

	chdir(dirname($_SERVER["argv"][0]));

	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";

	$sql = "SELECT section_config.SID, section_config.title AS s_title FROM section_config
			INNER JOIN section_class ON section_config.CID = section_class.CID
			WHERE section_config.enable AND section_class.enable AND ex_update
			ORDER BY section_class.sort_order, section_config.sort_order";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		bbs_cli_db_error("Query section error: ", $db_conn);
		exit();
	}

	$new = false;

	while ($row = mysqli_fetch_array($rs))
	{
		echo ("更新 [".$row["s_title"]."] 中...\n");

		$buffer = shell_exec($PHP_bin . " ./gen_ex_section.php " . $row["SID"]);
		echo ($buffer . "\n");

		$new = true;
	}

	mysqli_free_result($rs);
	mysqli_close($db_conn);

	if ($new)
	{
		echo ("生成目录中...\n");

		$buffer = shell_exec($PHP_bin . " gen_ex_index.php");
		if (!$buffer || file_put_contents("../gen_ex/index.html", $buffer) == false)
		{
			echo ("Open output error!");
			exit();
		}

		// Every package embeds gen_ex/index.html, and gen_ex_section packed each rebuilt
		// section before the index above was written; re-pack all once the index is fresh.
		// Quiet on success; a failure goes to stderr (cron sees it) and the error log
		echo ("打包下载包中...\n");

		$pack_lines = array();
		$pack_status = -1;
		exec($PHP_bin . " ./gen_ex_pack.php all 2>&1", $pack_lines, $pack_status);
		if ($pack_status !== 0)
		{
			fwrite(STDERR, implode("\n", $pack_lines) . "\n");
			error_log("gen_ex_pack all failed (status " . $pack_status . "): " .
				trim(implode("\n", $pack_lines)));
			exit(1);
		}
	}
?>
