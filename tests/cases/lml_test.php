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

	// lml.inc.php initializes its tag tables at include scope, so it has to be
	// loaded at global scope (as done here) for the tag filters to see them.
	require_once BBS_ROOT . "/lib/lml.inc.php";

	// [article] links embed the active theme name
	$GLOBALS["BBS_theme_current"] = "default";

	$corpus = require BBS_ROOT . "/tests/fixtures/lml_corpus.php";
	$snapshot_file = BBS_ROOT . "/tests/fixtures/lml_corpus_expected.json";

	return array(
		"embedded corpus renders exactly as the stored snapshot" => function () use ($corpus, $snapshot_file) {
			$render = function (string $input) : array {
				return array(
					"normal" => LML($input, 80, false),
					"quote" => LML($input, 80, true),
				);
			};

			if (getenv("LML_REGEN") === "1")
			{
				$snapshot = array();
				foreach ($corpus as $input)
				{
					$snapshot[] = $render($input);
				}
				file_put_contents($snapshot_file, json_encode($snapshot,
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
				skip_test("snapshot regenerated: " . $snapshot_file);
			}

			$snapshot = json_decode(file_get_contents($snapshot_file), true);
			assert_same(count($corpus), count($snapshot), "snapshot size differs from the corpus; regenerate with LML_REGEN=1");

			foreach ($corpus as $i => $input)
			{
				$actual = $render($input);
				assert_same($snapshot[$i]["normal"], $actual["normal"], "corpus case $i changed in normal mode");
				assert_same($snapshot[$i]["quote"], $actual["quote"], "corpus case $i changed in quote mode");
			}
		},
		"handles null, NUL and control characters" => function () {
			assert_same("", LML(null), "null input must render empty");
			assert_same("a", LML("a\0b"), "rendering must stop at a NUL byte");
			assert_same("abc", LML("a\rb\7c"), "CR and BEL must be dropped");
		},
		"html escaping honours html_trans" => function () {
			assert_same("&lt;&amp;&quot;&gt;", LML('<&">'), "special characters must be escaped");
			assert_same('<&">', LML('<&">', 80, false, false), "html_trans=false must leave the input untouched");
		},
		"markup tags render and closing tags are case-insensitive" => function () {
			assert_same("<strong>B</strong>", LML("[b]B[/b]"), "bold tag");
			assert_same("<strong>B</strong>", LML("[b]B[/B]"), "closing tag must be case-insensitive");
			assert_same("<u>x</u>", LML("[u]x[/u]"), "underline tag");
			assert_same("<i>x</i>", LML("[italic]x[/i]"), "long and short italic tags must alias");
		},
		"plain html output tags" => function () {
			assert_same("<marquee>x</marquee>", LML("[marquee]x[/marquee]"), "marquee without a parameter");
			assert_same("\n<p align=\"center\">x</p>\n", LML("[align center]x[/align]"), "align tag");
		},
		// marquee's parameter used to land in an unquoted attribute position, where a space
		// starts another attribute, and color/size put theirs into a style attribute, where a
		// semicolon or a parenthesis adds declarations or a url() load
		"tag parameters cannot add attributes or css declarations" => function () {
			assert_same("<marquee>x</marquee>", LML("[marquee onstart=alert(1)]x[/marquee]"),
				"marquee takes no parameter");
			assert_same('<span style="color: ">x</span>',
				LML("[color red;background-image:url(https://evil.example/x)]x[/color]"),
				"a color parameter cannot add declarations");
			assert_same('<span style="font-size: ">x</span>',
				LML("[size 1;position:fixed;inset:0]x[/size]"),
				"a size parameter cannot add declarations");
			assert_same('<span style="color: #ff0000">x</span>', LML("[color #ff0000]x[/color]"),
				"hex colors still render");
			assert_same('<span style="font-size: 48px">x</span>', LML("[size 12]x[/size]"),
				"a numeric size is still scaled");
			assert_same('<span style="font-size: 12px">x</span>', LML("[size 12px]x[/size]"),
				"a size with a unit still renders");
		},
		"undefined and unclosed tags stay literal and escaped" => function () {
			assert_same("[foo]x", LML("[foo]x"), "undefined tags must be printed literally");
			assert_same("[b&lt;", LML("[b<"), "unclosed tag tail must be html-escaped");
		},
		"plain disables tag processing for the rest of the text" => function () {
			assert_same("[b]x[/b]", LML("[plain][b]x[/b]"), "tags after [plain] must stay literal");
			assert_same("<strong>x</strong>[b]y[/b]", LML("[b]x[/b][plain][b]y[/b]"), "tags before [plain] must still render");
		},
		// [plain] turns tags and ANSI colour off; [nolml] turns tags off only. Both apply to
		// the rest of the string: a later [lml] does not re-enable tag processing.
		"nolml disables tags but keeps ansi colours" => function () {
			assert_same("[b]x[/b]<span style=\"color: red\">R</span>",
				LML("[nolml][b]x[/b]\033[31mR\033[0m"),
				"tags after [nolml] stay literal while ansi colour still renders");
			assert_same("[b]x[/b][31mR[0m", LML("[plain][b]x[/b]\033[31mR\033[0m"),
				"[plain] also turns ansi colour off");
			assert_same("[b]a[/b][lml][b]b[/b]", LML("[nolml][b]a[/b][lml][b]b[/b]"),
				"a later [lml] does not re-enable tags");
			assert_same("[nolml][b]x[/b]", LML("[nolml][b]x[/b]", 80, true),
				"quote mode keeps the marker and the literal tags");
		},
		"url tag rejects dangerous schemes" => function () {
			$expected = "<a class=\"s7\" href=\"#\" target=_blank rel=\"noopener noreferrer\">t</a>";
			assert_same($expected, LML("[url javascript:alert(1)]t[/url]"), "javascript: must be neutralized");
			assert_same($expected, LML("[url  JavaScript:alert(1)]t[/url]"), "scheme match must be case-insensitive");
			assert_same($expected, LML("[url java\x1bscript:alert(1)]t[/url]"), "embedded control characters must not hide the scheme");
			assert_same($expected, LML("[url data:text/html,x]t[/url]"), "data: must be neutralized");
			assert_same("t", LML("[url http://x]t[/url]", 80, true), "quote mode keeps only the link text");
		},
		"lml_url_filter keeps ordinary urls" => function () {
			assert_same("https://example.com/a?b=1", lml_url_filter("https://example.com/a?b=1"), "https url");
			assert_same("view_article.php?id=1", lml_url_filter("view_article.php?id=1"), "relative url");
			assert_same("#", lml_url_filter("\x1bjavascript:alert(1)"), "leading control bytes must not bypass the scheme check");
			assert_same("#", lml_url_filter("about:blank"), "about: must be neutralized");
		},
		"email, user, article and image links" => function () {
			assert_same('<a class="s7" href="mailto:a@b.c">x</a>', LML("[email a@b.c]x[/email]"), "email link");
			assert_same('<a class="s7" href="view_user.php?uid=12" target=_blank rel="noopener noreferrer">x</a>',
				LML("[user 12]x[/user]"), "user link");
			assert_same('<a class="s7" href="/bbs/view_article.php?tn=default&trash=1&id=123#123" target=_blank rel="noopener noreferrer">x</a>',
				LML("[article 123]x[/article]"), "article link");
			assert_same('<img src="pic.gif" border=0>', LML("[image pic.gif]"), "image tag");
			assert_same("pic.gif", LML("[image pic.gif]", 80, true), "image tag in quote mode shows the url");
		},
		"color and size spans" => function () {
			assert_same('<span style="color: red">x</span>', LML("[color red]x[/color]"), "color tag");
			assert_same("x", LML("[color red]x[/color]", 80, true), "quote mode drops color markup");
			assert_same('<span style="font-size: 8px">x</span>', LML("[size 2]x[/size]"), "numeric size is scaled by 4");
			assert_same('<span style="font-size: 6px">x</span>', LML("[size 1.5]x[/size]"), "fractional size is truncated after scaling");
			assert_same('<span style="font-size: big">x</span>', LML("[size big]x[/size]"), "non-numeric size is passed through");
			assert_same("x", LML("[size 2]x[/size]", 80, true), "quote mode drops size markup");
		},
		"quote blocks cycle the quote colors" => function () {
			assert_same('<span style="color: #408040">a</span>', LML("[quote]a[/quote]"), "first quote level color");
			assert_same('<span style="color: #408040"><span style="color: #b010b0">a</span></span>',
				LML("[quote][quote]a[/quote][/quote]"), "nested quote color");
			assert_same("x", LML("[/quote]x"), "unmatched closing quote must be dropped");
		},
		"facebook style quote lines" => function () {
			assert_same('<span style="color: #408040">: a</span>', LML(": a"), "leading ': ' turns the line into a quote");
		},
		"ansi color sequences become spans" => function () {
			assert_same('<span style="color: red">R</span>', LML("\033[1;31mR\033[0m"), "fg color mapped to a span");
		},
		"bwf marker and bracket aliases" => function () {
			assert_same('<span style="color: red">****</span>', LML("[bwf]"), "[bwf] marker");
			assert_same("****", LML("[bwf]", 80, true), "[bwf] in quote mode");
			assert_same("[]", LML("[left][right]"), "[left]/[right] brackets");
			assert_same("[left][right]", LML("[left][right]", 80, true), "[left]/[right] in quote mode");
		},
		// A tag whose rendered output is wider than the whole line (a long url) used to be
		// dropped in quote mode once the retry after a line break did not make it fit. The
		// caller wraps lines by its own width, so the output is emitted instead of lost.
		"an over-wide tag output is kept instead of dropped" => function () {
			$url = "http://example.com/" . str_repeat("a", 100);

			$quote = LML("[image $url]", 80, true);
			assert_contains($url, $quote, "quote mode keeps the whole url");
			assert_true(!str_contains($quote, "[image"), "and does not fall back to the literal tag");

			assert_same('<img src="' . $url . '" border=0>', LML("[image $url]", 80, false),
				"normal mode renders the image tag");
			assert_contains('href="' . $url . '"', LML("[url $url]click[/url]", 80, false),
				"a wide url still becomes the link target");
		},
		"line width wrapping counts wide characters" => function () {
			assert_same("123\n45", LML("12345", 3), "ascii wrap at the given width");
			assert_same("汉字\n字", LML("汉字字", 4), "CJK characters occupy two columns");
			assert_same(str_repeat("a", 200), LML(str_repeat("a", 200), 0), "width 0 disables wrapping");
		},
		"tab expansion" => function () {
			assert_same("ab  c", LML("ab\tc"), "tab stops every 4 columns");
			assert_same("abc\n", LML("abc\t", 3), "a tab that would overflow the line is dropped after a wrap");
		},
	);
