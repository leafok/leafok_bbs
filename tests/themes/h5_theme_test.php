<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Tests for the H5 skin, written against the steps in DEVELOP.md ("Worked Example: a New Theme
	// Called abc") and its Chinese twin DEVELOP.zh_CN.md.
	//
	// This file lives under tests/themes rather than tests/cases because everything in it is about
	// one theme: a skin that is still being developed can be added, changed or removed without
	// touching the shared suite, and nothing that only a theme needs is placed inside the served
	// tree. tests/run_tests.php reads both directories.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	chdir(BBS_DIR);
	require_once BBS_DIR . "/theme.inc.php";

	return array(
		"h5 is registered as a sparse theme" => function () {
			global $BBS_theme_set;

			assert_true(isset($BBS_theme_set["h5"]), "h5 is a registered theme");
			assert_same(array("css/h5", "view/main", "view/list", "view/view_article"),
				array_keys($BBS_theme_set["h5"]),
				"it owns a stylesheet and exactly the three converted views");
		},

		"every h5 key resolves to a file inside the theme" => function () {
			global $BBS_theme_set;

			foreach ($BBS_theme_set["h5"] as $key => $name)
			{
				assert_true(!str_contains($name, "../"), "$key stays inside the theme directory");
				assert_true(is_file(BBS_DIR . "/themes/h5/" . $name), "$key ships its own file");
				assert_contains("/themes/h5/", (string) get_theme_file($key, "h5"),
					"$key resolves into the h5 directory, not into default");
			}
		},

		"a borrowed view keeps h5 and unconverted pages keep the classic sheet" => function () {
			$saved = $GLOBALS["BBS_theme_current"];
			$GLOBALS["BBS_theme_current"] = "h5";

			assert_contains("/themes/default/view_user.view.php",
				(string) get_theme_file("view/view_user", "h5"),
				"an unowned view is borrowed from default");
			assert_same("h5", $GLOBALS["BBS_theme_current"], "borrowing does not abandon the theme");
			assert_same("css/default.css?v=" . filemtime(BBS_DIR . "/css/default.css"),
				get_theme_file("css/default", "h5"),
				"and a page h5 has not converted still links the classic stylesheet");

			$GLOBALS["BBS_theme_current"] = $saved;
		},

		"theme selection accepts h5 without changing the device default" => function () {
			$chrome = "Mozilla/5.0 (X11; Linux x86_64) Chrome/120.0 Safari/537.36";
			$iphone = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile Safari/604.1";

			$table = array(
				array("h5", "", $chrome, "h5", "an explicit parameter picks h5"),
				array("h5", "mobile", $iphone, "h5", "and beats a saved choice"),
				array("", "h5", $iphone, "h5", "a saved choice beats the phone guess"),
				array("default", "h5", $chrome, "default", "and can be switched back"),
				array("no_such_theme", "", $chrome, "", "an unknown name is refused"),
				array("", "", $iphone, "mobile", "h5 does not replace the phone default"),
			);

			foreach ($table as $row)
			{
				list($wanted, $saved, $ua, $want, $why) = $row;
				assert_same($want, theme_select($wanted, $saved, $ua), $why);
			}
		},

		"the h5 views keep the view contracts" => function () {
			foreach (array("main", "list", "view_article") as $view)
			{
				$src = (string) file_get_contents(BBS_DIR . "/themes/h5/" . $view . ".view.php");

				assert_contains('if (!isset($result_set))', $src, "$view keeps the standalone guard");
				assert_contains("<!DOCTYPE html>", $src, "$view begins as a document");
				assert_true(!str_contains($src, 'name="viewport"'),
					"$view leaves the viewport to theme_page_filter");
				assert_contains("get_theme_file('css/h5')", $src, "$view links its own stylesheet");
			}

			$list = (string) file_get_contents(BBS_DIR . "/themes/h5/list.view.php");
			assert_true(preg_match('/section_list_choices\(\(string\) \$result_set\["data"\]\["section_select_options"\]\)/',
				$list) == 1, "the section picker disables separator rows like the desktop view does");
		},

		"the page filter supplies exactly one viewport for a document" => function () {
			$page = "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>x</title></head><body>x</body></html>";
			assert_same(1, substr_count(theme_page_filter($page), 'name="viewport"'),
				"a view that no longer hardcodes it still gets one");
		},

		// a theme ships no file that declares a global function, and no second copy of the registry:
		// a helper defined by one skin is silently reused by the next one whose file loads second, and
		// a manifest beside the real $BBS_theme_set drifts unless something compares them - so neither
		// is allowed, and the footer writes the switch bar as markup instead
		"the theme declares no global helper and keeps no second registry" => function () {
			assert_true(!is_file(BBS_DIR . "/themes/h5/switch.inc.php"),
				"the switch bar is markup in the footer, not a helper another skin could shadow");
			assert_true(!is_file(BBS_DIR . "/themes/h5/theme.inc.php"),
				"and bbs/theme.inc.php is the only list of what this theme owns");

			$declared = array();

			foreach ((array) glob(BBS_DIR . "/themes/h5/*.php") as $file)
			{
				$found = array();

				// the return type is what separates a PHP declaration from the javascript the views
				// also carry; a loose "function name(" match would report every script function
				preg_match_all('/^\s*function\s+([a-z_][a-z0-9_]*)\s*\([^)]*\)\s*:/m',
					(string) file_get_contents($file), $found);

				foreach ($found[1] as $name)
				{
					array_push($declared, basename($file) . " declares " . $name);
				}
			}

			assert_same(array(), $declared, implode("; ", $declared));

			$foot = (string) file_get_contents(BBS_DIR . "/themes/h5/foot.inc.php");
			assert_contains("bbs-theme-switch", $foot, "the footer writes the switch bar itself");
			assert_true(!str_contains($foot, "bbs_theme_switch_html("),
				"and does not reach for a global helper to do it");

			$shared = (string) file_get_contents(BBS_DIR . "/foot.inc.php");
			assert_contains('isset($BBS_theme_set[$BBS_theme_current])', $shared,
				"the shared footer only trusts registered theme names");
		},

		// the footer is reached through bbs/foot.inc.php, so the theme has one implementation: the
		// converted pages print the three lines and no account links (they carry their own
		// navigation), a borrowed page gets the account links too because it has none, and nowhere does
		// a page print the copyright twice - which is what the inline tip in main.view.php used to do
		"one footer serves both the converted and the borrowed pages" => function () {
			$home = bbs_get("main.php?theme=h5");

			$sections = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $home["body"], $sections))
			{
				skip_test("the h5 home page links no section");
			}

			$list = bbs_get("list.php?sid=" . $sections[1] . "&theme=h5");
			$links = array();
			preg_match_all('/view_article\.php\?id=(\d+)/', $list["body"], $links);

			if (count($links[1]) == 0)
			{
				skip_test("section " . $sections[1] . " lists no article an anonymous visitor may read");
			}

			$pages = array(
				"home" => $home["body"],
				"list" => $list["body"],
				"article" => bbs_get("view_article.php?id=" . $links[1][0] . "&theme=h5")["body"],
			);

			foreach ($pages as $name => $page)
			{
				assert_same(1, substr_count($page, 'class="h5-foot"'),
					"the converted " . $name . " page ends with the theme footer once");
				assert_same(1, substr_count($page, "bbs-theme-switch"),
					"the " . $name . " page offers the way out once");
				assert_same(1, substr_count($page, "Copyright"),
					"and the " . $name . " page does not repeat the copyright");
				// the footer's row is a <p>; the home view uses the same class on a <div> for its own
				// "更多" block, so the element is what distinguishes the two
				assert_same(0, substr_count($page, '<p class="h5-links">'),
					"the " . $name . " page carries its own navigation, so no account links are added");
			}

			// a page h5 has not converted borrows the desktop view, which includes the shared footer -
			// and that is where the account links belong, because the borrowed page has no navigation
			$borrowed = bbs_get("search_user.php?online=1&theme=h5");
			assert_same(1, substr_count($borrowed["body"], 'class="h5-foot"'),
				"a borrowed page reaches the same theme footer");
			assert_same(1, substr_count($borrowed["body"], '<p class="h5-links">'),
				"and gets the account links the converted pages do not need");

			$src = (string) file_get_contents(BBS_DIR . "/themes/h5/main.view.php");
			assert_true(!str_contains($src, 'tip">Copyright'),
				"the home view no longer prints its own copy of the footer");
		},

		"the switch list offers all three layouts and desktop views stay untouched" => function () {
			$default = (string) file_get_contents(BBS_DIR . "/themes/default/list.view.php");
			assert_true(!str_contains($default, "post-item"), "no h5 card markup in the desktop list view");
			assert_true(!str_contains($default, "h5.css"), "no h5 stylesheet in the desktop list view");

			$saved_uri = $_SERVER["REQUEST_URI"] ?? "";
			$saved_session = $_SESSION ?? array();
			$_SERVER["REQUEST_URI"] = "//evil.example/x";
			$_SESSION = array("BBS_theme_name" => "default");

			assert_same('<span class="s4">桌面版</span> | <span class="s4">移动版</span> | <span class="s4">H5 版</span>',
				theme_switch_links(), "the shared switch list offers all three layouts as text with an unsafe url");

			$_SERVER["REQUEST_URI"] = $saved_uri;
			$_SESSION = $saved_session;
		},

		"the h5 scripts are not served directly" => function () {
			// IIS answers a blocked .php with a 404 error page whose body is not empty,
			// so the status alone is not enough: what matters is that no source leaks.
			foreach (array("main.view.php", "list.view.php", "view_article.view.php",
				"foot.inc.php") as $file)
			{
				$res = bbs_get("themes/h5/" . $file);
				assert_true($res["status"] === 403 || $res["status"] === 404 || $res["body"] === "",
					"$file must not be served (HTTP " . $res["status"] . ")");
				assert_true(!str_contains($res["body"], "<?php"), "$file must not leak PHP source");
			}
		},

		"the h5 service pages answer through the skin's own views" => function () {
			$home = bbs_get("main.php?theme=h5");
			assert_same(200, $home["status"], "main.php answered");
			assert_contains("topbar", $home["body"], "the h5 home view, not the classic table");
			assert_contains("h5.css?v=", $home["body"], "and its own stylesheet");

			// the section and the topic are taken from what this deployment lists, never from ids that
			// happen to exist on one box: a missing article answers 200 with the json envelope, so the
			// status check passes either way and only the markup check notices - as a puzzle rather
			// than as the skip this should be
			$sections = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $home["body"], $sections))
			{
				skip_test("the h5 home page links no section");
			}

			$list = bbs_get("list.php?sid=" . $sections[1] . "&theme=h5");
			assert_same(200, $list["status"], "list.php answered for section " . $sections[1]);
			assert_contains('class="post-item"', $list["body"],
				"the h5 list view, not the borrowed desktop grid");

			$links = array();
			preg_match_all('/view_article\.php\?id=(\d+)/', $list["body"], $links);

			if (count($links[1]) == 0)
			{
				skip_test("section " . $sections[1] . " lists no article an anonymous visitor may read");
			}

			$article = bbs_get("view_article.php?id=" . $links[1][0] . "&theme=h5");
			assert_same(200, $article["status"], "view_article.php answered for article " . $links[1][0]);
			assert_contains("article-card", $article["body"], "the h5 article view");

			$desk = bbs_get("main.php?theme=default");
			assert_same(0, substr_count($desk["body"], "topbar"),
				"no h5 markup leaks into a desktop page");
		},
	);
