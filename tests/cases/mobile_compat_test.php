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
			assert_same(1, substr_count($twice, "<!DOCTYPE"), "nor doctyped twice");
		},

		// without a doctype every one of these pages renders in quirks mode, where the box model
		// and the image baselines differ from what a phone assumes; the switch is measured, not
		// assumed, so the line has to arrive before the document and nowhere else
		"the doctype is added to documents and to nothing else" => function () {
			$page = "<html>\n<head>\n<meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n</head>\n</html>\n";
			$got = theme_page_filter($page);

			assert_same("<!DOCTYPE html>", substr($got, 0, 15), "the doctype is the first thing a page sends");
			assert_same(1, substr_count($got, "<!DOCTYPE"), "exactly once");
			assert_true(strpos($got, "<html") > 0, "and it precedes the root element");

			// a page that starts after a blank line, which is what a view's closing tag emits
			$leading = "\n\r\n<html><head><title>x</title></head></html>";
			assert_same("<!DOCTYPE html>", substr(theme_page_filter($leading), 0, 15),
				"leading whitespace before the root element does not hide it");

			// the feed text is built in two parts, because a question-mark close sequence would
			// end this php block even inside a comment
			$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\" ?" . ">\n" .
				"<?xml-stylesheet type='text/xsl' href='1.xsl' ?" . ">\n<Topic/>\n";

			assert_same($xml, theme_page_filter($xml),
				"the xml theme emits a feed, and a doctype there would break the transform");

			// the gate is about where the body starts, not whether the string appears: something
			// that merely carries a document later - a fragment, a debug line, a stored page with a
			// comment ahead of it - is not ours to rewrite
			$prefixed = "<!-- cached fragment --><html><head><title>x</title></head></html>";
			assert_same($prefixed, theme_page_filter($prefixed),
				"a body that does not begin as a document is left exactly as it was");

			// a view that declared its own doctype is still a page: it keeps its declaration and
			// still needs the viewport line, which an earlier version of the gate rejected
			$own = "<!DOCTYPE HTML PUBLIC \"-//W3C//DTD HTML 4.01//EN\">\n" .
				"<html>\n<head>\n<meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n</head>\n</html>\n";
			$got_own = theme_page_filter($own);

			assert_same(1, substr_count($got_own, "!DOCTYPE"), "its own doctype is not doubled");
			assert_same("<!DOCTYPE HTML PUBLIC", substr($got_own, 0, 21), "and it stays the first line");
			assert_same(1, substr_count($got_own, MC_META), "but the page still gains the viewport once");
		},

		"the served pages and feed are typed the right way round" => function () {
			$res = bbs_get("index.php");
			if (!str_contains($res["body"], "<html"))
			{
				skip_test("index.php did not answer as a page");
			}
			assert_same("<!DOCTYPE html>", substr($res["body"], 0, 15),
				"a served page begins with the doctype");

			// the article id comes from what this deployment lists, never from a fixed number:
			// an id that only exists on one box answers as json and would look like a failure
			$list = bbs_get("main.php");
			$found = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $list["body"], $found))
			{
				skip_test("main.php lists no section for an anonymous visitor");
			}

			$res = bbs_get("list.php?sid=" . $found[1]);
			if (!preg_match('/view_article\.php\?id=(\d+)/', $res["body"], $found))
			{
				skip_test("the section list links no article for an anonymous visitor");
			}

			$article = "view_article.php?id=" . $found[1];
			$res = bbs_get($article);
			if (!str_contains($res["body"], "<html"))
			{
				skip_test("$article is not rendered as a page for an anonymous visitor");
			}

			assert_same("<!DOCTYPE html>", substr($res["body"], 0, 15), "$article begins with the doctype");

			$feed = bbs_get($article . "&tn=xml");
			if (str_contains($feed["body"], "<html"))
			{
				skip_test("this deployment renders the xml theme as a page");
			}
			assert_same("<?xml", substr($feed["body"], 0, 5), "the xml theme still emits a feed");
			assert_not_contains("<!DOCTYPE", $feed["body"], "and no doctype is mixed into it");
		},

		// a page that captures its own output has to install the theme filter BEFORE the capture:
		// ob_get_clean() ends the innermost buffer by discarding it, and a discarded buffer never
		// runs its callback - which is how statistics.php served a page with neither doctype nor
		// viewport even though the generator loads the theme layer
		"capturing a page does not swallow the theme filter" => function () {
			$theme = var_export(BBS_DIR . "/theme.inc.php", true);
			$page = '"<html>\\n<head>\\n<meta http-equiv=\\"Content-Type\\" content=\\"text/html; charset=UTF-8\\">\\n</head>\\n</html>\\n"';

			$wrong = 'ob_start(); include ' . $theme . '; echo ' . $page . '; $b = ob_get_clean(); fwrite(STDOUT, substr($b, 0, 15));';
			$right = 'include ' . $theme . '; ob_start(); echo ' . $page . '; $b = theme_page_filter(ob_get_clean()); fwrite(STDOUT, substr($b, 0, 15));';

			foreach (array("wrong" => $wrong, "right" => $right) as $name => $code)
			{
				$out = array();
				exec(escapeshellarg(PHP_BINARY) . " -r " . escapeshellarg($code) . " 2>&1", $out);
				$head = implode("", $out);

				if ($name == "wrong")
				{
					// exec hands back lines, so compare what survives the split
					assert_true(str_starts_with($head, "<html>"),
						"capturing the buffer that carries the filter loses it (the bug this case guards): " . $head);
					assert_true(!str_contains($head, "DOCTYPE"), "and nothing is prepended in that order");
				}
				else
				{
					assert_true(str_starts_with($head, "<!DOCTYPE html>"),
						"filtering what was captured keeps it: " . $head);
				}
			}

			$src = (string) file_get_contents(BBS_DIR . "/statistics.php");
			$theme_at = strpos($src, 'require_once __DIR__ . "/theme.inc.php"');
			$capture_at = strpos($src, "ob_start();");
			// the capture begins inside this branch, so the layer has to be loaded before it: a
			// require placed within the branch would sit above ob_start() yet still be swallowed
			$branch_at = strpos($src, 'if ($buffer == false)');

			assert_true($theme_at !== false, "statistics.php loads the theme layer itself");
			assert_true($capture_at !== false && $branch_at !== false, "and it still captures the generator");
			assert_true($theme_at < $branch_at, "the layer is installed outside the capturing branch");
			assert_true($theme_at < $capture_at, "and therefore before the capture begins");
			assert_contains("= theme_page_filter(ob_get_clean())", $src,
				"and what it caches is the filtered page, not the raw capture");
		},

		// the switch links are built from a client-supplied url, so what they refuse is part of the
		// contract, not an implementation detail
		"a switch link keeps the page and refuses to leave the site" => function () {
			$saved_uri = $_SERVER["REQUEST_URI"] ?? null;
			$saved_session = $_SESSION ?? null;
			$_SESSION = array("BBS_theme_name" => "default");

			$cases = array(
				array("/bbs/list.php?sid=4", "mobile", "/bbs/list.php?sid=4&theme=mobile"),
				array("/bbs/list.php?sid=4&theme=mobile", "default", "/bbs/list.php?sid=4&theme=default"),
				array("/bbs/index.php", "mobile", "/bbs/index.php?theme=mobile"),
				array("/bbs/list.php?sid=4&page=2&dir=a%2F", "mobile", "/bbs/list.php?sid=4&page=2&dir=a%2F&theme=mobile"),
				array("/bbs/list.php?sid=4#bottom", "mobile", "/bbs/list.php?sid=4&theme=mobile#bottom"),
				// an already-encoded theme value survives, and a repeated parameter is folded
				array("/bbs/list.php?theme=x&theme=y", "mobile", "/bbs/list.php?theme=mobile"),
				// anything that is not a path here is refused rather than linked
				array("//evil.example/x", "mobile", ""),
				array("http://evil.example/x", "mobile", ""),
				array("", "mobile", ""),
			);

			foreach ($cases as $case)
			{
				$_SERVER["REQUEST_URI"] = $case[0];
				assert_same($case[2], theme_switch_href($case[1]), "from " . var_export($case[0], true));
			}

			$_SERVER["REQUEST_URI"] = "/bbs/list.php?sid=4";

			$_SESSION["BBS_theme_name"] = "default";
			$links = theme_switch_links();
			assert_true(str_contains($links, 'href="/bbs/list.php?sid=4&amp;theme=mobile"'),
				"the other layout is a link, and the ampersand is escaped: " . $links);
			assert_same(1, substr_count($links, "桌面版"), "the current one is named once");
			assert_true(!str_contains($links, '>桌面版</a>'), "and is not a link");
			assert_contains('<span class="s4">桌面版</span>', $links,
				"it carries the class of the links beside it, so it is styled like them");

			$_SESSION["BBS_theme_name"] = "mobile";
			assert_true(str_contains(theme_switch_links(), '>桌面版</a>'), "switching flips which one is a link");

			// a theme name the switch would offer but the registry does not carry must not be
			// turned into a dead link, so the guard above returning "" leaves plain text
			$_SERVER["REQUEST_URI"] = "//evil.example/x";
			$_SESSION["BBS_theme_name"] = "default";
			assert_same('<span class="s4">桌面版</span> | <span class="s4">移动版</span>',
				theme_switch_links(), "with no safe url both names are text, still styled");

			$_SERVER["REQUEST_URI"] = $saved_uri;
			$_SESSION = $saved_session;
		},

		// the footers are where a visitor looks for such a link, and they belong to different
		// repositories, so each is checked where it is served
		"the footers offer the switch" => function () {
			$res = bbs_get("main.php");
			if ($res["status"] != 200 || !str_contains($res["body"], "<html"))
			{
				skip_test("main.php did not answer as a page");
			}

			assert_contains("theme=mobile", $res["body"], "the forum footer offers the mobile layout");
			assert_true(!str_contains($res["body"], "theme=default"),
				"while the layout in use is named but not linked");

			// the way back only exists once the other layout is in use
			$res = bbs_get("main.php?theme=mobile");
			if ($res["status"] != 200 || !str_contains($res["body"], "<html"))
			{
				skip_test("main.php?theme=mobile did not answer as a page");
			}

			assert_contains("theme=default", $res["body"], "the mobile page footer offers the way back");
			assert_true(!str_contains($res["body"], 'theme=mobile"'), "and does not link the layout it uses");

			if (!is_file(BBS_ROOT . "/www/home.php"))
			{
				skip_test("the www submodule is not checked out here");
			}

			$root = dirname(BBS_TEST_BASE);
			$res = bbs_http($root . "/www/home.php?cache=0");
			if ($res === null || $res["status"] != 200)
			{
				skip_test("the portal page was not reachable");
			}

			assert_contains("theme=mobile", $res["body"], "the portal footer offers the switch too");
		},

		// the current choice is a span, and the sheets used to style only A.s4 - without the
		// matching rule it would sit in the footer unstyled
		"every sheet styles the current entry" => function () {
			$sheets = array(
				"forum" => BBS_DIR . "/css/default.css",
				"mobile" => BBS_DIR . "/themes/mobile/css/default.css",
				"portal" => BBS_DIR . "/themes/portal/css/default.css",
			);

			foreach ($sheets as $name => $path) {
				if (!is_file($path)) {
					continue; // a theme this checkout does not carry
				}

				$css = (string) file_get_contents($path);
				assert_true(preg_match("/SPAN\.s4\s*\{[^}]*COLOR:\s*#303030/si", $css) == 1,
					$name . " styles a span with the class the footer marks the current layout with");
			}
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

		// the point of doing this in one place instead of 25 views. Which pages answer 200, which
		// sections exist and which articles are readable anonymously belongs to the deployment,
		// so those are discovered here rather than copied from one database - an id that only
		// exists on the development box turns into a skip, not a failure
		"every page a visitor reaches without logging in carries one tag" => function () {
			$pages = array();

			$res = bbs_get("main.php");
			if ($res["status"] == 200 && str_contains($res["body"], "<html"))
			{
				$pages["main.php"] = $res["body"];

				$found = array();
				if (preg_match('/list\.php\?sid=(\d+)/', $res["body"], $found))
				{
					$list = "list.php?sid=" . $found[1];
					$res = bbs_get($list);
					if ($res["status"] == 200 && str_contains($res["body"], "<html"))
					{
						$pages[$list] = $res["body"];
					}
				}
			}

			foreach (array("index.php", "facelist.php") as $page)
			{
				$res = bbs_get($page);
				if ($res["status"] == 200 && str_contains($res["body"], "<html"))
				{
					$pages[$page] = $res["body"];
				}
			}

			if (!count($pages))
			{
				skip_test("no anonymous page of this deployment answered as html");
			}

			foreach ($pages as $page => $body)
			{
				assert_same(1, substr_count($body, MC_META), "$page carries exactly one viewport tag");
			}
		},

		// the article page is where the theme filter matters most (it is the busiest page), but
		// whether an anonymous reader may open one is a site configuration, not a code fact
		"a linked article carries the tag" => function () {
			$res = bbs_get("main.php");
			$found = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $res["body"], $found))
			{
				skip_test("main.php lists no section for an anonymous visitor");
			}

			$res = bbs_get("list.php?sid=" . $found[1]);
			if (!preg_match('/view_article\.php\?id=(\d+)/', $res["body"], $found))
			{
				skip_test("the section list links no article for an anonymous visitor");
			}

			$article = "view_article.php?id=" . $found[1];
			$res = bbs_get($article);

			// an unreadable article answers with the json envelope at 200, so the body decides
			if (!str_contains($res["body"], "<html"))
			{
				skip_test("$article is not rendered as a page for an anonymous visitor");
			}

			assert_same(1, substr_count($res["body"], MC_META), "$article carries exactly one viewport tag");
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

		// the landing pages live in another repository, so nothing in this tree's sources proves
		// they were updated; the served bytes do, and a checkout without the submodule skips
		"the portal pages served by this deployment are typed the same way" => function () {
			if (!is_file(BBS_ROOT . "/www/home.php"))
			{
				skip_test("the www submodule is not checked out here");
			}

			$root = dirname(BBS_TEST_BASE);
			foreach (array("/www/home.php?cache=0", "/www/excerption.php", "/www/about_us.php") as $page)
			{
				$res = bbs_http($root . $page);
				if ($res === null)
				{
					skip_test("no response from " . $root);
				}

				if ($res["status"] != 200)
				{
					skip_test($page . " answered " . $res["status"]);
				}

				assert_same("<!DOCTYPE html>", substr($res["body"], 0, 15), $page . " starts with the doctype");
				assert_same(1, substr_count($res["body"], MC_META), $page . " carries one viewport tag");
				assert_true(preg_match('#href="css/default[.]css\?v=[0-9]+"#', $res["body"]) == 1,
					$page . " links a stamped stylesheet");
			}
		},
	);
