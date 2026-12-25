<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit;
	}

	require_once BBS_ROOT . "/lib/origin.inc.php";

	// Runs bbs_write_origin_mismatch() against a synthetic request and puts the
	// real server variables back afterwards
	function origin_probe(array $server) : bool
	{
		$saved = $_SERVER;
		$_SERVER = $server;
		$mismatch = bbs_write_origin_mismatch();
		$_SERVER = $saved;

		return $mismatch;
	}

	// bbs_source_mismatch() has no method of its own to excuse, so the same
	// request can be a mismatch here and not in origin_probe()
	function source_probe(array $server) : bool
	{
		$saved = $_SERVER;
		$_SERVER = $server;
		$mismatch = bbs_source_mismatch();
		$_SERVER = $saved;

		return $mismatch;
	}

	function method_probe(array $server) : string
	{
		$saved = $_SERVER;
		$_SERVER = $server;
		$method = bbs_request_method();
		$_SERVER = $saved;

		return $method;
	}

	// bbs_guard_write() answers and exits, which a case in this process cannot
	// survive, so it runs in one of its own and reports what that one printed
	function guard_probe(array $server) : string
	{
		$code = "require_once " . var_export(BBS_ROOT . "/lib/origin.inc.php", true) . ";"
			. ' $_SERVER = ' . var_export($server, true) . ";"
			. ' bbs_guard_write(); echo "REACHED";';

		$cmd = escapeshellarg(PHP_BINARY)
			. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
			. escapeshellarg($code) . " 2>&1";

		$output = array();
		exec($cmd, $output);

		return implode("", $output);
	}

	return array(
		"GET requests are never a mismatch" => function () {
			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "GET",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "http://origin.test.invalid",
			)), "a GET is not a write and is not judged here");
		},
		"a post from the same host is accepted" => function () {
			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "example.com:8080",
				"HTTP_ORIGIN" => "http://example.com",
			)), "scheme and port do not matter");

			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "Example.COM:80",
				"HTTP_ORIGIN" => "http://example.com",
			)), "the host compares case insensitively");
		},
		"a post from another host is refused" => function () {
			assert_same(true, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "http://origin.test.invalid",
			)), "a foreign Origin is a mismatch");

			assert_same(true, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "example.com",
				"HTTP_REFERER" => "http://origin.test.invalid/send.php",
			)), "the Referer is used when Origin is absent");
		},
		"an ipv6 host is compared with its brackets intact" => function () {
			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "[::1]:8099",
				"HTTP_ORIGIN" => "http://[::1]:8080",
			)), "the host of [::1]:8099 is [::1], not [");
		},
		"an opaque origin is refused" => function () {
			assert_same(true, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "null",
			)), "a sandboxed origin cannot name this host");
		},
		"a request with no source is left to the endpoint" => function () {
			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "example.com",
			)), "no header to judge, so the endpoint's own checks decide");
		},
		"the source alone is judged without the method" => function () {
			assert_same(true, source_probe(array(
				"REQUEST_METHOD" => "GET",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "http://origin.test.invalid",
			)), "a read from another host is still from another host");

			assert_same(false, source_probe(array(
				"REQUEST_METHOD" => "GET",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "http://example.com",
			)), "the same host reads as itself");
		},
		"the method is read whichever way the server wrote it" => function () {
			assert_same("POST", method_probe(array("REQUEST_METHOD" => "post")),
				"the check is not defeated by a lowercase method");

			assert_same("", method_probe(array()),
				"a command line run has no method, which is why those scripts keep the guard in their web branch");

			assert_same(false, origin_probe(array(
				"REQUEST_METHOD" => "get",
				"HTTP_HOST" => "example.com",
				"HTTP_ORIGIN" => "http://origin.test.invalid",
			)), "a lowercase GET is still a read and so still excused");
		},
		"the write gate only lets a post from this site through" => function () {
			assert_same("REACHED", guard_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "www-dev.wk",
				"HTTP_ORIGIN" => "http://www-dev.wk",
			)), "the form on the list page reaches the endpoint");

			assert_same("", guard_probe(array(
				"REQUEST_METHOD" => "GET",
				"HTTP_HOST" => "www-dev.wk",
			)), "a request without a post body is refused before anything is read");

			assert_same("", guard_probe(array(
				"HTTP_HOST" => "www-dev.wk",
			)), "a command line run is refused, so those scripts guard their web branch only");

			$foreign = guard_probe(array(
				"REQUEST_METHOD" => "POST",
				"HTTP_HOST" => "www-dev.wk",
				"HTTP_ORIGIN" => "http://origin.test.invalid",
			));
			assert_not_contains("REACHED", $foreign, "a post from another host is stopped here");

			// The guard prints the envelope the endpoints use, with the reason in the
			// message channel a client already shows
			$envelope = json_decode($foreign, true);
			assert_same(-1, $envelope["return"]["code"] ?? null, "the refusal carries the failure code");
			assert_same("请求来源不被允许", $envelope["return"]["message"] ?? "", "and tells the visitor why");
		},
	);
