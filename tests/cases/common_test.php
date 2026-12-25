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

	return array(
		"common config loads with the expected globals" => function () {
			// The pages load this file with cwd = bbs/ (it includes ../conf/);
			// include at closure scope so the defaults stay test-local.
			chdir(BBS_DIR);
			include __DIR__ . "/../../lib/common.inc.php";

			assert_true(isset($BBS_name) && is_string($BBS_name) && $BBS_name !== "", "BBS_name must be a non-empty string");
			assert_true(isset($BBS_host_name) && is_string($BBS_host_name), "BBS_host_name must be a string");
			assert_true(isset($BBS_exp) && is_array($BBS_exp) && count($BBS_exp) > 0, "BBS_exp must be a non-empty array");
			assert_same(count($BBS_exp), count($BBS_level), "every exp threshold needs a matching level name");
			assert_true(isset($BBS_list_rpp_options) && is_array($BBS_list_rpp_options), "BBS_list_rpp_options must be an array");
			assert_true($BBS_runtime_tz instanceof DateTimeZone, "BBS_runtime_tz must be a DateTimeZone");
			assert_same($BBS_timezone, $BBS_runtime_tz->getName(), "runtime timezone must follow BBS_timezone");
			assert_same($BBS_timezone, date_default_timezone_get(), "common.inc.php must apply BBS_timezone");
		},
	);
