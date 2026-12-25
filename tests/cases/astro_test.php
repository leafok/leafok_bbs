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

	require_once BBS_ROOT . "/lib/astro.inc.php";

	return array(
		"Date2Astro resolves the sign boundaries" => function () {
			assert_same("摩羯", Date2Astro(1, 20), "January 20 is still Capricorn");
			assert_same("水瓶", Date2Astro(1, 21), "January 21 starts Aquarius");
			assert_same("水瓶", Date2Astro(2, 19), "February 19 is still Aquarius");
			assert_same("双鱼", Date2Astro(2, 20), "February 20 starts Pisces");
			assert_same("白羊", Date2Astro(3, 21), "March 21 starts Aries");
			assert_same("射手", Date2Astro(12, 21), "December 21 is still Sagittarius");
			assert_same("摩羯", Date2Astro(12, 22), "December 22 starts Capricorn again");
		},
		"Date2Astro falls back to Capricorn on invalid input" => function () {
			assert_same("摩羯", Date2Astro(0, 10), "month below range");
			assert_same("摩羯", Date2Astro(13, 1), "month above range");
			assert_same("摩羯", Date2Astro(1, 0), "day below range");
			assert_same("摩羯", Date2Astro(1, 32), "day above range");
		},
	);
