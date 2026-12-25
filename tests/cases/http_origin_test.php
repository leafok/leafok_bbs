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

	// Only unauthenticated requests are sent, so no endpoint gets past its own
	// login or privilege check and nothing is written. What is being observed is
	// which of the two answers first.
	return array(
		"a cross origin post to a write endpoint is refused" => function () {
			$res = bbs_post("msg_service_send.php", json_encode(array("uid" => 1, "content" => "probe")),
				array("Content-Type: application/json", "Origin: http://origin.test.invalid"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("请求来源不被允许", $body, "a foreign origin is turned away before anything else");
			assert_not_contains("没有登录", $body, "and not with the ordinary login refusal");
		},
		"a cross origin referer is refused the same way" => function () {
			$res = bbs_post("msg_service_send.php", json_encode(array("uid" => 1, "content" => "probe")),
				array("Content-Type: application/json", "Referer: http://origin.test.invalid/send.php"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("请求来源不被允许", $body, "a request with only the referer is checked too");
		},
		"the same request without a source still reaches the login check" => function () {
			$res = bbs_post("msg_service_send.php", json_encode(array("uid" => 1, "content" => "probe")),
				array("Content-Type: application/json"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("没有登录", $body, "a client that sends no source is not blocked here");
			assert_not_contains("请求来源不被允许", $body, "the guard stays silent without a header to judge");
		},
		"an origin that matches the host is accepted" => function () {
			$host = parse_url(BBS_TEST_BASE, PHP_URL_HOST);
			$res = bbs_post("msg_service_send.php", json_encode(array("uid" => 1, "content" => "probe")),
				array("Content-Type: application/json", "Origin: http://$host"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("没有登录", $body, "the same host passes the guard");
		},
		"an origin that differs only in case and port is accepted" => function () {
			$host = parse_url(BBS_TEST_BASE, PHP_URL_HOST);
			$res = bbs_post("msg_service_send.php", json_encode(array("uid" => 1, "content" => "probe")),
				array("Content-Type: application/json", "Origin: http://" . strtoupper($host) . ":80"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("没有登录", $body, "host names compare case insensitively and a port is allowed");
		},
		"the section master endpoint is guarded too" => function () {
			$res = bbs_post("section_service_master.php",
				json_encode(array("sid" => 4, "op" => 1, "username" => "sysadm", "type" => "1")),
				array("Content-Type: application/json", "Origin: http://origin.test.invalid"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("请求来源不被允许", $body, "appointing a master needs a same origin request");
			assert_not_contains("没有权限", $body, "the privilege answer would mean the request was processed");
		},
		"the favourite endpoint keeps redirecting guests to the login page" => function () {
			// Its force_login() comes before the guard, and a redirect is not a
			// write, so the order of the two is the observable behaviour here
			$res = bbs_post("user_service_section_favor.php", json_encode(array("sid_list" => array())),
				array("Content-Type: application/json", "Origin: http://origin.test.invalid"));

			assert_same(302, $res["status"], "a guest is sent to the login page");
			assert_contains("index.php?msg=1&redir=", $res["headers"]["location"] ?? "", "the standard redirect");
		},
		"an endpoint without the bootstrap is guarded by the include alone" => function () {
			$res = bbs_post("article_service_del.php", json_encode(array("aid" => 1, "sid" => 4)),
				array("Content-Type: application/json", "Origin: http://origin.test.invalid"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_contains("请求来源不被允许", $body, "the standalone guard answers for itself");

			$res = bbs_post("article_service_del.php", json_encode(array("aid" => 1, "sid" => 4)),
				array("Content-Type: application/json"));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);
			assert_not_contains("请求来源不被允许", $body, "and stays out of the way otherwise");
		},
	);
