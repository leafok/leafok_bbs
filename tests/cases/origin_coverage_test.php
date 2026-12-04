<?php
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// Which pages write, and which of them turn away a request that names another site. The gate
	// itself is exercised in origin_unit_test.php and the manage/ side in manage_form_test.php;
	// what this file holds is the count, so that an endpoint added without asking the question
	// fails here instead of quietly widening the hole.

	chdir(BBS_DIR);

	// Write-bearing pages that are not gated, each with the reason it stays that way. A new one
	// has to appear here, which is the whole point of the list.
	const GUARD_EXEMPT = array(
		"article_op.inc.php" => "a helper the endpoints call after they gated the request",
		"session_init.inc.php" => "included by every page; its writes are the session's own rows",
		"user_section_favor.inc.php" => "a helper, gated by the page that includes it",
		"user_email_verify.php" => "ruled: the code it checks is itself the capability",
		"view_article.php" => "ruled: the one view count it adds per page is the feature",
		"msg_read.php" => "a listing that stays a GET, gated inline by !bbs_source_mismatch()",
	);

	const GUARD_WRITE = "bbs_guard_write();";
	const GUARD_ORIGIN = array("bbs_guard_write_origin()", "bbs_check_write_origin(");

	function oc_php_files() : array
	{
		$files = glob(BBS_DIR . "/*.php");
		sort($files);
		assert_true(count($files) >= 70, "the scan sees the page tree: " . count($files) . " files");

		return $files;
	}

	function oc_writes_page(string $src) : bool
	{
		return preg_match("/INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM/", $src) == 1;
	}

	function oc_guards(string $src) : bool
	{
		// the strict form is a gate too: it demands a post and then applies the same origin test
		if (str_contains($src, GUARD_WRITE))
		{
			return true;
		}

		foreach (GUARD_ORIGIN as $needle)
		{
			if (str_contains($src, $needle))
			{
				return true;
			}
		}

		return false;
	}

	function oc_source(string $rel) : string
	{
		$src = file_get_contents(BBS_ROOT . "/" . $rel);
		assert_true($src !== false, "cannot read " . $rel);

		return preg_replace("/\s+/", " ", $src);
	}

	return array(
		"every page under bbs that writes is gated or excused by name" => function () {
			$gated = array();
			$excused = array();
			$missing = array();

			foreach (oc_php_files() as $file)
			{
				$src = (string) file_get_contents($file);
				if (!oc_writes_page($src))
				{
					continue;
				}

				$page = basename($file);
				if (oc_guards($src))
				{
					array_push($gated, $page);
				}
				else if (isset(GUARD_EXEMPT[$page]))
				{
					$excused[$page] = GUARD_EXEMPT[$page];
				}
				else
				{
					array_push($missing, $page);
				}
			}

			assert_same(array(), $missing, "pages that write without a gate and without a reason: " .
				implode(", ", $missing));

			// the denominator itself, so a scan that stops matching cannot report an empty pass
			assert_true(count($gated) >= 25, "most write pages gate the request: " . count($gated));
			assert_same(6, count($excused), "six are excused by name: " . implode(", ", array_keys($excused)));

			// the comparison has to be able to miss something for the green above to mean
			// anything, so one gated page is re-read with its gate taken out
			$sample = $gated[0];
			$stripped = str_replace(GUARD_ORIGIN[0], "", (string) file_get_contents(BBS_DIR . "/" . $sample));
			assert_same(false, oc_guards($stripped), "removing the call from $sample does change the answer");
		},
		// the one page that used to be reachable as a cross site link click
		"logout asks for a post, and only after it knows who is asking" => function () {
			$src = oc_source("bbs/logout.php");

			$login = strpos($src, "force_login();");
			$guard = strpos($src, GUARD_WRITE);
			$write = strpos($src, "UPDATE user_pubinfo SET");

			assert_true($login !== false, "a guest is still sent to the login page");
			assert_true($guard !== false, "the page now requires the form method it is linked with");
			assert_true($write !== false, "and it still credits the session before it ends");
			assert_true($login < $guard, "the login check comes first, so a guest is not handed a 405");
			assert_true($guard < $write, "and nothing is written before the request shape is judged");

			// a link cannot carry the session id, so the writes must not depend on one
			assert_contains("DELETE FROM user_online WHERE SID = ?", $src, "the online row is removed by a bound id");
			assert_contains("WHERE UID = ?", $src, "and the credit update by a bound account");
			assert_not_contains("SID='", $src, "no quoted value is written into either statement");
			assert_not_contains('UID = " .', $src, "no concatenation carries the session account");
		},
		// the gate only works if the pages that link to it post: a plain href would 405
		"every link to logout posts it, and the helper that does so is loaded" => function () {
			$js = (string) file_get_contents(BBS_DIR . "/themes/default/js/lml_assistant.js");
			assert_true(str_contains($js, "function post_as_link(target)"), "the theme script defines the helper");
			assert_true(str_contains($js, 'form.method = "post"'), "and it submits as a post");
			assert_true(str_contains($js, "return false;"), "so the href it sits on is never followed");

			$links = array(
				"bbs/themes/default/main.view.php" => "post_as_link('logout.php')",
				"bbs/themes/default/list.view.php" => "post_as_link('logout.php')",
				"www/head.inc.php" => "post_as_link('/bbs/logout.php')",
			);

			foreach ($links as $rel => $needle)
			{
				$src = oc_source($rel);
				assert_contains($needle, $src, $rel . " sends its logout link as a post");
				assert_contains("lml_assistant", $src, $rel . " loads the script that defines the helper");
			}
		},
		// the browser has to be able to load that helper. list.view.php emits its head from inside
		// a heredoc, where a php tag is literal text: the link then submits nothing, the href is
		// followed as a GET, and the gate answers 405 - so what is checked here is the delivered
		// page, not the source
		"the delivered page links the helper at a url that loads" => function () {
			$view = (string) file_get_contents(BBS_DIR . "/themes/default/list.view.php");
			assert_contains('src="{$js_file}"', $view, "the heredoc interpolates a resolved path");
			assert_contains('$js_file = get_theme_file(', $view, "resolved beside the stylesheet, before the heredoc");

			$res = bbs_get("/list.php?sid=4");
			$found = array();
			preg_match('#<script[^>]+src="([^"]*lml_assistant[^"]*)"#', $res["body"], $found);
			assert_true(isset($found[1]), "the served page carries the helper link");

			$asset = $found[1];
			assert_true(!str_contains($asset, "<?") && !str_contains($asset, "get_theme_file"),
				"and the src is a path, not an unevaluated tag: " . $asset);

			// resolve ../ the way the browser does, against this page's own directory
			$path = "/bbs/";
			while (str_starts_with($asset, "../"))
			{
				$asset = substr($asset, 3);
				$path = rtrim(dirname(rtrim($path, "/")), "/") . "/";
			}

			$site_path = $path . $asset;
			assert_true(str_starts_with($site_path, "/bbs/"), "the helper lives under the forum root: " . $site_path);

			$res = bbs_get(substr($site_path, strlen("/bbs/")));
			assert_same(200, $res["status"], "the url the browser builds for the helper answers");
			assert_contains("function post_as_link", $res["body"], "and defines what the logout link calls");
		},
	);
