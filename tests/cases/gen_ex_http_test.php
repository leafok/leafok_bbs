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

	$manage_base = preg_replace('#/bbs$#', '', BBS_TEST_BASE) . "/manage";

	function genex_manage_get(string $base, string $path) : array
	{
		bbs_server();
		$res = bbs_http($base . "/" . ltrim($path, "/"));
		if ($res === null)
		{
			skip_test("no response from " . $base . "/" . $path);
		}
		return $res;
	}

	return array(
		"guest requests to gen_ex admin pages redirect to the login form" => function () use ($manage_base) {
			foreach (array("gen_ex.php", "gen_ex_context.php", "gen_ex_pack_section.php", "gen_ex_pack_all.php", "reset_ex_menu.php") as $page)
			{
				$res = genex_manage_get($manage_base, $page);
				$location = $res["headers"]["location"] ?? "";

				assert_same(302, $res["status"], "$page must redirect guests");
				assert_contains("../bbs/index.php?msg=1&redir=", $location, "$page must point at the login form");
				assert_contains(rawurlencode("/manage/" . $page), $location, "$page must keep the requested path in redir");
			}

			$res = genex_manage_get($manage_base, "gen_ex_section.php?sid=4");
			$location = $res["headers"]["location"] ?? "";

			assert_same(302, $res["status"], "gen_ex_section.php must redirect guests");
			assert_contains(rawurlencode("/manage/gen_ex_section.php"), $location, "gen_ex_section.php must keep the script path");
			assert_contains(rawurlencode("?sid=4"), $location, "gen_ex_section.php must keep the query string");
		},
		"batch-only gen_ex pages answer 403 over HTTP" => function () use ($manage_base) {
			$pages = array(
				"gen_ex_index.php" => "",
				"gen_ex_list.php" => "Invalid usage",
				"gen_ex_daily.php" => "Invalid usage",
				"gen_ex_section_index.php" => "Invalid usage",
				"gen_ex_pack.php" => "Invalid usage",
			);

			foreach ($pages as $page => $body)
			{
				$res = genex_manage_get($manage_base, $page);

				assert_same(403, $res["status"], "$page must refuse web requests");
				if ($body === "")
				{
					assert_same("", trim($res["body"]), "$page must not render any output");
				}
				else
				{
					assert_contains($body, $res["body"], "$page must report the usage error");
				}
			}
		},
	);
