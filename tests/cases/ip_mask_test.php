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

	require_once BBS_ROOT . "/lib/ip_mask.inc.php";

	return array(
		"ip_mask replaces the requested number of octets" => function () {
			assert_same("1.2.*.*", ip_mask("1.2.3.4"), "default level hides the last two octets");
			assert_same("1.2.3.4", ip_mask("1.2.3.4", 0), "level 0 returns the address unchanged");
			assert_same("1.*.*.*", ip_mask("1.2.3.4", 3), "level 3 hides the last three octets");
			assert_same("*.*.*.*", ip_mask("1.2.3.4", 4), "level 4 hides every octet");
		},
		"ip_mask clamps and customizes the mask" => function () {
			assert_same("*.*.*.*", ip_mask("1.2.3.4", 9), "levels above 4 are clamped");
			assert_same("1.2.#.#", ip_mask("1.2.3.4", 2, "#"), "custom mask character");
		},
		"ip_mask leaves non-IPv4 values unchanged" => function () {
			assert_same("localhost", ip_mask("localhost"), "hostnames are not maskable");
			assert_same("2001:db8::1", ip_mask("2001:db8::1"), "IPv6 addresses are not maskable");
			assert_same("1.2.3", ip_mask("1.2.3"), "incomplete IPv4 addresses are not maskable");
			assert_same("", ip_mask(""), "empty input stays empty");
		},
	);
