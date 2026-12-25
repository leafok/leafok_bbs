<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// The phone rendering of one topic: the article and its replies as a list of cards.
	//
	// Each card is three parts in the order a reader wants them - who wrote it, what it says and
	// when, then the text - and the page around it carries only the way back, the way to the next
	// topic and the way to the next page of replies. Everything the desktop offers from this screen
	// besides that (快速回复, 收藏, the excerpt path selector, the source address, the management
	// links) is not printed here; the values still travel in the links, so a request that arrives
	// with them is answered the same way.
	//
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	require_once __DIR__ . "/../../../lib/lml.inc.php";
	require_once __DIR__ . "/../../../lib/str_process.inc.php";
	require_once __DIR__ . "/../../user_level.inc.php";

	$data = $result_set["data"];

	$title = htmlspecialchars($data["title"], ENT_HTML401, 'UTF-8');
	$section_title_h = htmlspecialchars((string) $data["section_title"], ENT_HTML401, 'UTF-8');
	$css_file = get_theme_file('css/default');

	// the topic, the section it is in and the mode it was asked for: a step in the reply list has to
	// keep all three, or the next page is a different conversation
	$state = array(
		"id" => $data["id"],
		"ex" => $data["ex"],
		"trash" => $data["trash"],
		"rpp" => $data["rpp"],
	);

	function a_page_href(array $state, int $page) : string
	{
		$state["page"] = $page;

		return "view_article.php?" . http_build_query($state);
	}

	$prev_link = ($data["page"] > 1) ?
		'<a class="s8" rel="prev" href="' . a_page_href($state, $data["page"] - 1) . '">◀</a>' :
		'<span class="a_off">◀</span>';
	$next_link = ($data["page"] < (int) $data["page_total"]) ?
		'<a class="s8" rel="next" href="' . a_page_href($state, $data["page"] + 1) . '">▶</a>' :
		'<span class="a_off">▶</span>';

	// the two topic links are the desktop's, with the desktop's targets
	$topic_nav = '<a class="s2" href="list.php?sid=' . intval($data["sid"]) . '&amp;ex=' . intval($data["ex"]) .
		'">' . $section_title_h . '</a>';

	if ($previous_id > 0)
	{
		$topic_nav .= ' <a class="s2" rel="prev" href="view_article.php?id=' . intval($previous_id) .
			'&amp;ex=' . intval($data["ex"]) . '&amp;trash=' . intval($data["trash"]) . '">上一主题</a>';
	}

	if ($next_id > 0)
	{
		$topic_nav .= ' <a class="s2" rel="next" href="view_article.php?id=' . intval($next_id) .
			'&amp;ex=' . intval($data["ex"]) . '&amp;trash=' . intval($data["trash"]) . '">下一主题</a>';
	}

	echo <<<HTML
	<!DOCTYPE html>
	<html lang="zh-CN">
	<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<title>{$title}</title>
	<link rel="stylesheet" href="{$css_file}" type="text/css">
	</head>
	<body>
	<header class="a_head">
		<p class="a_nav">{$topic_nav}</p>
		<h1 class="a_subject">{$title}<span class="a_count">{$data["reply_count"]}篇回复</span></h1>
	</header>
	<main class="a_list">
	HTML;

	foreach ($data["articles"] as $article)
	{
		$username = htmlspecialchars($article["username"], ENT_HTML401, 'UTF-8');
		$nickname = htmlspecialchars($article["nickname"], ENT_HTML401, 'UTF-8');
		$title_f = split_line(htmlspecialchars($article["title"], ENT_HTML401, 'UTF-8'), "", 65, 2, "<br />");
		$content_f = LML($article["content"], 80);
		$level = user_level($article["exp"]);
		$sub_dt = $article["sub_dt"];

		$state_class = ($article["visible"] ? "" : " a_deleted");

		$transship_info = ($article["transship"]) ? '<span class="a_trans">[转载]</span>' : "";

		// the attachments belong to the text: a phone reader scrolls the card and finds them at the
		// end of it. The management link the desktop prints beside each one is left out, because that
		// link only works through the script the desktop page carries.
		$atta_list = "";
		foreach ($article["attachments"] as $attachment)
		{
			$filename_h = htmlspecialchars($attachment["filename"], ENT_HTML401, 'UTF-8');
			$check_info = ($attachment["check"] ? "" : '<span class="a_pending">未审核</span>');

			$atta_list .= '<p class="a_atta"><a class="s2" href="dl_file.php?aid=' . intval($attachment["aid"]) . '">' .
				$filename_h . '</a> (' . intval($attachment["size"]) . '字节)' . $check_info . '</p>';

			if ($attachment["check"])
			{
				$ext = strtolower(pathinfo($attachment["filename"], PATHINFO_EXTENSION));

				if (in_array($ext, array("bmp", "gif", "jpg", "jpeg", "png", "tif", "tiff")))
				{
					$atta_list .= '<p class="a_atta_img"><img class="auto_adjust" src="dl_file.php?aid=' .
						intval($attachment["aid"]) . '" alt="' . $filename_h . '"></p>';
				}
			}
		}

		echo <<<HTML
			<article class="a_art{$state_class}">
				<p class="a_who"><a class="s2" href="view_user.php?uid={$article['uid']}">{$username}</a>
					<span class="a_nick">{$nickname}</span>
					<span class="a_level">{$level}</span></p>
				<h2 class="a_title"><img src="images/expression/{$article['icon']}.gif" width="16" height="16" alt="">{$transship_info}{$title_f}
					<time datetime="{$sub_dt->format('c')}">{$sub_dt->format('Y-m-d H:i')}</time></h2>
				<div class="a_body"><pre class="a_text">{$content_f}</pre>{$atta_list}</div>
			</article>
		HTML;
	}

	echo <<<HTML
	</main>
	HTML;

	// the replies are walked with the same two arrows the list header uses, and the theme's footer -
	// which layout this is, who owns the software, what the request cost - follows under them
	echo <<<HTML
		<nav class="a_pages">{$prev_link} {$data['page']}/{$data['page_total']} {$next_link}</nav>
	HTML;

	include __DIR__ . "/foot.inc.php";

	echo <<<HTML
	</body>
	</html>
	HTML;
