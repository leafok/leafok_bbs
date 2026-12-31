<?php
/*
 * SPDX-FileCopyrightText: 2001-2027 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Regression coverage for the default theme views rendered under E_ALL.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	function default_run_list_view(array $article_overrides = array()) : array
	{
		$article = array_merge(array(
			"aid" => 101,
			"tid" => 0,
			"title" => "无回复测试",
			"sub_dt" => new DateTimeImmutable("2026-12-16 10:20:30"),
			"length" => 10,
			"icon" => 1,
			"uid" => 5,
			"username" => "alice",
			"nickname" => null,
			"reply_count" => 0,
			"view_count" => 0,
			"transship" => 0,
			"lock" => 0,
			"ontop" => 0,
			"excerption" => 0,
			"gen_ex" => 0,
			"last_reply_dt" => new DateTimeImmutable("2026-12-16 10:20:30"),
			"last_reply_uid" => 0,
			"last_reply_username" => null,
			"last_reply_nickname" => null,
			"visited" => 0,
		), $article_overrides);

		$setup = <<<'PHP'
			$article = __ARTICLE__;
			$result_set = array(
				"return" => array("code" => 0, "message" => "", "errorFields" => array()),
				"data" => array(
					"redir" => "list.php?sid=4",
					"sid" => 4, "ex" => 0, "reply" => 0, "use_nick" => 1,
					"sort" => "topic", "search_text" => "",
					"page" => 1, "rpp" => 20, "page_total" => 1,
					"class_title" => "测试分类", "class_name" => "TEST",
					"section_name" => "Test", "section_title" => "测试版",
					"announcement" => "",
					"section_select_options" => "",
					"section_masters" => array(),
					"articles" => array($article),
					"author_list" => array(),
				),
			);
		PHP;
		$setup = str_replace("__ARTICLE__", var_export($article, true), $setup);

		$code = <<<'PHP'
			chdir(__BBS_DIR__);
			require "user_priv.inc.php";
			function get_theme_file(string $view_name, string $theme_name = "") : string | null
			{
				return "/bbs/css/default.css";
			}
			function section_list_choices(string $options, bool $classes_selectable = false) : string
			{
				return $options;
			}
			function theme_switch_links() : string
			{
				return "";
			}
			$BBS_theme_set = array();
			$BBS_theme_current = "default";
			$BBS_name = "TestBBS";
			$BBS_host_name = "localhost";
			$BBS_copyright_duration = "2026-2027";
			$BBS_list_rpp_options = array(10, 20, 30, 50);
			$lml_total_exec_duration = 0;
			$_SERVER["REQUEST_TIME_FLOAT"] = microtime(true);
			$_SERVER["REQUEST_URI"] = "/bbs/list.php?sid=4";
			$_SESSION = array(
				"BBS_uid" => 0,
				"BBS_username" => "",
				"BBS_new_msg" => 0,
				"BBS_theme_name" => "default",
				"BBS_user_tz" => new DateTimeZone("UTC"),
				"BBS_priv" => new class {
					public function checkpriv($sid, $priv) { return false; }
					public function checklevel($level) { return false; }
				},
			);
		PHP;
		$code = str_replace("__BBS_DIR__", var_export(BBS_DIR, true), $code) . "\n" . $setup . <<<'PHP'

			ob_start();
			include "themes/default/list.view.php";
			echo ob_get_clean();
		PHP;

		$cmd = escapeshellarg(PHP_BINARY)
			. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
			. escapeshellarg($code) . " 2>&1";
		exec($cmd, $output, $status);

		return array("status" => $status, "text" => implode("\n", $output));
	}

	return array(
		"default list view renders null reply metadata without deprecation" => function () {
			$res = default_run_list_view();

			assert_same(0, $res["status"], "list view exited cleanly: " . $res["text"]);
			assert_contains("无回复测试", $res["text"], "list view rendered the article row");
			assert_not_contains("Deprecated", $res["text"], "list view emitted no deprecation");
			assert_not_contains("Warning", $res["text"], "list view emitted no warning");
			assert_not_contains("Notice", $res["text"], "list view emitted no notice");
		},
	);
