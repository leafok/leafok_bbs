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

	require_once BBS_ROOT . "/lib/passwd.inc.php";

	return array(
		"verify_pass_complexity enforces length and character classes" => function () {
			assert_true(verify_pass_complexity("Abc123", "", 6), "a mixed password at the minimum length must pass");
			assert_true(!verify_pass_complexity("Abc12", "", 6), "too short");
			assert_true(!verify_pass_complexity("abcdef1", "", 6), "missing upper case");
			assert_true(!verify_pass_complexity("ABCDEF1", "", 6), "missing lower case");
			assert_true(!verify_pass_complexity("Abcdefg", "", 6), "missing digit");
		},
		"verify_pass_complexity rejects the username inside the password" => function () {
			assert_true(!verify_pass_complexity("MyName1", "myname", 6), "containment check is case-insensitive");
			assert_true(!verify_pass_complexity("xUser9x", "user", 6), "username may appear anywhere");
			assert_true(verify_pass_complexity("Abc123", "someone", 6), "unrelated username must not matter");
		},
		"gen_passwd uses the expected charset and length" => function () {
			assert_same("", gen_passwd(0), "zero length yields an empty string");
			assert_true(preg_match('/^[0-9A-Za-z]{32}$/', gen_passwd(32)) === 1, "charset and length must match");
			assert_true(gen_passwd(32) !== gen_passwd(32), "consecutive passwords must not repeat");
		},
	);
