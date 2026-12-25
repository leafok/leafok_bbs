<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The phone home page: who is reading, what their account may do, and the three lists the
	// desktop puts in its middle column - the notices on the shelf, the hot posts, the newest posts -
	// followed by the section picker the section pages use.
	//
	// The desktop's left menu, its 管理团队 / 本站站规 / 站内搜索 / 精华区 / 访问统计 blocks and the
	// scrolling notice bar are not printed here; the notices are given as a list instead of a
	// marquee, because a phone has no spare width and no hover to stop the scroll with.
	//
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	$data = $result_set["data"];
	$css_file = get_theme_file('css/default');

	$hello = "";

	if (!$data["logged_in"])
	{
		$hello = '<a class="s2" href="index.php">登录</a>';
	}
	else
	{
		$hello = '欢迎回来 <span class="g_user">' .
			htmlspecialchars((string) $data["username"], ENT_HTML401, 'UTF-8') . '</span>';

		if ($data["new_msg"] > 0)
		{
			$hello = '<a class="s6" href="msg_read.php">' . intval($data["new_msg"]) . '封新信件</a> ' . $hello;
		}

		$hello .= ' <a class="s6" href="logout.php">退出</a>';
	}

	// a ternary cannot be written inside the interpolated form, so the note is decided here
	$state_note = ($data["can_post"] ? "" : "仅限浏览");

	// A disabled option may still be the one shown, and the reader cannot land back on it, so the row
	// satisfies both at once - and its value is empty so that even a submit that somehow carries it
	// names no section.
	$section_options = str_replace('<option value="0" disabled>', '<option value="" disabled selected>',
		section_list_choices((string) $data["section_select_options"]));

	echo <<<HTML
	<!DOCTYPE html>
	<html lang="zh-CN">
	<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<title>欢迎光临{$BBS_name}</title>
	<link rel="stylesheet" href="{$css_file}" type="text/css">
	</head>
	<body>
	<header class="g_head">
		<p class="g_hello">{$hello}</p>
	</header>
	<main class="g_main">
		<section class="g_status">
			<h2 class="g_block">用户状态</h2>
			<p class="g_level">{$data["levelname"]}</p>
			<p class="g_note">{$state_note}</p>
		</section>
	HTML;

	// the same three lists the desktop prints, in the same order and with the same marks, each as a
	// list rather than as the rows of a table - the notices have no mark on the desktop either
	$blocks = array(
		"onshelf" => array("公告栏", "", $data["onshelf"]),
		"hotspots" => array("本站热点", "images/hotclosed.gif", $data["hotspots"]),
		"latest" => array("最新发帖", "images/new1.gif", $data["latest"]),
	);

	foreach ($blocks as $name => $block)
	{
		list($title, $mark, $rows) = $block;

		if (count($rows) == 0)
		{
			continue;
		}

		$mark_img = ($mark == "") ? "" : '<img src="' . $mark . '" alt="">';

		echo <<<HTML
			<section class="g_{$name}">
				<h2 class="g_block">{$title}{$mark_img}</h2>
				<ul class="g_list">
		HTML;

		foreach ($rows as $row)
		{
			// the onshelf rows carry the day they went up and no section, the other two the section
			// they came from and no day - the desktop prints the same difference
			$lead = isset($row["dt"]) ? '<time datetime="' . $row["dt"] . '">' . $row["dt"] . '</time>' :
				'<span class="g_from">' . $row["s_title"] . '</span>';

			echo <<<HTML
						<li class="g_item">{$lead}<a class="s2" href="view_article.php?id={$row['aid']}">{$row["title"]}</a></li>
			HTML;
		}

		echo <<<HTML
				</ul>
			</section>
		HTML;
	}

	echo <<<HTML
		<section class="g_sections">
			<h2 class="g_block">进入版块</h2>
			<form action="list.php" method="get">
				<select name="sid" onchange="this.form.submit()">
					{$section_options}
				</select>
			</form>
		</section>
	</main>
	HTML;

	include __DIR__ . "/foot.inc.php";

	echo <<<HTML
	</body>
	</html>
	HTML;
