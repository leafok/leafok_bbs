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

	require_once BBS_ROOT . "/lib/str_process.inc.php";

	return array(
		"str_length counts CJK characters as two columns" => function () {
			assert_same(3, str_length("abc"), "ascii length");
			assert_same(4, str_length("汉字"), "two CJK characters occupy four columns");
			assert_same(3, str_length("a\rb\7c"), "CR and BEL are not counted");
		},
		"str_length can skip ANSI control sequences" => function () {
			assert_same(2, str_length("\033[31mAB\033[0m", true), "colour sequences must not count");
			assert_same(11, str_length("\033[31mAB\033[0m"), "without skipping the raw bytes count");
			assert_same(1, str_length("\033[IX", true), "unsupported CSI commands are skipped");
		},
		"str_length survives a truncated multibyte sequence" => function () {
			assert_same(2, str_length("\xe6\xb1"), "a cut-off CJK sequence still counts as one wide character");
		},
		"split_line wraps ascii text at the width" => function () {
			assert_same("abcd\nef", split_line("abcdef", "", 4), "wrap after four columns");
			assert_same("abcd|ef", split_line("abcdef", "", 4, PHP_INT_MAX, "|"), "custom end-of-line marker");
			assert_same("abc", split_line("abc", "", 0), "width 0 means unlimited");
			assert_same("abc\n", split_line("abc\n"), "a trailing newline is preserved");
		},
		"split_line wraps CJK text by display width" => function () {
			assert_same("汉字\n字", split_line("汉字字", "", 4), "two columns per CJK character");
		},
		"split_line re-applies the prefix on wrapped lines" => function () {
			assert_same("  ab\n  cd\n  ef", split_line("abcdef", "  ", 4), "prefix must be repeated");
		},
		"split_line honours the line limit" => function () {
			assert_same("ab\ncd", split_line("abcdef", "", 2, 2), "wrap-induced lines respect the limit");
			assert_same("a\nb", split_line("a\nb\nc", "", 80, 2), "newline-induced lines respect the limit");
		},
	);
