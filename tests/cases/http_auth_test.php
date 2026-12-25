<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Pages that call force_login() must bounce guests to the login page while
	// remembering where they were going, and the login page must accept that
	// redir round-trip.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	$protected = array(
		"search_form.php",
		"search_form_v2.php",
		"user_email_verify.php",
		"upload_manage.php",
		"statistics.php",
	);

	return array(
		"protected pages redirect guests to the login page" => function () use ($protected) {
			foreach ($protected as $page)
			{
				$res = bbs_get($page);
				assert_same(302, $res["status"], "$page must redirect guests");
				$location = $res["headers"]["location"] ?? "";
				assert_contains("index.php?msg=1&redir=", $location, "$page redirect must point at the login page");
				assert_contains("/bbs/" . $page, urldecode($location), "$page redirect must return to the requested page");
			}
		},

		"redirect preserves the original query string" => function () {
			$res = bbs_get("search_form_v2.php?sid=4&keyword=x");
			assert_same(302, $res["status"], "search_form_v2.php must redirect guests");
			$decoded = urldecode($res["headers"]["location"] ?? "");
			assert_contains("/bbs/search_form_v2.php?sid=4&keyword=x", $decoded,
				"query string must survive the redirect");
		},

		"the login page accepts the round-tripped redir" => function () {
			$res = bbs_get("index.php?msg=1&redir=" . urlencode("/bbs/search_form_v2.php?sid=4"));
			// json_encode() escapes forward slashes, hence the \/ sequences
			assert_contains('document.location = "\/bbs\/search_form_v2.php?sid=4";', $res["body"],
				"redir produced by the login redirect must be kept");
		},
	);
