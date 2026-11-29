<?php
	// Unit tests for bbs/theme.inc.php: the page -> registry -> view file contract.
	// No database, no web server.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	chdir(BBS_DIR);
	require_once BBS_DIR . "/theme.inc.php";

	return array(
		"every registered view resolves to a file that exists" => function () {
			global $BBS_theme_set;
			$count = 0;
			foreach ($BBS_theme_set as $theme => $views)
			{
				foreach ($views as $key => $unused)
				{
					if (!str_starts_with($key, "view/"))
					{
						continue;
					}
					$path = get_theme_file($key, $theme);
					assert_true(is_string($path), "$theme/$key must resolve to a path");
					assert_true(is_file($path), "$theme/$key resolves to missing file $path");
					$count++;
				}
			}
			assert_true($count >= 25, "expected at least 25 registered views, found $count");
		},

		"unknown view name returns null" => function () {
			assert_same(null, get_theme_file("view/not_a_registered_view", "default"),
				"an unregistered view must not resolve silently");
		},

		"unknown theme name falls back to default" => function () {
			$path = get_theme_file("view/main", "theme_that_does_not_exist");
			assert_contains("/themes/default/main.view.php", $path, "unknown theme must fall back to default");
			assert_same("default", $GLOBALS["BBS_theme_current"], "current theme must become the fallback theme");
		},

		"css/default resolves to the bare path (theme ships no stylesheet)" => function () {
			assert_same("css/default.css", get_theme_file("css/default", "default"),
				"expected the stylesheet fallback to the bare path");
		},

		"every view name a page asks for is registered" => function () {
			global $BBS_theme_set;
			$references = 0;
			foreach (glob(BBS_DIR . "/*.php") as $page)
			{
				$src = file_get_contents($page);
				if (preg_match_all("/get_theme_file\\(\\s*[\"']view\\/([a-z0-9_]+)[\"']/", $src, $matches))
				{
					foreach ($matches[1] as $view)
					{
						assert_true(isset($BBS_theme_set["default"]["view/$view"]),
							basename($page) . " references unregistered view/$view");
						$references++;
					}
				}
			}
			assert_true($references >= 20, "expected the pages to reference at least 20 views, found $references");
		},

		"converted pages render through their expected views" => function () {
			$expected = array(
				"stat_gen.inc.php" => "statistics", // rendered by statistics.php through the cache
				"index.php" => "index",
				"main.php" => "main",
				"facelist.php" => "facelist",
				"search_form.php" => "search_form",
				"search_form_v2.php" => "search_form_v2",
				"section_master_list.php" => "section_master_list",
				"upload_manage.php" => "upload_manage",
				"user_email_verify.php" => "user_email_verify",
				"user_reg.php" => "user_reg",
				"user_reset_pass.php" => "user_reset_pass",
			);
			foreach ($expected as $page => $view)
			{
				$src = file_get_contents(BBS_DIR . "/" . $page);
				assert_contains('get_theme_file("view/' . $view . '"', $src, "$page must render view/$view");
			}
		},
	);
