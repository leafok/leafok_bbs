<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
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

	// read-only: the topics that still have a live attachment, newest first. The article a file is
	// attached to can be the reply, so the topic id is taken the way view_article.php reads it
	function mobile_attachment_candidates() : array
	{
		$code = 'chdir(' . var_export(BBS_DIR, true) . '); ' .
			'require ' . var_export(BBS_ROOT . "/lib/db_open.inc.php", true) . '; ' .
			'$rs = mysqli_query($db_conn, "SELECT DISTINCT IF(bbs.TID = 0, bbs.AID, bbs.TID) AS tid FROM upload_file ' .
			'INNER JOIN bbs ON bbs.AID = upload_file.ref_AID WHERE upload_file.deleted = 0 AND upload_file.check ' .
			'ORDER BY tid DESC LIMIT 10"); ' .
			'if ($rs == false) { echo "NONE"; } ' .
			'$ids = array(); while ($rs && ($row = mysqli_fetch_row($rs))) { array_push($ids, intval($row[0])); } ' .
			'echo implode(",", $ids);';

		$probe = array();
		exec(escapeshellarg(PHP_BINARY) . " -r " . escapeshellarg($code) . " 2>/dev/null", $probe);

		return array_values(array_filter(explode(",", trim(implode("", $probe))), "ctype_digit"));
	}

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

			// a client that does not name html in its Accept gets the document, which is what a feed
			// reader or a script reads - and the test client sends no Accept, so this is the shape it
			// sees. Asserted rather than skipped: an xml answer turning into a page is the failure this
			// line exists for, and a skip would hide it.
			$feed = bbs_get($article . "&tn=xml");
			assert_same("<?xml", substr($feed["body"], 0, 5), "the xml theme still emits the document");
			assert_same("text/xml", substr((string) ($feed["headers"]["content-type"] ?? ""), 0, 8),
				"and calls it xml");
			assert_not_contains("<!DOCTYPE", $feed["body"], "and no doctype is mixed into it");
			assert_contains("xml-stylesheet", $feed["body"],
				"and the stylesheet instruction stays for a client that can run it itself");

			// the instruction's pseudo attributes are quoted the way the XML specification requires
			// (the same rule the declaration above follows), and version is not one of them - the only
			// ones xml-stylesheet defines are type, href, title, media and charset. The version check
			// comes first so that it is the message an added version produces, rather than the quote
			// count that added quotes would trip.
			$pi = array();
			assert_true(preg_match('/<\?xml-stylesheet (.*?)\?>/', $feed["body"], $pi) == 1,
				"the instruction is a processing instruction that closes itself");

			assert_true(!str_contains((string) $pi[1], "version"),
				"no version pseudo attribute, which the instruction does not define: " . $pi[1]);
			assert_same(0, substr_count((string) $pi[1], "'"),
				"and nothing single quoted: " . $pi[1]);
			assert_true(preg_match('/^type="text\/xsl" href="[^"]+"$/', (string) $pi[1]) == 1,
				"the instruction is exactly type and href, each double quoted: " . $pi[1]);

			// a browser gets the same document already transformed server side: Chrome 158 stopped
			// applying XSLT in November 2026, so the instruction above reaches nothing there but raw
			// tags and its own warning line
			$styled = bbs_get($article . "&tn=xml",
				array("Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8"));
			assert_same("text/html", substr((string) ($styled["headers"]["content-type"] ?? ""), 0, 9),
				"a browser asking for the xml theme is answered with html");
			assert_contains("<!DOCTYPE html>", substr($styled["body"], 0, 20),
				"and the page fixes still run over the transformed document");
			assert_not_contains("xml-stylesheet", $styled["body"],
				"and the instruction is gone with the client that cannot use it");

			// raw=1 is the way back to the document from a browser, so the negotiation is a choice and
			// not a dead end for anything that wants the xml anyway
			$raw = bbs_get($article . "&tn=xml&raw=1",
				array("Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8"));
			assert_same("<?xml", substr($raw["body"], 0, 5), "and raw=1 still asks for the document");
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
			assert_same('<span class="s4">桌面版</span> | <span class="s4">移动版</span> | <span class="s4">H5 版</span>',
				theme_switch_links(), "with no safe url all three names are text, still styled");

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

		// the mobile theme still borrows the desktop search view, whose rows are the five column
		// grid, so the sheet is the only place that grid can become two lines: the title keeps the
		// first, the rest share the second
		"the mobile sheet lays a list row out on two lines" => function () {
			$css = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");

			$rule = function (string $selector) use ($css) : string {
				$at = strpos($css, $selector);
				if ($at === false)
				{
					return "";
				}

				$open = strpos($css, "{", $at);
				$close = $open === false ? false : strpos($css, "}", $open);

				// the selector comes back with the rule: a group of selectors is one rule, and which
				// cells it covers is part of what is being asserted
				return ($open === false || $close === false) ? "" : substr($css, $at, $close + 1 - $at);
			};

			$row = $rule('TABLE[COLS="5"] TR');
			assert_contains("DISPLAY: block", $row, "a row is a block, so its cells are lines not columns");
			// the view sets height="30" on the row, which would clip a two line row to one
			assert_contains("HEIGHT: auto !important", $row, "and the fixed row height is released");

			$cell = $rule('TABLE[COLS="5"] TD');
			assert_contains("DISPLAY: block", $cell, "a cell is a block too, with its column width dropped");
			assert_contains("WIDTH: auto !important", $cell, "which is what frees the title from 39%");

			$icon = $rule('TABLE[COLS="5"] TD:nth-child(1)');
			assert_contains("FLOAT: left", $icon, "the status icon floats, so the title starts beside it");

			$meta = $rule('TABLE[COLS="5"] TD:nth-child(3)');
			assert_contains("TD:nth-child(4)", $meta, "author, counts and last update are one rule");
			assert_contains("TD:nth-child(5)", $meta, "and share the second line");
			assert_contains("DISPLAY: inline-block", $meta, "as inline blocks, so they sit side by side");
			assert_contains("WHITE-SPACE: nowrap", $meta, "and a timestamp stays on its own line");

			// the header labels the columns and has to stay on one line: it shares the specificity of
			// the float rule, so what makes it win is coming after it in the file
			$head = $rule('TABLE[COLS="5"] TD.title');
			assert_contains("FLOAT: none !important", $head, "the header row is not floated");
			assert_true(strpos($css, 'TABLE[COLS="5"] TD.title') > strpos($css, 'TABLE[COLS="5"] TD:nth-child(1)'),
				"and it is written after the float rule, which is the only reason it wins");

			// a title that used to wrap over two lines now fits one, so the anchor itself has to carry
			// the tap height - but as an inline block, because the status letters are printed after it
			// in the same cell and a block anchor would push them onto a third line
			$link = $rule('TABLE[COLS="5"] A.s0');
			assert_contains("PADDING: 6px", $link, "the list anchor is padded, so a one line title is still a target");
			assert_contains("DISPLAY: inline-block", $link, "and stays inline, keeping the status letters on its line");
			assert_true(!str_contains($link, "DISPLAY: block"), "a block anchor would split the row into three lines");
		},

		// the phone list is its own view, built out of the elements rather than the desktop grid: a
		// header of three controls, one article per row in two lines, a footer of three lines
		"the mobile list view is header, articles and footer" => function () {
			$list = bbs_get("main.php");
			$found = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $list["body"], $found))
			{
				skip_test("main.php lists no section for an anonymous visitor");
			}

			$sid = $found[1];
			$res = bbs_get("list.php?sid=" . $sid . "&theme=mobile");
			$body = $res["body"];

			// this assertion comes before the empty section skip on purpose: a section with nothing in
			// it is a skip, but a phone list answered from the borrowed grid is the bug this case is
			// here for, and it would go unreported if the count of rows came first
			assert_same(0, substr_count($body, 'cols="5"'),
				"the mobile list key resolved to the phone view, not to the desktop grid");

			// and the same reasoning: only a page that really came from this view is allowed to be
			// judged for having no articles, so that an error page or an older compiled copy of the
			// view cannot be read as an empty section and skipped
			assert_contains('<header class="m_head">', $body, "the phone view answered this request");
			assert_contains('<main class="m_list">', $body, "with its own list container");

			$rows = substr_count($body, '<article class="m_art">');
			if ($rows == 0)
			{
				skip_test("the section listed no article for an anonymous visitor");
			}

			assert_same($rows, substr_count($body, '<h2 class="m_art_title">'),
				"every article has the line its title lives on: $rows rows");
			assert_same($rows, substr_count($body, '<p class="m_art_by">'),
				"and the line its author and posting time share");
			assert_same($rows, substr_count($body, "<time datetime=\""),
				"and the posting time is a time element, not a formatted string");

			// the desktop marks a locked or digest thread with a letter after the title; on the phone
			// the icon is that mark, and the letters were asked for gone
			assert_same(0, substr_count($body, 'class="m_flag"'),
				"and no row carries the desktop's status letters");

			// the icon is a mark as well: it used to open the xml rendering of the topic, which no
			// browser styles into a page any more
			assert_same(0, substr_count($body, "tn=xml"), "the row icons carry no link");
			assert_same($rows, substr_count($body, '<img class="m_art_xml"'),
				"and every row shows its state as an image: $rows rows");

			// the size the icon keeps is the one its attributes ask for. A width in the rule does not
			// reserve room for an image, it scales it - which is how the mark grew once the anchor
			// that used to carry the width was taken away
			$sheet = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");
			$icon_rule = array();
			$styled = preg_match('/IMG\.m_art_xml\s*\{([^}]*)\}/', $sheet, $icon_rule);

			assert_same(1, $styled, "the sheet still styles the row icon");
			assert_contains("FLOAT: left", (string) $icon_rule[1], "it still floats beside the title");
			assert_true(!preg_match('/\bWIDTH:\s*[0-9]/i', (string) $icon_rule[1]),
				"and it is given no width to be scaled to: " . trim((string) $icon_rule[1]));

			// the three header controls, each one native, and each one a control the page can be
			// asked with: section, page, topics only or replies too
			assert_true(preg_match('/<select name="sid"[^>]*onchange="this\.form\.submit\(\)"/', $body) == 1,
				"the section picker is a select that submits its own form");

			// the picker is named by the link back to the home page rather than by the word 版块, which
			// is what gave a phone reader a way out of a section they had followed a link into
			assert_true(preg_match('/<a class="m_label" href="main\.php\?sid=\d+">/', $body) == 1,
				"the picker is labelled by the link back to the home page");
			assert_true(str_contains((string) substr($body, 0, (int) strpos($body, "</nav>")), "main.php?sid="),
				"and it sits in the header row, not in the footer");

			// the shared option list marks nothing, because the desktop marks the current section
			// with a script after load; a form submitted without a marked option sends whichever line
			// the picker is showing, which is not the section being read
			assert_true(preg_match('/<option value="' . $sid . '" selected>/', $body) == 1,
				"and the section being read is the one marked selected: sid $sid");

			assert_true(preg_match('/<input type="checkbox" name="reply" value="1"[^>]*onchange=/', $body) == 1,
				"the mode switch is a checkbox named reply, so unchecked simply sends nothing");

			// the page is walked with two arrows, not typed: a number field and its button cost the
			// header a second line and ask for a digit nobody wants to enter on a phone
			assert_same(0, substr_count($body, 'type="number"'), "no page field is offered for typing");
			assert_same(0, substr_count($body, "<button"), "and nothing to submit it with");

			// paging is a pair of links rather than a script: the list has to be walkable before
			// anything runs, and a link carries the whole state in its own href. Which end is a link
			// and which is text depends on where in the section this page sits, so the count of pages
			// is read from the page itself instead of assumed about the section.
			$pages = array();
			assert_true(preg_match('/class="m_pages">.*?(\d+)\/(\d+).*?\/p>/s', $body, $pages) == 1,
				"the page row says which page of how many this is");

			$at_first = intval($pages[1]) <= 1;
			$at_last = intval($pages[1]) >= intval($pages[2]);

			assert_same($at_first ? 0 : 1, substr_count($body, 'rel="prev"'),
				"the previous page is a link exactly when there is one before this");
			assert_same($at_last ? 0 : 1, substr_count($body, 'rel="next"'),
				"and the next page is a link exactly when there is one after");

			if (!$at_last)
			{
				assert_true(preg_match('/rel="next" href="list\.php\?[^"]*page=\d+[^"]*"/', $body) == 1,
					"and that link carries a page number in its url");
			}

			assert_same(0, substr_count($body, "<script"),
				"the page ships no script at all - the controls above are the whole interface");

			// list.php reads each of these from the query, so a control that changes one must not
			// reset the others; sid and reply are the controls themselves, so they appear once
			foreach (array("ex", "use_nick", "sort", "rpp", "page") as $field)
			{
				assert_true(preg_match('/type="hidden" name="' . $field . '" value="[^"]*"/', $body) == 1,
					"the form carries $field through");
			}

			assert_same(1, substr_count($body, 'name="sid"'), "sid is asked for by exactly one control");
			assert_same(1, substr_count($body, 'name="reply"'), "and reply by exactly one control");

			// the shared option list was built for a picker the desktop guards with a script: its
			// class rows carry a negative value and its hint row carries zero. Submitting one is not a
			// switch at all - sid=0 answers the json envelope 版块不存在 and sid=-14 is refused the
			// listing and bounced to the login page - so the phone marks them unchoosable rather than
			// trusting a handler to refuse them
			preg_match_all('/<option value="(-?\d+)"([^>]*)>/', $body, $options);

			$open = array();
			$pickable = 0;

			foreach ($options[1] as $i => $value)
			{
				if (strpos($options[2][$i], "disabled") !== false)
				{
					continue;
				}

				if (intval($value) <= 0)
				{
					array_push($open, $value);
				}
				else
				{
					$pickable++;
				}
			}

			assert_same(array(), $open,
				"no separator row is left submittable: " . implode(",", $open));
			assert_true($pickable >= 1, "and the sections themselves are still pickable: $pickable of them");

			// the footer the phone page promises: which layout is in use, who owns the software, and
			// what the request cost
			foreach (array('class="m_switch"', 'class="m_copy"', 'class="m_cost"') as $line)
			{
				assert_contains($line, $body, "the footer has the $line line");
			}

			assert_true(strpos($body, 'class="m_switch"') > strpos($body, '<article'),
				"and they come after the list, where a footer belongs");
			assert_contains("theme=", substr($body, (int) strpos($body, 'class="m_switch"')),
				"the version switch offers the other layout from this same page");

			// the desktop view is what every other theme borrows, and it has to stay the grid
			$desk = bbs_get("list.php?sid=" . $sid);
			assert_contains('cols="5"', $desk["body"], "the desktop list is still the five column grid");
			assert_same(0, substr_count($desk["body"], '<article class="m_art">'),
				"and the phone markup does not leak into it");
		},

		// the phone article page is a column of cards: the same number of them as the desktop renders
		// for the same request, each in three parts, with the way back above and the way to the next
		// page of replies below
		"the mobile article view renders the topic as cards" => function () {
			// the fixture is chosen by property, not by what happens to be first in a list: a topic
			// with five replies is six articles, which is more than one page at five per page, so the
			// paging assertions below always run instead of quietly disabling themselves on an
			// unanswered post. The candidates come from what this deployment lists for an anonymous
			// visitor - the desktop list prints the reply count of every row - rather than from the
			// database, because the newest heavily answered topics are not necessarily readable
			// without logging in, and guessing that in sql is not the same as asking the page.
			$aid = "";

			$sections = array();
			preg_match_all('/list\.php\?sid=(\d+)/', bbs_get("main.php")["body"], $sections);

			foreach (array_unique($sections[1]) as $sid)
			{
				$rows = explode('<tr height="30">', bbs_get("list.php?sid=" . $sid . "&theme=default")["body"]);

				foreach ($rows as $row)
				{
					$link = array();

					if (preg_match('/view_article\.php\?id=(\d+)/', $row, $link) != 1)
					{
						continue;
					}

					$count = array();

					if (preg_match('/class="favor">\s*(\d+)\s*\//', $row, $count) != 1 || intval($count[1]) < 5)
					{
						continue;
					}

					$aid = $link[1];
					break;
				}

				if ($aid != "")
				{
					break;
				}
			}

			if ($aid == "")
			{
				skip_test("no section lists a topic with five replies to an anonymous visitor");
			}

			$article = "view_article.php?id=" . $aid . "&rpp=5";

			$card = bbs_get($article . "&theme=mobile");
			assert_same(200, $card["status"], "the phone article page answers for topic $aid");

			$body = $card["body"];

			assert_contains('<header class="a_head">', $body, "the phone article view answered");
			assert_same(0, substr_count($body, 'class="content_normal"'),
				"and it is not the desktop table wearing the phone stylesheet");

			$cards = substr_count($body, '<article class="a_art');
			assert_true($cards >= 2, "this page carries more than one card, so the counts below are not " .
				"one card agreeing with itself: $cards");

			assert_same($cards, substr_count($body, 'class="a_who"'),
				"every card has the part naming its author: $cards cards");
			assert_same($cards, substr_count($body, 'class="a_title"'),
				"the part carrying its title and time");
			assert_same($cards, substr_count($body, 'class="a_body"'),
				"and the part carrying its text");
			assert_same($cards, substr_count($body, "<time datetime=\""),
				"the time is a time element in every card");
			assert_same($cards, substr_count($body, 'class="a_level"'),
				"and the level is printed in every card");

			// the header is the way back and the way to the neighbours, on the desktop's own targets
			assert_true(preg_match('/<a class="s2" href="list\.php\?sid=\d+&amp;ex=\d+">/', $body) == 1,
				"the header links back to the section list it came from");

			$nav = array();

			// lazy, because the paging links further down the page carry this very topic's id: a
			// greedy match would read them as part of the neighbour line and report a link to itself
			preg_match('/<p class="a_nav">.*?<\/p>/s', $body, $nav);

			// the neighbours are the point of the line: it must not offer this topic back, and it must
			// not offer id=0, which is what an absent neighbour looks like if the guard is dropped
			assert_same(0, substr_count((string) $nav[0], 'view_article.php?id=' . $aid),
				"and it never links back to this very topic");
			assert_same(0, substr_count((string) $nav[0], 'view_article.php?id=0'),
				"and it prints no link for a neighbour that does not exist");

			// that check cannot bite on a topic with neighbours on both sides, so the two edges are
			// asked as well. The newest topic of the section has no next one - the first row of a list
			// sorted by posting time is that topic, and it is anonymous by construction because the
			// list is what an anonymous visitor was shown.
			$links = array();
			preg_match_all('/view_article\.php\?id=(\d+)/',
				bbs_get("list.php?sid=" . $sid . "&theme=default&sort=topic&rpp=5")["body"], $links);

			if (count($links[1]) > 0)
			{
				$edge = bbs_get("view_article.php?id=" . $links[1][0] . "&theme=mobile");
				$edge_nav = array();
				preg_match('/<p class="a_nav">.*?<\/p>/s', $edge["body"], $edge_nav);

				assert_same(0, substr_count((string) $edge_nav[0], 'view_article.php?id=0'),
					"the newest topic of the section is offered no link to a next that is not there");
			}

			// the other side is asked where the property guarantees it: the oldest topic an anonymous
			// visitor may read has no smaller readable one in its section, so a dropped guard would
			// print id=0 on it. The candidates come from the database in ascending order and are
			// asked, because the forum's oldest post is in a section that is not open to guests.
			$oldest_probe = array();
			exec(escapeshellarg(PHP_BINARY) . " -r " . escapeshellarg(
				'chdir(' . var_export(BBS_DIR, true) . '); ' .
				'require ' . var_export(BBS_ROOT . "/lib/db_open.inc.php", true) . '; ' .
				'$rs = mysqli_query($db_conn, "SELECT AID FROM bbs WHERE TID = 0 AND visible ORDER BY AID ASC LIMIT 25"); ' .
				'$ids = array(); while ($rs && ($row = mysqli_fetch_row($rs))) { array_push($ids, intval($row[0])); } ' .
				'echo implode(",", $ids);') . " 2>/dev/null", $oldest_probe);

			$oldest_ids = array_filter(explode(",", trim(implode("", $oldest_probe))), "ctype_digit");
			$oldest = "";

			foreach ($oldest_ids as $candidate)
			{
				$try = bbs_get("view_article.php?id=" . $candidate . "&theme=mobile");

				if ($try["status"] == 200 && str_contains($try["body"], '<p class="a_nav">'))
				{
					$oldest = $candidate;
					break;
				}
			}

			if ($oldest == "")
			{
				skip_test("none of the " . count($oldest_ids) . " oldest visible topics answers an anonymous visitor");
			}

			$edge = bbs_get("view_article.php?id=" . $oldest . "&theme=mobile");
			$edge_nav = array();
			preg_match('/<p class="a_nav">.*?<\/p>/s', $edge["body"], $edge_nav);

			assert_same(0, substr_count((string) $edge_nav[0], 'view_article.php?id=0'),
				"the oldest topic an anonymous visitor may read (id $oldest) is offered no link to a previous that is not there");

			// the footer walks the replies: the same two arrows the list header uses, over the state
			// this page was asked with
			$pages = array();
			assert_true(preg_match('/class="a_pages">.*?(\d+)\/(\d+).*?<\/nav>/s', $body, $pages) == 1,
				"the footer says which page of replies this is");

			// the fixture was chosen so that this holds; asserted, because every arrow check below
			// turns itself off on a single page topic
			assert_true(intval($pages[2]) >= 2,
				"and the topic has more than one page of replies, so the arrows are exercised: " .
				$pages[1] . "/" . $pages[2]);

			$at_first = intval($pages[1]) <= 1;
			$at_last = intval($pages[1]) >= intval($pages[2]);

			// the topic neighbours use the same rel names, so a step is counted by the page parameter
			// only its own link carries
			$steps = array();
			preg_match_all('/rel="prev" href="view_article\.php\?[^"]*page=\d+/', $body, $steps);
			assert_same($at_first ? 0 : 1, count($steps[0]),
				"a step back is a link exactly when there is a page before");

			preg_match_all('/rel="next" href="view_article\.php\?[^"]*page=\d+/', $body, $steps);
			assert_same($at_last ? 0 : 1, count($steps[0]),
				"and a step forward likewise");

			assert_true(preg_match('/rel="next" href="view_article\.php\?[^"]*rpp=5[^"]*page=\d+/', $body) == 1 ||
				$at_last, "the step forward keeps the page size and carries the page number");

			assert_same(0, substr_count($body, "onclick="), "and no step on the page needs a script");

			assert_same(0, substr_count($body, "<script"),
				"and the page needs no script to be walked");

			// under the steps comes the theme footer, the same one the list page ends with
			assert_contains('<footer class="m_foot">', $body, "the article page ends with the phone footer");
			assert_true(strpos($body, 'class="a_pages"') < strpos($body, '<footer class="m_foot">'),
				"and the steps come above it, not after it");

			foreach (array('class="m_switch"', 'class="m_copy"', 'class="m_cost"') as $line)
			{
				assert_contains($line, $body, "the phone footer carries the $line line on this page too");
			}

			assert_contains("theme=default", substr($body, (int) strpos($body, 'class="m_switch"')),
				"and offers the other layout from this topic");
			assert_same(0, substr_count($body, '<p align="center">'),
				"the shared footer is not printed alongside it");

			// the text is preformatted: LML leaves the author's line breaks in the string and a div
			// collapses them, which is how every paragraph ran together. The desktop prints the same
			// string in a pre, and the sheet's PRE rule is what keeps that pre wrapping inside the
			// column instead of widening the page
			assert_same($cards, substr_count($body, '<pre class="a_text">'),
				"every card prints its text in a pre: $cards cards");
			assert_contains('<div class="a_body"><pre class="a_text">', $body,
				"the text part opens with the pre");

			// the attachments belong after the text, inside the same part - which no assertion can
			// prove on a topic that has none. The topic that has one is picked from the desktop page,
			// not from the phone page: the phone page is the thing under test, and a view that dropped
			// its attachments would otherwise simply report that no topic has any
			$with_atta = "";

			foreach (mobile_attachment_candidates() as $candidate)
			{
				$try = bbs_get("view_article.php?id=" . $candidate . "&rpp=20&theme=default");

				if ($try["status"] == 200 && str_contains($try["body"], 'id="attachment_'))
				{
					$with_atta = $candidate;
					break;
				}
			}

			// an attachment belongs to one article of the topic, and any of them can be the one that
			// has it - the topic or one of its replies - so every card is walked and compared with what
			// the desktop shows for the same topic. Reading only the first card is what failed on a
			// production topic whose file sits on a reply.
			$card_files = function (string $page) : array {
				$cards = array();
				preg_match_all('/<article class="a_art.*?<\/article>/s', $page, $cards);

				$counts = array();

				foreach ($cards[0] as $card)
				{
					// one <p class="a_atta"> per file; the inline preview is a_atta_img and is not a
					// file line of its own
					array_push($counts, substr_count($card, 'class="a_atta"'));
				}

				return $counts;
			};

			// the walk is checked before it is trusted: a page whose second card holds the file has to
			// read as [0, 1], not as the single clean card the first-card version reported
			assert_same(array(0, 1), $card_files(
				'<article class="a_art"><div class="a_body"><pre class="a_text">a</pre></div></article>' .
				'<article class="a_art"><div class="a_body"><pre class="a_text">b</pre>' .
				'<p class="a_atta">f</p></div></article>'),
				"the card walk finds a file on a later card, not only on the first");

			if ($with_atta != "")
			{
				$desk_page = bbs_get("view_article.php?id=" . $with_atta . "&rpp=20&theme=default")["body"];
				$mobile_page = bbs_get("view_article.php?id=" . $with_atta . "&rpp=20&theme=mobile")["body"];

				$desk_files = array();
				preg_match_all('/id="attachment_(\d+)"/', $desk_page, $desk_files);
				$expected = count(array_unique($desk_files[1]));

				$counts = $card_files($mobile_page);

				assert_same($expected, array_sum($counts),
					"the desktop shows $expected attachment(s) for topic $with_atta and the phone shows " .
					"the same number wherever they sit: [" . implode(",", $counts) . "]");

				$card_blocks = array();
				preg_match_all('/<article class="a_art.*?<\/article>/s', $mobile_page, $card_blocks);

				foreach ($card_blocks[0] as $i => $card)
				{
					if (substr_count($card, 'class="a_atta"') == 0)
					{
						continue;
					}

					assert_true(strpos($card, '<pre class="a_text">') < strpos($card, 'class="a_atta"'),
						"card " . ($i + 1) . " of topic $with_atta prints its text before its files");

					// and the file has to be reachable from the card at all - the desktop reaches it
					// only through the download link it prints beside the name
					assert_contains('href="dl_file.php?aid=', $card,
						"card " . ($i + 1) . " of topic $with_atta offers the file as a download");
				}
			}
			else
			{
				assert_same(0, substr_count($body, 'class="a_atta"'),
					"no listed topic offered an attachment to check the order against");
			}

			$sheet = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");
			$pre = array();
			preg_match('/\nPRE\s*\{([^}]*)\}/', $sheet, $pre);
			assert_contains("WHITE-SPACE: pre-wrap", (string) $pre[1],
				"and the sheet keeps the newlines without letting a long line out of the column");

			// the desktop page is what every other theme borrows; it is fetched here because the next
			// claim is about the same text through two renderings
			$desk = bbs_get($article . "&theme=default");

			$line_breaks = function (string $page) : int {
				$blocks = array();
				preg_match_all('/<pre[^>]*>(.*?)<\/pre>/s', $page, $blocks);

				$with = 0;

				foreach ($blocks[1] as $text)
				{
					if (str_contains($text, "\n"))
					{
						$with++;
					}
				}

				return $with;
			};

			// compared with the desktop rather than required to be positive: whether any author of this
			// topic used a line break at all is the deployment's data, but the two renderings must
			// agree about it, and a div that collapsed the breaks would not
			$phone_broken = $line_breaks($body);
			$desk_broken = $line_breaks($desk["body"]);

			assert_same($desk_broken, $phone_broken,
				"the same number of cards carry line breaks on the phone as on the desktop " .
				"($phone_broken of $cards cards)");

			assert_same($cards, substr_count($desk["body"], 'class="content_normal"'),
				"the phone shows the same number of articles as the desktop for this request");
			assert_true(substr_count($desk["body"], "<script") > 0,
				"and the desktop page keeps the scripts the phone page does without");
		},

		// the layout a visitor picked is a preference about how the site is shown, not part of the
		// login: logging out destroys the session, and a reader who had to ask for the other layout on
		// a device that would not have guessed it must not be put back by that
		"the layout choice outlives the session it was made in" => function () {
			$desktop_ua = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36";

			$chosen = bbs_get("main.php?theme=mobile", array("User-Agent: " . $desktop_ua));
			$cookie = (string) ($chosen["headers"]["set-cookie"] ?? "");

			assert_true(str_contains($cookie, "BBS_theme=mobile"),
				"picking the phone layout leaves a cookie behind: " . $cookie);

			$after = bbs_get("main.php", array("User-Agent: " . $desktop_ua, "Cookie: BBS_theme=mobile"));
			assert_contains('class="g_head"', $after["body"],
				"and the next request from the same desktop browser keeps the layout it chose");

			$fallback = bbs_get("main.php", array("User-Agent: " . $desktop_ua));
			assert_same(0, substr_count($fallback["body"], 'class="g_head"'),
				"without the cookie that browser is still given the desktop layout");

			// the value is a name, and a name that no theme answers to cannot be allowed to strand the
			// reader on a page with no views
			$bogus = bbs_get("main.php", array("User-Agent: " . $desktop_ua, "Cookie: BBS_theme=bogus"));
			assert_same(0, substr_count($bogus["body"], 'class="g_head"'),
				"a cookie naming no registered theme falls back to the desktop");
			assert_same(0, substr_count($bogus["body"], "Fatal error"),
				"and the page still renders rather than resolving to no view file");

			$refused = bbs_get("main.php?theme=bogus", array("User-Agent: " . $desktop_ua));
			assert_true(!str_contains((string) ($refused["headers"]["set-cookie"] ?? ""), "BBS_theme=bogus"),
				"and an unknown theme in the url is never stored: " .
				(string) ($refused["headers"]["set-cookie"] ?? ""));
		},

		// the footer is a theme file now: the views still include the one at bbs/foot.inc.php, which
		// hands over to the theme's copy when that theme carries one
		"the footer follows the theme that carries one" => function () {
			$foot = (string) file_get_contents(BBS_DIR . "/foot.inc.php");

			// the name is what a request can influence, so it is only ever looked up in the registry
			// before it is used as a directory
			assert_true(str_contains($foot, 'isset($BBS_theme_set[$BBS_theme_current])'),
				"the shared footer only accepts a registered theme name");
			assert_true(preg_match('/themes\/" \. \$BBS_theme_current \. "\/foot\.inc\.php/', $foot) == 1,
				"and the path is built from that name alone");

			foreach (array("mobile" => BBS_DIR . "/themes/mobile/foot.inc.php",
				"portal" => BBS_DIR . "/themes/portal/foot.inc.php") as $theme => $file)
			{
				assert_true(is_file($file), $theme . " carries a footer of its own");
			}

			assert_true(!is_file(BBS_DIR . "/themes/default/foot.inc.php"),
				"the default theme does not, so it keeps the shared one");

			$desk = bbs_get("main.php");
			assert_contains('<p align="center">', $desk["body"], "a desktop page gets the shared footer");
			assert_same(0, substr_count($desk["body"], 'class="m_foot"'), "and no phone footer leaks into it");

			$sections = array();
			preg_match('/list\.php\?sid=(\d+)/', $desk["body"], $sections);

			if (count($sections) < 2)
			{
				skip_test("main.php lists no section for an anonymous visitor");
			}

			$list = bbs_get("list.php?sid=" . $sections[1] . "&theme=mobile");
			assert_contains('<footer class="m_foot">', $list["body"], "a phone list page ends with the phone footer");
			assert_same(0, substr_count($list["body"], '<p align="center">'),
				"and does not print the shared footer as well");

			// a portal page that borrows a desktop view is still a portal page, and the split is what
			// makes its footer the portal's
			$portal = bbs_get("main.php?theme=portal");
			if (!str_contains($portal["body"], "<html"))
			{
				skip_test("main.php did not answer as a portal page");
			}

			assert_contains("All rights reserved", $portal["body"],
				"a borrowed view under the portal theme ends with the portal footer");
			assert_same(0, substr_count($portal["body"], '<p align="center">'),
				"and not with the shared one it used to print");
		},

		// the phone home page is one column in the order the desktop's three columns are read: who is
		// asking, what their account may do, the three lists, then the way into a section
		"the mobile home page is one column of blocks" => function () {
			$res = bbs_get("main.php?theme=mobile");
			$body = $res["body"];

			assert_contains('<header class="g_head">', $body, "the phone home view answered");
			assert_same(0, substr_count($body, 'cols="3"'), "and it is not the desktop's three column table");

			assert_same(0, substr_count($body, 'src=""'), "no heading is given an img with no source");

			// which headings carry the mark the desktop prints is fixed by the markup, not by what the
			// deployment happens to have: the notices never have one, the two post lists always do, and
			// an img with nothing to show is not silently harmless - an empty source or a missing file
			// both draw the browser's broken-image placeholder in the heading
			$expect_mark = array("g_status" => false, "g_onshelf" => false, "g_hotspots" => true,
				"g_latest" => true, "g_sections" => false);

			$blocks = array();
			preg_match_all('/<section class="(g_[a-z]+)">\s*<h2 class="g_block">([^<]*)(<img src="([^"]*)"[^>]*>)?/',
				$body, $blocks);

			assert_true(count($blocks[1]) >= 3, "the page printed blocks to judge: " . count($blocks[1]));

			$seen = array();

			foreach ($blocks[1] as $i => $name)
			{
				$has_mark = $blocks[3][$i] !== "";

				assert_true(isset($expect_mark[$name]), "the block $name is one this case knows about");

				if (isset($expect_mark[$name]))
				{
					assert_same($expect_mark[$name], $has_mark,
						"heading " . trim($blocks[2][$i]) . " (" . $name . ") mark expected " .
						($expect_mark[$name] ? "yes" : "no") . ", got " . ($has_mark ? "yes" : "no"));
				}

				if ($has_mark)
				{
					assert_true(is_file(BBS_DIR . "/" . $blocks[4][$i]),
						"the mark beside " . trim($blocks[2][$i]) . " is a file that exists: " . $blocks[4][$i]);
				}

				$seen[] = $name . ($has_mark ? "+" : "-");
			}

			assert_true(in_array("g_hotspots+", $seen, true) || in_array("g_latest+", $seen, true),
				"at least one of the two post lists was printed, so the marks were really looked at: " .
				implode(",", $seen));

			// an empty list hides its block, so the page alone cannot show what the notices heading
			// would have been given: the mapping is read off the view's own table as well, which is
			// where the desktop's difference (no mark for the notices) is actually decided
			$src = (string) file_get_contents(BBS_DIR . "/themes/mobile/main.view.php");
			$table = array();
			preg_match_all('/"(onshelf|hotspots|latest)" => array\("([^"]*)", "([^"]*)",/', $src, $table);

			assert_same(3, count($table[1]), "the view's block table was parsed, not lost: " . count($table[1]));

			$want = array("onshelf" => "", "hotspots" => "images/hotclosed.gif", "latest" => "images/new1.gif");

			foreach ($table[1] as $i => $name)
			{
				assert_same($want[$name], $table[3][$i],
					"the view gives the " . $name . " block the mark the desktop gives it");
			}

			// and the marks are not square (14x17 and 33x16 as served), so a size on the tag is a
			// distortion rather than a layout hint - the desktop asks for none
			assert_same(0, preg_match_all('/<h2 class="g_block">[^<]*<img [^>]*width=/', $body),
				"no mark is given a width to be squeezed into");
			// the parts, in order. The three lists are printed only when they have rows, so which of
			// them appear is the deployment's data; what is pinned is that whatever appears keeps this
			// order, that the four parts which never depend on data are all there, and that a printed
			// list block is never an empty one
			$order = array('<header class="g_head">', 'class="g_status"', 'class="g_onshelf"',
				'class="g_hotspots"', 'class="g_latest"', 'class="g_sections"', '<footer class="m_foot">');

			foreach (array('<header class="g_head">', 'class="g_status"', 'class="g_sections"',
				'<footer class="m_foot">') as $must)
			{
				assert_true(strpos($body, $must) !== false, "the home page carries the $must part");
			}

			$prev = -1;
			$printed = array();

			foreach ($order as $marker)
			{
				$pos = strpos($body, $marker);

				if ($pos === false)
				{
					continue;
				}

				array_push($printed, $marker);
				assert_true($pos > $prev, "the $marker part comes after the one before it in the column");
				$prev = $pos;
			}

			$lists = array();
			preg_match_all('/<section class="g_(onshelf|hotspots|latest)">.*?<\/section>/s', $body, $lists);

			foreach ($lists[0] as $i => $section)
			{
				assert_true(strpos($section, '<li class="g_item">') !== false,
					"the printed " . $lists[1][$i] . " block has at least one row");
			}

			assert_true(count($lists[1]) >= 1,
				"at least one of the three list blocks is printed, so the loop above had something to check: " . implode(",", $lists[1]));

			// the greeting is the desktop's logic for the same session: a way in for a guest, the name
			// and a way out for a reader. Compared against the desktop rather than allowed to be
			// either, because an assertion that accepts both forms cannot notice a swap.
			$desk = bbs_get("main.php?theme=default");

			$hello = array();
			preg_match('/<p class="g_hello">.*?<\/p>/s', $body, $hello);

			$desk_welcomed = str_contains($desk["body"], "欢迎回来");
			$phone_welcomed = str_contains((string) $hello[0], "欢迎回来");

			assert_same($desk_welcomed, $phone_welcomed, "the phone greets the reader as the desktop does");
			assert_same($desk_welcomed, !str_contains((string) $hello[0], 'href="index.php">登录'),
				"and offers the way out instead of the way in");
			assert_same($desk_welcomed ? 1 : 0, substr_count((string) $hello[0], 'href="logout.php"'),
				"the way out appears exactly when the name does");

			// the lists are the same rows the desktop shows, as list items rather than table rows, and
			// with no marquee: a phone has no width for a scrolling line and no hover to stop it
			assert_same(0, substr_count($body, "<marquee"), "nothing scrolls on the phone home page");

			$phone_ids = function (string $class) use ($body) : array {
				$block = array();

				// a block whose list is empty is not printed at all, so an absent section is an empty
				// set of ids rather than an undefined capture
				if (preg_match('/<section class="' . $class . '">(.*?)<\/section>/s', $body, $block) != 1)
				{
					return array();
				}

				$ids = array();
				preg_match_all('/view_article\.php\?id=(\d+)/', (string) $block[1], $ids);

				return $ids[1];
			};

			$desk_ids = function (string $from, string $until) use ($desk) : array {
				$start = strpos($desk["body"], $from);
				$ids = array();

				if ($start === false)
				{
					return $ids;
				}

				$next = ($until == "") ? false : strpos($desk["body"], $until, $start);
				$slice = ($next === false) ? substr($desk["body"], $start) : substr($desk["body"], $start, $next - $start);

				preg_match_all('/view_article\.php\?id=(\d+)/', $slice, $ids);

				return $ids[1];
			};

			// the block titles are used only to cut the desktop's middle column into its three blocks;
			// what is compared is which articles each side offers
			assert_same($desk_ids("本站热点", "最新发帖"), $phone_ids("g_hotspots"),
				"the phone shows the same hot posts as the desktop");
			assert_same($desk_ids("最新发帖", 'width="15%"'), $phone_ids("g_latest"),
				"and the same newest posts");
			assert_same(count($phone_ids("g_onshelf")),
				substr_count($desk["body"], "[20"), "and as many notices as the desktop put in its bar");

			assert_true(count($phone_ids("g_latest")) > 0,
				"the newest posts are not an empty block: " . count($phone_ids("g_latest")));

			// the sections are offered by a picker that submits itself. The row it shows is the hint
			// row rather than the section being read - marking the current section would leave that one
			// choice that fires no change, and a reader who wants the section this page is about would
			// tap it and stay where they are - and that shown row is itself unchoosable, so the reader
			// can never be left sitting on a value that names no section
			$block = array();
			preg_match('/<section class="g_sections">.*?<\/section>/s', $body, $block);

			assert_true(preg_match('/<form action="list\.php" method="get">/', (string) $block[0]) == 1,
				"the picker asks the section list");
			assert_true(preg_match('/<select name="sid" onchange="this\.form\.submit\(\)">/', (string) $block[0]) == 1,
				"and submits itself on a change");
			assert_true(str_contains((string) $block[0], '<option value="" disabled selected>'),
				"its default is the hint row, unchoosable and naming no section");

			$marked = array();
			preg_match_all('/<option value="([^"]*)"([^>]*)>/', (string) $block[0], $marked);

			$wrong = array();
			$defaults = 0;

			foreach ($marked[1] as $i => $value)
			{
				$attrs = $marked[2][$i];

				if ($value === "" || intval($value) <= 0)
				{
					// every row that names no section is out of reach, the shown default included: a
					// disabled option may still be the one a select displays, and a form that is
					// submitted while it shows sends no sid at all
					if (!str_contains($attrs, "disabled"))
					{
						array_push($wrong, "value \"" . $value . "\" names no section and is still choosable");
					}

					if (str_contains($attrs, "selected"))
					{
						$defaults++;
					}
				}
				else if (str_contains($attrs, "selected"))
				{
					array_push($wrong, "value " . $value . " is a section marked selected, which would make " .
						"it unenterable from this page");
				}
			}

			assert_same(array(), $wrong, implode("; ", $wrong));
			assert_same(1, $defaults, "exactly one row is shown as the default: $defaults");
			assert_true(count($marked[1]) >= 1, "the picker offers at least one section: " . count($marked[1]) . " rows");

			assert_same(0, substr_count($body, "<script"), "the page carries no script at all");

			$sid = array();
			assert_true(preg_match('/list\.php\?sid=(\d+)/', $desk["body"], $sid) == 1,
				"the desktop home page names a section to compare with");

			// the footer is the theme's, shared with the other phone pages
			assert_contains('class="m_switch"', $body, "the phone footer offers the other layout");
			assert_contains('class="m_cost"', $body, "and reports what the request cost");
		},

		// the login page is borrowed from the desktop, and its form is a table of 5/40/50/5 columns:
		// percentages resolve against a table that itself takes its width from what it holds, so the
		// page measured 841px wide in a 390px window - the overflow, and the reason the centring the
		// markup asks for had nothing left to centre. The sheet has to stack that table the way it
		// stacks the others, and then keep the stacking from turning the form into a column of empty
		// spacer lines or from letting a cell's own padding push it past the column again
		"the borrowed login page fits the phone column" => function () {
			$css = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");

			foreach (array('TABLE[COLS="2"] TBODY,TABLE[COLS="3"] TBODY,TABLE[COLS="4"] TBODY' => 'TABLE[COLS="4"],',
				'TABLE[COLS="2"] TR,TABLE[COLS="3"] TR,TABLE[COLS="4"] TR' => 'TABLE[COLS="4"] TR',
				'TABLE[COLS="2"] TD,TABLE[COLS="3"] TD,TABLE[COLS="4"] TD' => 'TABLE[COLS="4"] TD') as $selector => $needle)
			{
				assert_contains($needle, $css, "the login table is in the rule for " . $selector);
			}

			$cell = array();
			preg_match('/TABLE\[COLS="4"\] TD\s*\{([^}]*)\}/', $css, $cell);
			assert_contains("WIDTH: auto !important", (string) $cell[1],
				"its cells drop the percentage widths that made the table grow");

			$empty = array();
			preg_match('/TABLE\[COLS="4"\] TD:EMPTY\s*\{([^}]*)\}/', $css, $empty);
			assert_contains("DISPLAY: none", (string) $empty[1],
				"the spacer cells are dropped rather than stacked as blank lines");

			$t1 = array();
			preg_match('/TABLE\[COLS="4"\] TD\.t1\s*\{([^}]*)\}/', $css, $t1);
			assert_contains("DISPLAY: block", (string) $t1[1], "a label gets its own line above its field");
			assert_contains("TEXT-ALIGN: center", (string) $t1[1],
				"and the line is centred, which is what the desktop's align attributes on the cells asked for instead");
			assert_contains("MAX-WIDTH: 100%", (string) $t1[1],
				"and no cell can grow past the column to its contents' own width");
			assert_contains("BOX-SIZING: border-box", (string) $t1[1],
				"measured inside the cell padding the markup asks for, not on top of it");

			// the last rule for that selector is the one that decides: the sheet also names these rows
			// in the grouped stacking rule earlier in the file
			$row_align = array();
			preg_match_all('/TABLE\[COLS="4"\] TR\s*\{([^}]*)\}/', $css, $row_align);
			assert_contains("TEXT-ALIGN: center", (string) end($row_align[1]),
				"the rows centre their cells, so the button line lands on the middle too");

			$size = array();
			preg_match('/INPUT\[SIZE\]\s*\{([^}]*)\}/', $css, $size);
			assert_contains("MAX-WIDTH: 100%", (string) $size[1], "a sized input cannot outgrow the column");

			// the desktop hides the fields that are not asked for by collapsing their rows, and
			// collapse is a table-row value: a block row keeps the height and shows nothing, which is
			// how the login button ended up a screen below the password
			$collapsed = array();
			preg_match('/TABLE\[COLS="4"\] TR\[STYLE\*="collapse"\]\s*\{([^}]*)\}/', $css, $collapsed);
			assert_contains("DISPLAY: none", (string) $collapsed[1],
				"a collapsed row is taken out of the flow rather than left as blank space");

			// and the rule keys on the same word the entry script writes, so asking for those fields
			// brings the rows back
			$res = bbs_get("index.php?theme=mobile");
			assert_contains("visibility: collapse", $res["body"],
				"the served form does hide rows that way, so the rule has something to act on");

			$wanted = bbs_get("index.php?theme=mobile&ch_passwd=1&mfa=1");
			assert_contains('id="tr_password_1" style="visibility: visible;"', $wanted["body"],
				"and the fields are asked for in the same attribute the rule reads");
			assert_contains('id="tr_vn_str" style="visibility: visible;"', $wanted["body"],
				"the second factor likewise");

			// and the page is still the desktop's own form, not a phone rendering of it
			assert_contains('id="login_form"', $res["body"], "the borrowed login form is still served");
			assert_contains('<table cols="4"', $res["body"], "as the desktop markup, which is what these rules shape");
		},

		// the header is one line: the controls and the page row share it, so the list starts higher.
		// What decides that is the flex basis - a select sizes itself to its longest option, and an
		// auto basis lets that option claim the whole line and push the arrows below it
		"the mobile header keeps the page row on its line" => function () {
			$css = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");

			$rule = function (string $selector) use ($css) : string {
				$at = strpos($css, $selector);
				if ($at === false)
				{
					return "";
				}

				$open = strpos($css, "{", $at);
				$close = $open === false ? false : strpos($css, "}", $open);

				return ($open === false || $close === false) ? "" : substr($css, $at, $close + 1 - $at);
			};

			$nav = $rule("NAV.m_bar\n");
			assert_contains("DISPLAY: flex", $nav, "the header row is a flex line");

			$form = $rule("NAV.m_bar FORM");
			assert_contains("FLEX: 1 1 0", $form, "the form takes what the arrows leave, not what its options ask");
			assert_contains("MIN-WIDTH: 0", $form, "and may be squeezed below its content to keep them beside it");

			$pages = $rule("P.m_pages");
			assert_contains("MARGIN: 0", $pages, "the page row carries no top margin that would widen the gap it lost");
			assert_contains("FLEX: 0 0 auto", $pages, "and keeps its own width rather than being squeezed");

			$label = $rule("NAV.m_bar LABEL");
			assert_contains("FLEX: 0 1 auto", $label, "a label shrinks with the row but does not grow on its own");

			$section = $rule("NAV.m_bar LABEL.m_section");
			assert_contains("FLEX: 1 1 0", $section,
				"and the picker's label is the exception, written with the selector that outranks the rule above");
		},

		// the desktop pages get their width from the width="1050" attributes, and the mobile sheet
		// releases exactly those attributes - so it has to put a limit of its own back on, or the
		// phone layout fills whatever window it happens to be opened in
		"the mobile column keeps a phone measure" => function () {
			$css = (string) file_get_contents(BBS_DIR . "/themes/mobile/css/default.css");

			assert_true(preg_match('/^BODY\s*\{([^}]*)\}/mi', $css, $found) == 1,
				"the mobile sheet styles the body itself");

			$body = $found[1];
			assert_true(preg_match('/MAX-WIDTH:\s*(\d+)px/i', $body, $limit) == 1,
				"and caps it in pixels, which is the job the released attributes used to do");

			$cap = isset($limit[1]) ? intval($limit[1]) : 0;
			assert_true($cap >= 360 && $cap <= 720, "the cap is a phone measure, not a desktop one: $cap px");
			assert_contains("AUTO", $body, "and the column centers itself in a wider window");

			// the side inset belongs inside the cap: without border-box the column is 12px wider
			// than the number above says it is
			assert_true(preg_match('/BOX-SIZING:\s*border-box/i', $body) == 1,
				"and its own padding stays inside that number");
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
