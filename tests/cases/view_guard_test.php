<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Theme views must never run on their own: loaded without the page that sets
	// $result_set they exit silently, and the web server must not serve them.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	return array(
		"standalone inclusion of any view prints nothing and exits 0" => function () {
			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			assert_true(count($views) >= 25, "expected the default theme views, found " . count($views));

			foreach ($views as $view)
			{
				$code = 'chdir(' . var_export(BBS_DIR, true) . '); include ' . var_export($view, true) . ';';
				$cmd = escapeshellarg(PHP_BINARY)
					. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
					. escapeshellarg($code) . " 2>&1";
				exec($cmd, $output, $status);
				$text = implode("\n", $output);

				assert_same(0, $status, basename($view) . " exited with status $status when loaded standalone: $text");
				assert_same("", $text, basename($view) . " produced output when loaded standalone");
			}
		},

		"views are blocked or empty over HTTP" => function () {
			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			foreach ($views as $view)
			{
				$res = bbs_get("themes/default/" . basename($view));
				assert_true($res["status"] === 403 || $res["body"] === "",
					basename($view) . " is directly servable (HTTP " . $res["status"] . ")");
			}
		},
		// the portal arrived as a submodule, which puts a .git entry under a served path. The
		// dot-file rule is written to match at any depth; this checks it does. The guard asks for
		// the portal's own file rather than for the shape of .git: a submodule that was cloned
		// stores .git as a one line gitfile, and only an in-place repository has it as a
		// directory, so testing is_dir() skipped the case on the machine with the content present
		"the portal repository stays unreachable over HTTP" => function () {
			if (!is_file(BBS_ROOT . "/www/head.inc.php"))
			{
				skip_test("the www submodule is not checked out here");
			}

			$root = dirname(BBS_TEST_BASE);
			foreach (array("/www/.git", "/www/.git/config", "/www/.git/HEAD", "/www/head.inc.php") as $path)
			{
				$res = bbs_http($root . $path);
				if ($res === null)
				{
					skip_test("no response from " . $root);
				}

				assert_same(403, $res["status"], $path . " must not be readable over HTTP");
			}
		},
	);
