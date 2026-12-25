<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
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

		// a sparse theme has to stay itself: portal/xml/gen_ex/export_xml borrow most of their
		// keys from default, and if borrowing a view also abandoned the theme then the theme's own
		// stylesheet would never be reached - which is exactly what a mobile theme depends on
		"a theme that borrows a view keeps its own stylesheet" => function () {
			$saved = $GLOBALS["BBS_theme_current"];
			$portal_css = BBS_DIR . "/themes/portal/css/default.css";

			$GLOBALS["BBS_theme_current"] = "portal";

			$borrowed = get_theme_file("view/list", "portal");
			assert_contains("/themes/default/list.view.php", $borrowed,
				"a key the theme does not carry is borrowed from default");
			assert_same("portal", $GLOBALS["BBS_theme_current"],
				"and the borrowed lookup does not drop the theme");

			assert_same("../bbs/themes/portal/css/default.css?v=" . filemtime($portal_css),
				get_theme_file("css/default"),
				"so the theme's own stylesheet is still the one a page links");

			$GLOBALS["BBS_theme_current"] = $saved;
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

		// the mobile theme carries its own sheet and its own views for the screens whose desktop shape
		// is a table; every other view is still borrowed, which is what the per-key fallback above
		// makes possible
		"the mobile theme owns its list and article views and borrows the rest" => function () {
			global $BBS_theme_set;

			assert_true(isset($BBS_theme_set["mobile"]), "mobile is a registered theme");
			assert_same(array("css/default", "view/main", "view/list", "view/view_article"),
				array_keys($BBS_theme_set["mobile"]),
				"and it registers a stylesheet and the views that needed a different shape");

			$css = BBS_DIR . "/themes/mobile/css/default.css";
			assert_true(is_file($css), "the mobile stylesheet exists");

			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			assert_true(count($views) >= 25, "there are views to borrow: " . count($views));

			$saved = $GLOBALS["BBS_theme_current"];
			$flipped = array();

			foreach ($views as $file)
			{
				$key = "view/" . basename($file, ".view.php");
				$GLOBALS["BBS_theme_current"] = "mobile";

				$path = get_theme_file($key, "mobile");

				// a key the theme owns resolves to its own file, which has to exist; any other key
				// hands back the default file. Either way the theme itself has to stay mobile.
				if (isset($BBS_theme_set["mobile"][$key]))
				{
					$expected = BBS_DIR . "/themes/mobile/" . $BBS_theme_set["mobile"][$key];

					if (!is_file((string) $expected))
					{
						array_push($flipped, $key . " owns a file that is not there: " . $expected);
					}
				}
				else
				{
					$expected = $file;
				}

				if ($path !== $expected)
				{
					array_push($flipped, $key . " -> " . $path);
				}

				if ($GLOBALS["BBS_theme_current"] != "mobile")
				{
					array_push($flipped, $key . " abandoned the theme");
				}
			}

			$GLOBALS["BBS_theme_current"] = $saved;
			assert_same(array(), $flipped, "views that did not resolve cleanly: " . implode(" | ", $flipped));
		},

		// which theme a request gets, as a table rather than as an if-chain nobody re-reads
		"theme selection: an explicit choice beats the device guess" => function () {
			$iphone = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1";
			$chrome = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36";
			$android = "Mozilla/5.0 (Linux; Android 13; SM-G991B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36";
			$ipad = "Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1";

			// wanted, saved, user agent, expected, why
			$table = array(
				array("", "", $chrome, "default", "a desktop visitor with no choice stays on default"),
				array("", "", $iphone, "mobile", "a phone is detected"),
				array("", "", $android, "mobile", "android is detected"),
				array("", "default", $iphone, "default", "a choice the visitor made beats the guess"),
				array("", "mobile", $chrome, "mobile", "and the reverse holds on a desktop"),
				array("mobile", "", $chrome, "mobile", "an explicit parameter wins with no session"),
				array("default", "", $iphone, "default", "and can opt out on a phone"),
				array("", "", $ipad, "default", "a tablet keeps the wide layout"),
				array("bogus", "", $iphone, "", "a parameter naming no theme is refused, not stored"),
				array("", "bogus", $iphone, "mobile", "a stale bogus session value cannot strand the visitor"),
			);

			foreach ($table as $row)
			{
				list($wanted, $saved, $ua, $want, $why) = $row;
				assert_same($want, theme_select($wanted, $saved, $ua), $why);
			}
		},

		// session_init decides the theme after session_start(), because that call repopulates
		// $_SESSION, and it seeds the value as "not chosen yet" rather than "default"
		"session init applies the selection in the right order" => function () {
			$src = (string) file_get_contents(BBS_DIR . "/session_init.inc.php");

			$start = strpos($src, "session_start();");
			$decide = strpos($src, "theme_select(");
			$keepalive = strpos($src, "//Keep alive");

			assert_true($start !== false && $decide !== false, "the session start and the decision are both there");
			assert_true($start < $decide, "the theme is decided after session_start()");
			assert_true($decide < $keepalive, "and before keep_alive() can end the session");
			assert_contains('$_SESSION["BBS_theme_name"] = "";', $src,
				"a new session starts unchosen so the device guess can apply");
		},
	);
