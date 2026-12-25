<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// client_addr.inc.php includes "../lib/ip_mask.inc.php" relative to the
	// working directory, so load it the way the pages do (cwd = bbs/).
	chdir(BBS_DIR);
	require_once __DIR__ . "/../../lib/client_addr.inc.php";

	return array(
		"client_addr masks the requesting address" => function () {
			$saved = $_SERVER["REMOTE_ADDR"] ?? null;
			$_SERVER["REMOTE_ADDR"] = "10.20.30.40";

			assert_same("10.20.30.40", client_addr(), "default keeps the full address");
			assert_same("10.20.%.%", client_addr(2), "level 2 masks the last two octets with %");
			assert_same("%.%.%.%", client_addr(9), "levels above 4 are clamped");

			if ($saved === null)
			{
				unset($_SERVER["REMOTE_ADDR"]);
			}
			else
			{
				$_SERVER["REMOTE_ADDR"] = $saved;
			}
		},
		"client_addr tolerates a missing REMOTE_ADDR" => function () {
			$saved = $_SERVER["REMOTE_ADDR"] ?? null;
			unset($_SERVER["REMOTE_ADDR"]);

			assert_same("", client_addr(2), "missing address masks to an empty string");

			if ($saved !== null)
			{
				$_SERVER["REMOTE_ADDR"] = $saved;
			}
		},
	);
