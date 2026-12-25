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

	require_once BBS_ROOT . "/lib/cache_ver.inc.php";

	// A directory of its own, so nothing here touches the real page cache
	function cache_test_dir() : string
	{
		static $dir = null;

		if ($dir === null)
		{
			$dir = sys_get_temp_dir() . "/bbs_cache_test_" . getmypid();
			if (!is_dir($dir))
			{
				mkdir($dir, 0700, true);
			}
		}

		return $dir;
	}

	// A path whose parent is a regular file, so no directory can ever appear there.
	// Root included, which a permission denied path would not have stopped
	function cache_blocked_dir() : string
	{
		static $blocked = null;

		if ($blocked === null)
		{
			$blocked = sys_get_temp_dir() . "/bbs_cache_blocked_" . getmypid();
			file_put_contents($blocked, "a file where a directory would be needed");
		}

		return $blocked;
	}

	return array(
		"the cache path carries the epochs it was built with" => function () {
			$dir = cache_test_dir();

			assert_same($dir . "/section_list_7.v0_0", bbs_cache_path("section_list", 7, $dir),
				"a fresh cache directory has no epochs yet");

			bbs_cache_bump(7, $dir);
			$after_user = bbs_cache_path("section_list", 7, $dir);
			assert_same($dir . "/section_list_7.v0_1", $after_user, "the user epoch is part of the name");

			bbs_cache_bump(0, $dir);
			assert_same($dir . "/section_list_7.v1_1", bbs_cache_path("section_list", 7, $dir),
				"the global epoch is part of the name too");
			assert_same($dir . "/section_menu_0.v1", bbs_cache_path("section_menu", 0, $dir),
				"an anonymous cache only sees the global epoch");
		},
		"bumping one user does not expire another" => function () {
			$dir = cache_test_dir();

			$before_a = bbs_cache_path("section_list", 11, $dir);
			$before_b = bbs_cache_path("section_list", 12, $dir);

			bbs_cache_bump(11, $dir);

			assert_true($before_a !== bbs_cache_path("section_list", 11, $dir), "user 11 was expired");
			assert_same($before_b, bbs_cache_path("section_list", 12, $dir), "user 12 keeps its cache");
		},
		"a stored body loads back until it expires" => function () {
			$dir = cache_test_dir();
			$path = bbs_cache_path("www_doc_list", 21, $dir);

			assert_same(null, bbs_cache_load($path), "nothing is cached yet");
			assert_true(bbs_cache_store($path, "<html>home</html>"), "the body is written");
			assert_same("<html>home</html>", bbs_cache_load($path, 3600), "the body comes back inside the interval");
			assert_same("<html>home</html>", bbs_cache_load($path), "with no interval it never ages out");

			touch($path, time() - 7200);
			assert_same(null, bbs_cache_load($path, 3600), "an hour of age expires it");
		},
		"a body older than the given time is refused" => function () {
			$dir = cache_test_dir();
			$path = bbs_cache_path("section_menu", 22, $dir);

			bbs_cache_store($path, "menu");
			// The privilege set of a session is only known to be current if the
			// cache was built after it logged in
			assert_same(null, bbs_cache_load($path, 0, time() + 60), "written before the session, so useless");
			assert_same("menu", bbs_cache_load($path, 0, time() - 60), "written after it, so usable");
		},
		"storing prunes the earlier versions of the same key" => function () {
			$dir = cache_test_dir();

			$first = bbs_cache_path("section_list", 23, $dir);
			bbs_cache_store($first, "one");
			assert_true(is_file($first), "the first version exists");

			bbs_cache_bump(23, $dir);
			$second = bbs_cache_path("section_list", 23, $dir);
			assert_true($first !== $second, "the bump produced a new name");

			bbs_cache_store($second, "two");
			assert_true(is_file($second), "the new version exists");
			assert_true(!is_file($first), "the stale version was dropped");

			// An unrelated key must survive
			$other = bbs_cache_path("section_menu", 23, $dir);
			bbs_cache_store($other, "menu");
			assert_true(is_file($other), "the sibling key is untouched");

			bbs_cache_store($second, "two again");
			assert_true(is_file($second) && is_file($other), "rewriting the current version keeps both keys");
		},
		"a bump says whether it landed" => function () {
			$dir = cache_test_dir();

			assert_same(true, bbs_cache_bump(31, $dir), "the user counter was written");
			assert_same(true, bbs_cache_bump(0, $dir), "the shared counter too");
			assert_true(is_file($dir . "/epoch_user_31") && is_file($dir . "/epoch_all"), "both files exist");

			assert_same(false, bbs_cache_bump(31, cache_blocked_dir()),
				"a cache directory that cannot be created cannot be expired either");
		},
		"a write that cannot happen is reported" => function () {
			$blocked = cache_blocked_dir() . "/sub";

			assert_same(false, bbs_cache_store($blocked . "/x.v0", "body"),
				"an unwritable directory is not silently ignored");
			assert_same(null, bbs_cache_load($blocked . "/x.v0"), "reading it back fails too");
		},
		"the temp cache tree cleans up" => function () {
			$dir = cache_test_dir();
			$blocked = cache_blocked_dir();

			foreach (glob($dir . "/*") as $file)
			{
				unlink($file);
			}
			rmdir($dir);
			unlink($blocked);

			assert_true(!is_dir($dir), "the test directory is gone again");
			assert_true(!file_exists($blocked), "and so is the file that blocked the other path");
		},
	);
