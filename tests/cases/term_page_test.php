<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The browser terminal lives at /term, outside the /bbs application. It is static:
	// the page, the glue and the xterm bundle it loads must all be served as files.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// BBS_TEST_BASE points at the application (…/bbs), while term/ sits at the document root
	function term_origin() : string
	{
		$base = BBS_TEST_BASE;
		$pos = strrpos($base, "/");

		return ($pos === false ? $base : substr($base, 0, $pos));
	}

	return array(
		"the terminal page is served from the document root" => function () {
			bbs_server();
			$res = bbs_http(term_origin() . "/term/", 5);
			assert_true($res !== null, "term/ must answer");
			assert_same(200, $res["status"], "term/ must answer guests");
			assert_contains('id="terminal"', $res["body"], "the terminal element");
			assert_contains("/node_modules/@xterm/xterm/lib/xterm.js", $res["body"], "xterm bundle");
			assert_contains("/node_modules/@xterm/addon-fit/lib/addon-fit.js", $res["body"], "fit addon");
			assert_contains("term.js", $res["body"], "the connection glue");
			assert_contains("term.css", $res["body"], "the page stylesheet");
		},

		"the xterm assets are installed as node modules" => function () {
			bbs_server();
			$res = bbs_http(term_origin() . "/node_modules/@xterm/xterm/lib/xterm.js", 10);
			assert_true($res !== null && $res["status"] === 200, "the xterm bundle must be served");

			$res = bbs_http(term_origin() . "/node_modules/@xterm/xterm/css/xterm.css", 10);
			assert_true($res !== null && $res["status"] === 200, "the xterm stylesheet must be served");
		},

		// The glue has to speak the endpoint's protocol: binary keystrokes, a text
		// "resize:<cols>x<rows>" control message, and no server data as text
		"the page glue speaks the websocket endpoint protocol" => function () {
			$src = (string) file_get_contents(BBS_ROOT . "/term/term.js");

			assert_contains('location.host + "/wss"', $src, "same origin /wss endpoint");
			assert_contains('binaryType = "arraybuffer"', $src, "server frames arrive as bytes");
			assert_contains("encoder.encode(s)", $src, "keystrokes are sent as UTF-8 bytes");
			assert_contains('"resize:" + term.cols + "x" + term.rows', $src, "terminal size control message");
			assert_contains("new Uint8Array(e.data)", $src, "screen bytes are written raw");
			assert_true(!str_contains($src, "document.write"), "the glue must not rewrite the document");
		},

		"the terminal directory holds no server code" => function () {
			foreach ((array) glob(BBS_ROOT . "/term/*.php") as $file)
			{
				assert_true(false, basename($file) . " must not live under term/");
			}

			$html = (string) file_get_contents(BBS_ROOT . "/term/index.html");
			assert_true(!str_contains($html, "<?php"), "index.html is not a template");
			assert_contains('name="viewport"', $html, "the page is usable on a phone");
		},
	);
