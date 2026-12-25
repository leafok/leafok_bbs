<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/vn_gif.inc.php";
	require_once __DIR__ . "/session_init.inc.php";

	$_SESSION["BBS_vn_str"] = VN_gen_str(4);
	VN_gif_display($_SESSION["BBS_vn_str"]);
