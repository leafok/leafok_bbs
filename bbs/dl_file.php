<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";

	$aid = (isset($_GET["aid"]) ? intval($_GET["aid"]) : 0);
	$force = (isset($_GET["force"]) && $_GET["force"] == "1");

	if ($force && !$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		header('HTTP/1.0 403 Forbidden');
		echo ("Invalid usage");
		exit();
	}

	$sql = "SELECT * FROM upload_file WHERE AID = $aid AND deny = 0 AND deleted = 0";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		header('HTTP/1.0 500 Internal Server Error');
		echo (bbs_db_error_logged("Query upload error: ", mysqli_error($db_conn)));
		exit();
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$filename = $row["filename"];
		$check = $row["check"];
		$url = "./upload/$aid";
	}
	else
	{
		header('HTTP/1.0 404 Not Found');
		echo ("File not exists");
		exit();
	}
	mysqli_free_result($rs);

	mysqli_close($db_conn);

	if (!$check && !$force)
	{
		header('HTTP/1.0 403 Forbidden');
		echo ("Not approved yet");
		exit();
	}

	if (!file_exists($url))
	{
		header('HTTP/1.0 404 Not Found');
		echo ("File not found");
		exit();
	}

	if (!($file = fopen($url, "rb")))
	{
		header('HTTP/1.0 404 Not Found');
		echo ("Open file error");
		exit();
	}

	header("Content-type: application/octet-stream");
	header("Content-Length: " . filesize($url));

	// The stored name is user supplied: keep a quote-free ASCII fallback for old
	// clients and carry the real name in the RFC 5987 parameter
	$fallback_name = preg_replace("/[^A-Za-z0-9._ -]/", "_", $filename);
	header('Content-Disposition: attachment; filename="' . $fallback_name . '"' .
			"; filename*=UTF-8''" . rawurlencode($filename));

	while (!feof($file)) {
		echo fread($file, 4096);
	}

	fclose ($file);
