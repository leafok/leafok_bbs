<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/ip_mask.inc.php";

	function client_addr(int $mask_level = 0) : string
	{
		$ip = (isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : "");

		return ip_mask($ip, $mask_level, "%");
	}
