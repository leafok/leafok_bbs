<?php
	// Black-box tests of the guest-visible pages. Assertions use markup and
	// constants only, never database counts, so they stay stable over time.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	return array(
		"index.php serves the login form with the default redir" => function () {
			$res = bbs_get("index.php");
			assert_same(200, $res["status"], "index.php must answer guests");
			assert_contains('id="login_form"', $res["body"], "login form missing");
			assert_contains("user_service_login.php", $res["body"], "login endpoint missing");
			assert_contains('document.location = "main.php";', $res["body"], "default redir should be main.php");
		},

		"index.php keeps an allowed relative redir" => function () {
			$res = bbs_get("index.php?redir=list.php%3Fsid%3D4%26page%3D2");
			assert_contains('document.location = "list.php?sid=4&page=2";', $res["body"],
				"relative redir must be preserved");
		},

		"index.php neutralises open-redirect payloads" => function () {
			$payloads = array(
				"https%3A%2F%2Fevil.example%2F",
				"%2F%2Fevil.example",
				"javascript%3Aalert(1)",
				str_repeat("a", 2048),
			);
			foreach ($payloads as $payload)
			{
				$res = bbs_get("index.php?redir=" . $payload);
				assert_contains('document.location = "main.php";', $res["body"],
					"redir payload must fall back to main.php: $payload");
			}
		},

		"index.php renders login messages" => function () {
			$res = bbs_get("index.php?msg=1");
			assert_contains("你需要登录才能访问该页面", $res["body"], "msg=1 text missing");
			$res = bbs_get("index.php?msg=2");
			assert_contains("强制退出", $res["body"], "msg=2 text missing");
		},

		"user_reg.php renders the form with valid year bounds" => function () {
			$year = intval(date("Y"));
			$res = bbs_get("user_reg.php");
			assert_same(200, $res["status"], "user_reg.php must answer guests");
			assert_contains("<title>新用户注册</title>", $res["body"], "registration page title missing");
			assert_contains('value="' . ($year - 80) . '"', $res["body"], "oldest allowed birth year missing");
			assert_contains('value="' . ($year - 16) . '"', $res["body"], "newest allowed birth year missing");
			assert_not_contains('value="' . ($year - 15) . '"', $res["body"],
				"birth years under the 16+ limit must not be offered");
			assert_contains('value="' . ($year - 25) . '" selected', $res["body"], "default birth year missing");
			assert_true(preg_match('~<textarea rows="15" cols="130">\s*\S~', $res["body"]) === 1,
				"the eula textarea must contain the agreement text");
		},

		"facelist.php clamps and paginates deterministically" => function () {
			$first = bbs_get("facelist.php");
			assert_same(200, $first["status"], "facelist.php must answer guests");
			assert_contains("images/face/001.gif", $first["body"], "first page must start at face 001");
			assert_contains("images/face/020.gif", $first["body"], "first page must end at face 020");
			assert_not_contains("images/face/021.gif", $first["body"], "first page must not leak face 021");
			assert_contains("facelist.php?first=21", $first["body"], "next-page link missing");
			assert_contains("facelist.php?first=299", $first["body"], "last-page link missing");

			foreach (array("first=0", "first=abc", "first=99999") as $query)
			{
				$res = bbs_get("facelist.php?" . $query);
				assert_same($first["body"], $res["body"], "$query must clamp to the first page");
			}

			$last = bbs_get("facelist.php?first=299");
			assert_contains("images/face/299.gif", $last["body"], "last page must start at face 299");
			assert_contains("images/face/318.gif", $last["body"], "last page must end at face 318");
			assert_not_contains("images/face/319.gif", $last["body"], "face 319 does not exist");
			assert_not_contains("facelist.php?first=319", $last["body"], "there is no page past the tail");
			assert_contains("facelist.php?first=279", $last["body"], "previous-page link missing");
		},

		"main.php greets guests and shows the section menu" => function () {
			$res = bbs_get("main.php");
			assert_same(200, $res["status"], "main.php must answer guests");
			assert_contains("欢迎光临", $res["body"], "guest greeting missing");
			assert_contains('href="index.php">登录</a>', $res["body"], "login link missing");
			assert_contains("list.php?sid=", $res["body"], "section menu missing");
		},

		"section_master_list.php renders the master table" => function () {
			$res = bbs_get("section_master_list.php");
			assert_same(200, $res["status"], "section_master_list.php must answer guests");
			assert_contains("<title>论坛版主名单</title>", $res["body"], "page title missing");
			assert_contains("论坛版主名单", $res["body"], "page heading missing");
		},

		"user_reset_pass.php renders the reset form" => function () {
			$res = bbs_get("user_reset_pass.php");
			assert_same(200, $res["status"], "user_reset_pass.php must answer guests");
			assert_contains("<title>重置密码</title>", $res["body"], "page title missing");
			assert_contains("user_service_reset_pass.php", $res["body"], "reset endpoint missing");
			assert_contains('id="reset_form"', $res["body"], "reset form missing");
		},

		"public pages contain no PHP error output" => function () {
			$pages = array(
				"index.php", "user_reg.php", "main.php", "facelist.php",
				"section_master_list.php", "user_reset_pass.php",
			);
			foreach ($pages as $page)
			{
				$res = bbs_get($page);
				assert_same(200, $res["status"], "$page must answer guests");
				foreach (array("Warning:", "Deprecated:", "Fatal error", "mysqli") as $needle)
				{
					assert_not_contains($needle, $res["body"], "$page leaks PHP error output");
				}
			}
		},
	);
