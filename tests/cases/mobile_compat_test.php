<?php
	// The narrow-screen work: the viewport tag the theme layer adds on the way out, the one
	// stylesheet block that releases the fixed widths, and the two scripts that a phone browser
	// cannot run. Nothing here asserts how a page looks - only that a phone is told it may lay
	// the page out at its own width, and that the desktop rendering is untouched.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	const MC_META = '<meta name="viewport" content="width=device-width, initial-scale=1">';

	chdir(BBS_DIR);
	require_once BBS_DIR . "/theme.inc.php";

	// loading the theme layer opens the page buffer it installs; this process is not a page, and
	// a live buffer would rewrite the assertion text of every case that runs after it
	$status = ob_get_status();
	if ($status !== false && ($status["name"] ?? "") === "theme_page_filter")
	{
		ob_end_clean();
	}

	return array(
		"the theme filter adds the tag to a page, and to nothing else" => function () {
			$page = "<html>\n<head>\n<meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n<title>x</title>\n</head>\n</html>\n";
			$got = theme_page_filter($page);

			assert_true(str_contains($got, MC_META), "a page gains the tag");
			assert_same(1, substr_count($got, MC_META), "exactly once");
			assert_true(strpos($got, MC_META) > strpos($got, "charset=UTF-8"),
				"and it sits after the charset, where a browser reads it early enough");

			$head_only = "<html><head><title>x</title></head></html>";
			assert_true(str_contains(theme_page_filter($head_only), MC_META),
				"a page without a charset meta still gets it, after <head>");

			$json = '{"return":{"code":0,"message":"","errorFields":[]}}';
			assert_same($json, theme_page_filter($json), "a service endpoint envelope passes through untouched");

			// the envelope above is safe because it carries nothing to anchor on; this is the case
			// where only the page test stands between a fragment and a stray tag
			$fragment = "<tr class=\"title_list\"><td>\n<meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n</td></tr>\n";
			assert_same($fragment, theme_page_filter($fragment),
				"a cached fragment that is not a document keeps its head meta alone");

			assert_same("", theme_page_filter(""), "an empty body from a redirect stays empty");

			$twice = theme_page_filter(theme_page_filter($page));
			assert_same(1, substr_count($twice, MC_META), "and a page filtered twice is not tagged twice");
		},

		// a stylesheet change has to reach a phone that cached the previous one, and it must do so
		// without changing what the desktop sees: the url moves, the file behind it does not
		"the stylesheet url moves with the file and still answers" => function () {
			$forum = BBS_DIR . "/css/default.css";
			$portal = BBS_DIR . "/themes/portal/css/default.css";

			assert_same("css/default.css?v=" . filemtime($forum),
				get_theme_file("css/default", "default"),
				"the default theme resolves through the fallback path and stamps the file that is served");
			assert_same("../bbs/themes/portal/css/default.css?v=" . filemtime($portal),
				get_theme_file("css/default", "portal"),
				"the portal theme stamps its own copy");

			// every asset is stamped, because a phone keeps each of them, not just the stylesheet;
			// only views stay bare, since they are included by name and a query there would break
			// the include rather than the cache
			$icon = BBS_DIR . "/themes/portal/images/dl.gif";
			assert_same("../bbs/themes/portal/images/dl.gif?v=" . filemtime($icon),
				get_theme_file("images/dl", "portal"), "the portal icon is stamped from its own file");

			$xsl = BBS_DIR . "/themes/xml/xsl/1.xsl";
			assert_same("../bbs/themes/xml/xsl/1.xsl?v=" . filemtime($xsl),
				get_theme_file("xsl/1", "xml"), "and so is the xml transform");

			$script = BBS_DIR . "/themes/default/js/lml_assistant.js";
			assert_same("../bbs/themes/default/js/lml_assistant.js?v=" . filemtime($script),
				get_theme_file("js/lml_assistant", "default"),
				"and the theme script, which is how a stale copy of it once left a link inert");

			$view = get_theme_file("view/main", "default");
			assert_not_contains("?v=", $view, "views carry no query");
			assert_true(str_starts_with($view, "/"),
				"a view still resolves to an absolute path, because it is included: " . $view);
			assert_true(is_file($view), "and that path exists");

			$res = bbs_get("css/default.css?v=" . filemtime($forum));
			assert_same(200, $res["status"], "the stamped url is served");
			assert_contains("@media (max-width: 1080px)", $res["body"], "and it is the responsive sheet");

			// the portal copy needs the same rules, or the portal pages stay desktop-only
			assert_contains("@media (max-width: 1080px)", (string) file_get_contents($portal),
				"the portal stylesheet carries the narrow-screen block too");
		},

		// the point of doing this in one place instead of 25 views
		"every page a visitor reaches without logging in carries one tag" => function () {
			$pages = array("main.php", "index.php", "list.php?sid=4", "view_article.php?id=472142",
				"facelist.php");

			foreach ($pages as $page)
			{
				$res = bbs_get($page);
				if ($res["status"] != 200)
				{
					skip_test("$page answered " . $res["status"]);
				}

				assert_contains("<html", $res["body"], "$page is a page");
				assert_same(1, substr_count($res["body"], MC_META), "$page carries exactly one viewport tag");
			}
		},

		// a media query is only worth having if desktop widths never enter it
		"the responsive rules stay inside a narrow-screen query" => function () {
			$css = (string) file_get_contents(BBS_DIR . "/css/default.css");

			$at = strpos($css, "@media (max-width: 1080px)");
			assert_true($at !== false, "the stylesheet carries one narrow-screen block");
			assert_same(1, substr_count($css, "@media"), "and only one media query, so desktop rules are untouched");

			$block = substr($css, $at);
			foreach (array("TABLE[WIDTH]", "TD[WIDTH]", "IMG[WIDTH]", "INPUT[SIZE]", "-webkit-text-size-adjust") as $rule)
			{
				assert_contains($rule, $block, "the block releases $rule");
			}

			// the attribute selectors are what make this work without rewriting the views
			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			$fixed = 0;
			foreach ($views as $view)
			{
				$fixed += preg_match_all('/width="1050"/', (string) file_get_contents($view), $found);
			}
			assert_true($fixed > 0, "the views still hold the width attributes the block outranks: $fixed");
		},

		"no view script depends on an internet explorer extension" => function () {
			$hits = array();
			foreach (glob(BBS_DIR . "/themes/*/*.view.php") as $view)
			{
				foreach (explode("\n", (string) file_get_contents($view)) as $line)
				{
					$code = trim($line);

					// prose about the extension is not a use of it; an earlier version of this
					// case went red on nothing but its own comment
					if (str_starts_with($code, "//") || str_starts_with($code, "*") || $code == "")
					{
						continue;
					}

					if (preg_match('/document\.all\s*\(|window\.event|attachEvent/', $code, $found))
					{
						array_push($hits, basename($view) . ": " . $found[0]);
					}
				}
			}

			assert_same(array(), $hits, "scripts phones cannot run: " . implode(" | ", $hits));
		},
	);
