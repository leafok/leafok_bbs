<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Tests for the bbsviewer JSON theme: the views serialize $result_set for the
	// desktop client and never touch the database. The HTTP cases run against the
	// configured test deployment when it is reachable and skip otherwise.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	chdir(BBS_DIR);
	require_once BBS_DIR . "/theme.inc.php";

	function bbsviewer_run_view(string $view, string $setup) : array
	{
		$code = 'chdir(' . var_export(BBS_DIR, true) . '); $BBS_name = "TestBBS"; ' . $setup .
			' ob_start(); include ' . var_export(BBS_DIR . "/themes/bbsviewer/" . $view, true) . ';' .
			' $out = ob_get_clean(); echo $out;';

		$cmd = escapeshellarg(PHP_BINARY)
			. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
			. escapeshellarg($code) . " 2>&1";

		exec($cmd, $output, $status);
		$text = implode("\n", $output);

		return array("status" => $status, "text" => $text);
	}

	function bbsviewer_assert_clean_output(string $text, string $where) : void
	{
		foreach (array("Warning", "Deprecated", "Notice", "Fatal error") as $kind)
		{
			assert_not_contains($kind, $text, "$where prints no $kind");
		}
	}

	return array(
		"bbsviewer is registered as a sparse JSON theme" => function () {
			global $BBS_theme_set;

			assert_true(isset($BBS_theme_set["bbsviewer"]), "bbsviewer is a registered theme");
			assert_same(array("view/list", "view/view_article", "view/section_tree"),
				array_keys($BBS_theme_set["bbsviewer"]),
				"it owns the three JSON views");
			// explicit-only: only a tn= names this theme, never the visitor's saved layout
			assert_same("default", theme_select("bbsviewer", "", "Mozilla/5.0"),
				"?theme= does not select the JSON theme");
			assert_same("default", theme_select("", "bbsviewer", "Mozilla/5.0"),
				"a saved choice does not select it either");
			assert_same("mobile",
				theme_select("bbsviewer", "bbsviewer", "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile Safari/604.1"),
				"a phone asking for it still gets the mobile layout");

			foreach ($BBS_theme_set["bbsviewer"] as $key => $name)
			{
				$path = get_theme_file($key, "bbsviewer");
				assert_true(is_string($path) && is_file($path), "$key resolves to an existing file");
				assert_contains("/themes/bbsviewer/", $path, "$key stays inside the theme directory");
			}
		},

		"bbsviewer views refuse to run standalone" => function () {
			foreach (array("list.view.php", "view_article.view.php", "section_tree.view.php") as $view)
			{
				$code = 'chdir(' . var_export(BBS_DIR, true) . '); include ' . var_export(BBS_DIR . "/themes/bbsviewer/" . $view, true) . ';';
				$cmd = escapeshellarg(PHP_BINARY)
					. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
					. escapeshellarg($code) . " 2>&1";
				exec($cmd, $output, $status);
				$text = implode("\n", $output);
				$output = array();

				assert_same(0, $status, "$view exited with status $status when loaded standalone: $text");
				assert_same("", $text, "$view produced output when loaded standalone");
			}
		},

		"list view emits the expected JSON envelope and fields" => function () {
			$setup = '
				$result_set = array(
					"return" => array("code" => 0, "message" => "", "errorFields" => array()),
					"data" => array(
						"redir" => "list.php?sid=4",
						"sid" => 4, "ex" => 1, "reply" => 0, "use_nick" => 1,
						"sort" => "topic", "search_text" => "测试",
						"page" => 2, "rpp" => 20, "page_total" => 3.0,
						"class_title" => "论坛管理", "class_name" => "SYS",
						"section_name" => "Announce", "section_title" => "系统公告",
						"announcement" => "本版公告",
						"section_select_options" => "<option value=\"4\">x</option>",
						"section_masters" => array(array("uid" => 7, "username" => "master", "major" => 1)),
						"articles" => array(array(
							"aid" => 101, "tid" => 0, "title" => "Re: Re: 测试标题",
							"sub_dt" => new DateTimeImmutable("2026-12-16 10:20:30"),
							"length" => 123, "icon" => "1", "uid" => 5,
							"username" => "alice", "nickname" => "爱丽丝",
							"reply_count" => 3, "view_count" => 40,
							"transship" => 1, "lock" => 0, "ontop" => 0,
							"excerption" => 1, "gen_ex" => 0,
							"last_reply_dt" => new DateTimeImmutable("2026-12-16 11:22:33"),
							"last_reply_uid" => 6, "last_reply_username" => "bob",
							"last_reply_nickname" => "鲍勃", "visited" => 1,
						)),
						"author_list" => array(5 => true),
					),
				);
			';

			$res = bbsviewer_run_view("list.view.php", $setup);
			assert_same(0, $res["status"], "list view exits cleanly: " . $res["text"]);
			bbsviewer_assert_clean_output($res["text"], "list view");

			$json = json_decode($res["text"], true);
			assert_true(is_array($json), "list view emits JSON");
			assert_same(0, $json["return"]["code"], "the envelope keeps return.code");
			assert_same("TestBBS", $json["data"]["site_name"], "site name is carried");
			assert_same(4, $json["data"]["sid"], "sid is an integer");
			assert_same(3, $json["data"]["page_total"], "page_total is normalized to an integer");
			assert_contains("本版公告", $json["data"]["announcement_html"], "announcement is rendered");
			assert_same(1, $json["data"]["section_masters"][0]["major"], "masters are serialized");

			$a = $json["data"]["articles"][0];
			assert_same(101, $a["aid"], "article id is present");
			assert_same("2026-12-16 10:20:30", $a["sub_dt"], "sub_dt is formatted as a string");
			assert_same("2026-12-16 11:22:33", $a["last_reply_dt"], "last_reply_dt is formatted");
			assert_same(true, $a["author_visible"], "author_visible follows author_list");
			assert_same(false, $a["last_reply_author_visible"], "missing author is reported false");
			assert_true(!array_key_exists("section_select_options", $json["data"]),
				"the HTML option fragment is not part of the JSON contract");
		},

		"article view emits rendered content, attachments and navigation ids" => function () {
			$setup = '
				$previous_id = 99;
				$next_id = 0;
				$result_set = array(
					"return" => array("code" => 0, "message" => "", "errorFields" => array()),
					"data" => array(
						"id" => 101, "ex" => 0, "trash" => 0, "tid" => 0, "uid" => 5,
						"sid" => 4, "title" => "测试标题", "section_title" => "系统公告",
						"excerption" => 1, "ontop" => 0, "lock" => 0, "gen_ex" => 0,
						"visible" => 1, "view_count" => 41, "reply_count" => 1,
						"page" => 1, "rpp" => 5, "page_total" => 1.0,
						"fid" => -1, "ex_dir" => "", "ex_name" => "",
						"topic_favorite" => true,
						"section_list_options" => "<option>drop</option>",
						"articles" => array(array(
							"tid" => 0, "aid" => 101, "uid" => 5, "icon" => "1",
							"visible" => 1, "exp" => 500, "m_del" => 0,
							"excerption" => 1, "transship" => 0,
							"title" => "测试标题",
							"content" => "第一行\n[b]粗体[/b]",
							"length" => 12, "username" => "alice", "nickname" => "爱丽丝",
							"photo_path" => "images/face/001.gif",
							"sub_dt" => new DateTimeImmutable("2026-12-16 10:20:30"),
							"sub_ip" => "192.168.0.",
							"attachments" => array(array(
								"aid" => 88, "filename" => "图片.png", "size" => 2048, "check" => 1,
							)),
						)),
					),
				);
			';

			$res = bbsviewer_run_view("view_article.view.php", $setup);
			assert_same(0, $res["status"], "article view exits cleanly: " . $res["text"]);
			bbsviewer_assert_clean_output($res["text"], "article view");

			$json = json_decode($res["text"], true);
			assert_true(is_array($json), "article view emits JSON");
			assert_same(101, $json["data"]["id"], "topic id is present");
			assert_same(99, $json["data"]["previous_id"], "previous topic id is carried");
			assert_same(0, $json["data"]["next_id"], "next topic id is carried");
			assert_same(true, $json["data"]["topic_favorite"], "favorite flag is boolean");

			$a = $json["data"]["articles"][0];
			assert_same(101, $a["aid"], "reply id is present");
			assert_contains("<strong>粗体</strong>", $a["content_html"], "content is LML-rendered");
			assert_contains("第一行", $a["content_html"], "content keeps its text");
			assert_same("2026-12-16 10:20:30", $a["sub_dt"], "sub_dt is formatted");
			assert_true(is_string($a["rank"]) && $a["rank"] != "", "rank is resolved from exp");
			assert_same("dl_file.php?aid=88", $a["attachments"][0]["url"], "attachment points at dl_file.php");
			assert_same(2048, $a["attachments"][0]["size"], "attachment size is an integer");
			assert_true(!array_key_exists("section_list_options", $json["data"]),
				"the HTML option fragment is not part of the JSON contract");
		},

		"section tree view serializes classes, sections and favorites" => function () {
			$setup = '
				$result_set = array(
					"return" => array("code" => 0, "message" => "", "errorFields" => array()),
					"data" => array(
						"logged_in" => true, "uid" => 5, "username" => "alice",
						"classes" => array(array(
							"cid" => 1, "title" => "论坛管理",
							"sections" => array(array(
								"sid" => 4, "title" => "系统公告", "comment" => "公告",
								"favorite" => true,
							)),
						)),
					),
				);
			';

			$res = bbsviewer_run_view("section_tree.view.php", $setup);
			assert_same(0, $res["status"], "section tree view exits cleanly: " . $res["text"]);
			bbsviewer_assert_clean_output($res["text"], "section tree view");

			$json = json_decode($res["text"], true);
			assert_true(is_array($json), "section tree emits JSON");
			assert_same(true, $json["data"]["logged_in"], "logged_in is boolean");
			assert_same(1, $json["data"]["classes"][0]["cid"], "class id is an integer");
			assert_same(4, $json["data"]["classes"][0]["sections"][0]["sid"], "section id is an integer");
			assert_same(true, $json["data"]["classes"][0]["sections"][0]["favorite"], "favorite is boolean");
		},

		"the section tree endpoint and JSON theme answer over HTTP" => function () {
			$res = bbs_get("section_tree.php?tn=bbsviewer");

			if ($res["status"] == 302 && !isset($res["headers"]["content-type"]))
			{
				skip_test("section_tree.php directed to login or not deployed at the test URL");
			}

			assert_same(200, $res["status"], "section_tree.php answers 200 for the JSON theme");
			assert_contains("application/json", strtolower($res["headers"]["content-type"] ?? ""),
				"section_tree.php answers JSON");
			$json = json_decode($res["body"], true);
			assert_true(is_array($json) && isset($json["return"]["code"]), "section_tree.php emits the envelope");
			assert_true(isset($json["data"]["classes"]) && is_array($json["data"]["classes"]),
				"section_tree.php emits a class list");
		},

		"the list and article endpoints answer JSON for the bbsviewer theme" => function () {
			// Discover the section and article from what this deployment serves, the same
			// way the mobile cases do: ids carried by a test are dev-box ids
			$home = bbs_get("main.php");
			$found = array();
			if (!preg_match('/list\.php\?sid=(\d+)/', $home["body"], $found))
			{
				skip_test("main.php lists no section for an anonymous visitor");
			}
			$sid = intval($found[1]);

			// ?theme= alone is an ordinary layout choice and must not reach the JSON views
			$plain = bbs_get("list.php?sid=" . $sid . "&theme=bbsviewer");
			assert_true(!str_contains(strtolower($plain["headers"]["content-type"] ?? ""), "application/json"),
				"theme=bbsviewer without tn does not switch to the JSON view");

			$list = bbs_get("list.php?sid=" . $sid . "&tn=bbsviewer");
			assert_same(200, $list["status"], "list.php answers 200 for the JSON theme");
			assert_contains("application/json", strtolower($list["headers"]["content-type"] ?? ""),
				"list.php answers JSON");
			bbsviewer_assert_clean_output($list["body"], "list.php");
			$json = json_decode($list["body"], true);
			assert_true(is_array($json) && isset($json["data"]["articles"]) &&
				is_array($json["data"]["articles"]), "list.php emits the article list");
			if (!is_array($json) || count($json["data"]["articles"] ?? array()) == 0)
			{
				skip_test("section $sid lists no article an anonymous visitor may read");
			}

			$aid = 0;
			foreach ($json["data"]["articles"] as $row)
			{
				if (intval($row["tid"]) == 0)
				{
					$aid = intval($row["aid"]);
					break;
				}
			}
			if ($aid == 0)
			{
				$aid = intval($json["data"]["articles"][0]["aid"]);
			}

			$article = bbs_get("view_article.php?id=" . $aid . "&tn=bbsviewer");
			assert_same(200, $article["status"], "view_article.php answers 200 for the JSON theme");
			assert_contains("application/json", strtolower($article["headers"]["content-type"] ?? ""),
				"view_article.php answers JSON");
			bbsviewer_assert_clean_output($article["body"], "view_article.php");
			$json = json_decode($article["body"], true);
			assert_true(is_array($json) && isset($json["data"]["articles"][0]["content_html"]) &&
				is_string($json["data"]["articles"][0]["content_html"]),
				"view_article.php emits the rendered topic");
			assert_same($aid, intval($json["data"]["id"] ?? 0), "the requested article is the topic returned");
		},
	);
