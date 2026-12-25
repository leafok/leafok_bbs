<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/session_init.inc.php";
	// The page fixes (doctype, viewport) are installed by the theme layer as an output buffer, and
	// that has to be in place before this file starts buffering of its own: ob_get_clean() closes
	// the innermost buffer, and a buffer closed that way never runs its callback, so capturing the
	// generator below would otherwise discard the theme filter along with the buffer.
	require_once __DIR__ . "/theme.inc.php";

	force_login();

	$no_cache = (isset($_GET["cache"]) && $_GET["cache"] == "0");

	$cache_path = "../stat/stat.html";
	$buffer = false;
	if (!$no_cache && file_exists($cache_path))
	{
		if (time() - filemtime($cache_path) < $BBS_stat_gen_interval)
		{
			$buffer = file_get_contents($cache_path);
		}
	}
	if ($buffer == false)
	{
		ob_start();

		include __DIR__ . "/stat_gen.inc.php";

		$buffer = theme_page_filter(ob_get_clean());

		// what is stored is what gets served, so a page read from this file needs no second pass
		file_put_contents($cache_path, $buffer);
	}

	echo $buffer;
?>
