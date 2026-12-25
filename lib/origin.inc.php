<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!defined("_BBS_ORIGIN_GUARD_"))
	{
		define("_BBS_ORIGIN_GUARD_", 1);

		// Only the host name is compared, so the scheme and any port do not matter
		function bbs_request_host(string $host_header) : string
		{
			// parse_url() knows the host of "[::1]:8080" is "[::1]", not "["
			$host = parse_url("http://" . $host_header, PHP_URL_HOST);

			return ($host === null || $host === false ? "" : strtolower($host));
		}

		// Browsers attach Origin to a cross origin request, and Referer covers the
		// ones that do not. A request carrying neither cannot be judged here, which
		// is why a link that changes something is a hole this cannot close alone -
		// such a link has to become a form, see bbs_guard_write()
		function bbs_source_mismatch() : bool
		{
			$client = bbs_request_host((string) ($_SERVER["HTTP_HOST"] ?? ""));

			$source = (string) ($_SERVER["HTTP_ORIGIN"] ?? "");
			if ($source == "")
			{
				$source = (string) ($_SERVER["HTTP_REFERER"] ?? "");
			}
			else if (strcasecmp($source, "null") == 0)
			{
				// An opaque (sandboxed) origin never names this host
				return true;
			}

			if ($source == "")
			{
				return false;
			}

			$host = parse_url($source, PHP_URL_HOST);
			if ($host === null || $host === false)
			{
				return false; // nothing comparable (e.g. a relative referer)
			}

			return ($client == "" || strcasecmp($host, $client) != 0);
		}

		// A read is not a write, so a GET is never a mismatch here even when it
		// comes from another host
		function bbs_write_origin_mismatch() : bool
		{
			return (bbs_request_method() == "GET" ? false : bbs_source_mismatch());
		}

		function bbs_request_method() : string
		{
			// Empty on the command line, which is how gen_ex_daily.php runs its
			// scripts: those branch on PHP_SAPI instead of coming through here
			return strtoupper((string) ($_SERVER["REQUEST_METHOD"] ?? ""));
		}

		// Answers the envelope the endpoints use, without needing a database
		// connection or a session, so it runs right after their require block
		function bbs_guard_write_origin() : void
		{
			if (!bbs_write_origin_mismatch())
			{
				return;
			}

			header("Content-Type:application/json; charset=utf-8");
			exit(json_encode(array(
				"return" => array(
					"code" => -1,
					// The message channel: a foreign origin is not something the
					// visitor can correct in one of the form fields
					"message" => "请求来源不被允许",
					"errorFields" => array(),
				)
			)));
		}

		// For the pages that acted on a link: a write arrives as a POST, which is
		// what makes the source header above impossible to omit by accident. A
		// script that also runs from the command line calls this in its web branch
		// only, see manage/gen_ex_section.php
		function bbs_guard_write() : void
		{
			if (bbs_request_method() != "POST")
			{
				// No body: this is a page that was linked to, not one a visitor
				// can do anything about
				http_response_code(405);
				header("Allow: POST");
				exit;
			}

			bbs_guard_write_origin();
		}
	}
