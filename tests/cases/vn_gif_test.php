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

	require_once BBS_ROOT . "/lib/vn_gif.inc.php";

	return array(
		"VN_gen_str uses the expected charset and length" => function () {
			assert_same("", VN_gen_str(0), "zero length yields an empty string");
			assert_true(preg_match('/^[0-9A-Za-z]{24}$/', VN_gen_str(24)) === 1, "charset and length must match");
			assert_true(VN_gen_str(24) !== VN_gen_str(24), "consecutive codes must not repeat");
		},
		"VN_gif_display emits a PNG image" => function () {
			if (!function_exists("imagecreate"))
			{
				skip_test("GD extension not available");
			}

			$png = tempnam(sys_get_temp_dir(), "vngif_png_");
			$err = tempnam(sys_get_temp_dir(), "vngif_err_");
			$code = 'require ' . var_export(BBS_ROOT . "/lib/vn_gif.inc.php", true) . '; VN_gif_display("A1b2");';

			exec(escapeshellarg(PHP_BINARY) . " -d display_errors=1 -d log_errors=0 -r " . escapeshellarg($code) .
				" > " . escapeshellarg($png) . " 2> " . escapeshellarg($err), $output, $status);

			$body = file_get_contents($png);
			$errors = file_get_contents($err);
			unlink($png);
			unlink($err);

			assert_same(0, $status, "renderer process must exit cleanly: " . $errors);
			assert_same("", $errors, "renderer process must not write to stderr");
			assert_true(str_starts_with($body, "\x89PNG\r\n\x1a\n"), "output must start with the PNG signature");
			assert_true(strlen($body) > 200, "PNG output is implausibly small");
		},
	);
