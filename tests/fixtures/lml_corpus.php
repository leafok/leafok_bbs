<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Inputs originally embedded in lib/lml.inc.php's lml_test() harness.
	// They are kept verbatim so their rendered output can be compared against
	// tests/fixtures/lml_corpus_expected.json. After an intentional renderer
	// change, refresh the snapshot with:
	//   LML_REGEN=1 php tests/run_tests.php lml_test
	// and review the resulting diff.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	return array(
		"[left]ABCD[right]EFG",
		"A[u]B[italic]CD[/i]E[/u]F[b]G[/bold]",
		"A[url BC DE]测试a网址[/url]FG",
		"AB[email CDE]F[/eMAil]G01[emaiL]23456[/email]789",
		"A[user DE]BC[/User]FG",
		"[article A B CD]EF[  /article]G[article 789]123[/article]456",
		"A[ image  BCD]EFG",
		"AB[ Flash  CDE ]FG",
		"AB[bwf]CDEFG",
		"[lef]A[rightBCD[right]EF[left[left[]G[left",
		"A[ color  BCD]EF[/color]G[color black]0[/color][color magenta]1[color cyan]23[/color]4[color red]5[/color]6[color yellOw]7[/color]8[color green]9[color blue]0[/color]",
		"A[quote]B[quote]C[quote]D[quote]E[/quote]F[/quote]G[/quote]0[/quote]1[/quote]2[quote]3[/quote]4[/quote]56789",
		": ABCDE[quote]FG\r\nab[/quote]cd[quote]ef[quote]g\r\n: : 012[/quote]345[/quote]6789\nABC[quote]DEFG",
		"\033[1;35;42mABC\033[0mDE\033[334mF\033[33mG\033[12345\033[m",
		"123456",
		"[color red]Red[/color][plain][color blue]Blue[/color][plain]",
		"[color yellow]Yellow[/color][nolml][left][color blue]Blue[/color][right][lml][color red]Red[/color]",
		"[abc][left ][ right ][ colory ][left  \nABCD[left]EFG[right ",
		"ABCD]EFG",
		": : A123456789B123456789C123456789D123456789E123456789F123456789G123456789H123456789I123456789J123456789",
		"\033[0m\033[I             \033[1;32m;,                                           ;,\033[m",
		"\n01234567890123456789012345678901234567890123456789012345678901234567890123456789\n2\n01234567890123456789012345678901234567890123456789012345678901234567890123456789\n4\n5\n",
		"A[012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789]B",
		"[nolml]发信人：feilan.bbs@bbs.sjtu.edu.cn (蓝，本是路人)，信区：cn.bbs.sci.medicine\n" .
			"标  题：Re: 阑尾有益寿延年功能 尾骨是有用的“小尾巴”\n" .
			"发信站：饮水思源\n" .
			"转信站：LeafOK!news.ccie.net.cn!SJTU\n" .
			"\n" .
			"昏\n" .
			"当然是阑尾\n" .
			"【 在 lang (浪子~继续减肥&戒酒) 的大作中提到: 】\n" .
			": 阑尾?\n" .
			": 扁桃体?\n" .
			": 还是尾椎?\n" .
			": 【 在 feilan (蓝，本是路人) 的大作中提到: 】\n" .
			": : -________________-!!!\n" .
			": : 完了\n" .
			": : 我已经割掉了\n" .
			": : 555555555555\n" .
			": : ",
		"[image http://us.ent4.yimg.com/movies.yahoo.com/images/hv/photo/movie_pix/images/hv/photo/movie_pix/]\n",
		"[tag-name-buffer-overflow abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789]\n",
	);
