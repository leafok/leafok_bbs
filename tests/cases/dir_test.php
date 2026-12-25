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

	require_once BBS_ROOT . "/lib/dir.inc.php";

	return array(
		"delTree removes a nested directory tree" => function () {
			$root = sys_get_temp_dir() . "/bbs_deltree_" . bin2hex(random_bytes(6));

			assert_true(mkdir($root . "/a/b", 0777, true), "fixture directory must be creatable");
			file_put_contents($root . "/top.txt", "x");
			file_put_contents($root . "/a/b/deep.txt", "y");

			assert_true(delTree($root), "delTree must succeed on an existing tree");
			assert_true(!file_exists($root), "the whole tree must be gone");
		},
		"delTree reports failure on a missing directory" => function () {
			$missing = sys_get_temp_dir() . "/bbs_deltree_missing_" . bin2hex(random_bytes(6));
			assert_same(false, delTree($missing), "a missing directory must not report success");
		},
	);
