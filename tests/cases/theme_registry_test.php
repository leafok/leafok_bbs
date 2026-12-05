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

		"css/default resolves to the served path with a stamp" => function () {
			$on_disk = BBS_DIR . "/css/default.css";

			// the default theme ships no stylesheet of its own, so the url stays relative to the
			// page and the file the browser fetches is the one under bbs/
			assert_true(!str_contains(get_theme_file("css/default", "default"), "../bbs/"),
				"the fallback url must stay relative, as the pages have always linked it");
			assert_same("css/default.css?v=" . filemtime($on_disk), get_theme_file("css/default", "default"),
				"and it must carry the stamp of the file that is actually served");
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

		// the repository is public while /www is a submodule of a private one, so no theme may lean
		// on files that exist only there: an outside reader gets an empty /www, where a php include
		// is fatal and a stylesheet path is a silent 404
		"no theme entry or view include reaches into the www submodule" => function () {
			global $BBS_theme_set;

			$assets = 0;
			foreach ($BBS_theme_set as $theme => $map)
			{
				foreach ($map as $key => $name)
				{
					assert_true(!str_contains($name, "../"),
						"$theme/$key points outside its own theme directory: $name");

					if (str_starts_with($key, "view/"))
					{
						continue;
					}

					$assets++;
				}
			}
			assert_true($assets >= 4, "the asset entries were walked, found $assets");

			$hits = array();
			foreach (glob(BBS_DIR . "/themes/*/*.view.php") as $view)
			{
				$src = (string) file_get_contents($view);
				if (preg_match_all('/(?:require|include)[^;]*?"[^"]*\/www\/[^"]*"/', $src, $found))
				{
					foreach ($found[0] as $line)
					{
						array_push($hits, basename($view) . ": " . $line);
					}
				}
			}
			assert_same(array(), $hits, "views that load files from the submodule: " . implode(" | ", $hits));
		},

		// the portal theme is self-contained only while these files are in it
		"the portal theme carries its own stylesheet, icon and chrome" => function () {
			$dir = BBS_DIR . "/themes/portal";

			foreach (array("css/default.css", "images/dl.gif", "head.inc.php", "foot.inc.php",
				"view_article.view.php") as $file)
			{
				assert_true(is_file($dir . "/" . $file), "the portal theme must ship $file");
			}

			global $BBS_theme_set;
			assert_same("css/default.css", $BBS_theme_set["portal"]["css/default"],
				"its stylesheet is the theme's own copy");
			assert_same("images/dl.gif", $BBS_theme_set["portal"]["images/dl"],
				"and so is its download icon");

			$view = (string) file_get_contents($dir . "/view_article.view.php");
			assert_contains('include __DIR__ . "/head.inc.php";', $view, "the view includes the theme's header");
			assert_contains('include __DIR__ . "/foot.inc.php";', $view, "and the theme's footer");
		},
	);
