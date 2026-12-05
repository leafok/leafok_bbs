<?php
	// The phone rendering of a section list.
	//
	// It is not the desktop grid squeezed down: the elements carry the meaning (header, main,
	// article, time, footer), the state travels in native form controls, and the page step is a pair
	// of links, so the list is navigable before any script has run.
	//
	// What the desktop shows in this place and this page does not: the column headers - which on the
	// desktop are also the sort links - the section masters, the announcement, the per page count and
	// the keyword box. Their values are still carried through every request, so a phone that arrives
	// with them keeps them; they are simply not offered as controls here.
	//
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	require_once __DIR__ . "/../../../lib/str_process.inc.php";

	function pic_file(string $status) : string
	{
		switch(strtoupper($status))
		{
			case "H":
				$file = "hotclosed.gif";
				break;
			case "M":
				$file = "hotfolder.gif";
				break;
			case "G":
				$file = "star.gif";
				break;
			case "B":
				$file = "settop.gif";
				break;
			default:
				$file = "closed.gif";
		}

		return($file);
	}

	$data = $result_set["data"];

	// every parameter list.php reads, so that a control which only changes one of them still asks for
	// the same page of the same section in the same mode. page is carried although the row of arrows
	// is the only way to change it: toggling 含回复 on page three stays on page three
	$state = array(
		"sid" => $data["sid"],
		"ex" => $data["ex"],
		"reply" => $data["reply"],
		"use_nick" => $data["use_nick"],
		"sort" => $data["sort"],
		"rpp" => $data["rpp"],
		"page" => $data["page"],
	);

	if ($data["search_text"] != "")
	{
		$state["search_text"] = $data["search_text"];
	}

	function m_page_href(array $state, int $page) : string
	{
		$state["page"] = $page;

		return "list.php?" . http_build_query($state);
	}

	$section_scope = ($data["ex"] ? "文摘区" : "讨论区");
	$css_file = get_theme_file('css/default');

	// the breadcrumb and the account line (登录 / 用户名 退出 / 发帖) are not printed here: the phone
	// header is the three controls below and nothing else. They stay on the desktop list, and
	// main.php still carries the way in and out for a phone visitor.
	$reply_checked = ($data["reply"] ? " checked" : "");

	// the shared option list is built for a desktop picker that a script guards: its separator rows
	// are ordinary options, a class row carrying a negative value and the hint row carrying zero.
	// Submitting one of those is not a section switch - sid=0 answers the json envelope "版块不存在"
	// and sid=-14 is refused the listing and bounced to the login page - so here they are disabled,
	// which keeps them out of both the auto submit and the 转到 button, and only the section being
	// read is marked selected
	$section_options = preg_replace_callback('/<option value="(-?\d+)">/',
		function (array $m) use ($data) : string {
			$sid = intval($m[1]);

			return '<option value="' . $sid . '"' .
				($sid > 0 ? "" : " disabled") .
				($sid == intval($data["sid"]) ? " selected" : "") . '>';
		},
		(string) $data["section_select_options"]);

	// the footer's three lines: which layout is in use and the link out of it, who owns the
	// software, and what this request cost - the same figures the shared footer prints
	$switch_links = theme_switch_links();
	$page_cost = round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000, 2);
	$lml_cost = (defined("_BBS_LML_LIB_") && isset($lml_total_exec_duration) && $lml_total_exec_duration > 0) ?
		("，LML渲染使用" . round($lml_total_exec_duration * 1000, 2) . "毫秒") : "";

	// the step is two arrows and the count between them: the words 上一页 and 下一页 cost more width
	// than the row has, and the count says the same thing in four characters
	$prev_link = ($data["page"] > 1) ?
		'<a class="s8" rel="prev" href="' . m_page_href($state, $data["page"] - 1) . '">◀</a>' :
		'<span class="m_off">◀</span>';
	$next_link = ($data["page"] < (int) $data["page_total"]) ?
		'<a class="s8" rel="next" href="' . m_page_href($state, $data["page"] + 1) . '">▶</a>' :
		'<span class="m_off">▶</span>';

	echo <<<HTML
	<!DOCTYPE html>
	<html lang="zh-CN">
	<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<title>{$data["section_title"]}——{$section_scope}</title>
	<link rel="stylesheet" href="{$css_file}" type="text/css">
	</head>
	<body>
	<header class="m_head">
		<nav class="m_bar">
			<form action="list.php" method="get" id="change_page" name="change_page">
	HTML;

	foreach ($state as $name => $value)
	{
		// the select and the checkbox below are the controls for sid and reply, so those two are not
		// mirrored here as well - a form that sends a name twice picks one of them at random
		if ($name == "sid" || $name == "reply")
		{
			continue;
		}

		$h_value = htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML401, 'UTF-8');

		echo <<<HTML
				<input type="hidden" name="{$name}" value="{$h_value}">
		HTML;
	}

	echo <<<HTML
				<label class="m_section"><span class="m_label">版块</span>
					<select name="sid" onchange="this.form.submit()">
						{$section_options}
					</select>
				</label>
				<label class="m_mode"><input type="checkbox" name="reply" value="1"{$reply_checked} onchange="this.form.submit()">含回复</label>
			</form>
			<p class="m_pages">{$prev_link} {$data['page']}/{$data['page_total']} {$next_link}</p>
		</nav>
	</header>
	<main class="m_list">
	HTML;

	foreach ($data["articles"] as $article)
	{
		$status = ($article["ontop"] ? "B" : ($article["gen_ex"] ? "G" : ($article["excerption"] ? "M" : ($article["reply_count"] < 10 ? "N" : "H"))));
		$status = ($article["visited"] ? strtolower($status) : strtoupper($status));

		// the status letters the desktop prints after a title (G, M, H shown as N, and the x of a
		// locked thread) are not printed here: the icon above is the state, and the row is the title
		// and its author and time
		$status_pic = pic_file($status);
		$title = split_line(htmlspecialchars($article["title"], ENT_HTML401, 'UTF-8'), "", 50, 2, "<br />");
		$user_viewable = (isset($data["author_list"][$article["uid"]]) ? "true" : "false");
		$name = htmlspecialchars(($data["use_nick"] ? $article["nickname"] : $article["username"]), ENT_HTML401, 'UTF-8');
		$name_alt = htmlspecialchars(($data["use_nick"] ? $article["username"] : $article["nickname"]), ENT_QUOTES, 'UTF-8');

		$transship_info = ($article["transship"]) ? '<span class="m_trans">[转]</span>' : "";

		$sub_dt = $article["sub_dt"];

		echo <<<HTML
			<article class="m_art">
				<a class="m_art_xml" href="view_article.php?tn=xml&amp;rpp=20&amp;id={$article['aid']}&amp;ex={$data['ex']}#{$article['aid']}" title="以精华格式阅读"><img src="images/{$status_pic}" width="16" height="16" alt="状态"></a>
				<h2 class="m_art_title"><a class="s0" href="view_article.php?id={$article['aid']}&amp;ex={$data['ex']}#{$article['aid']}" title="文章长度：{$article['length']}字">
					<img src="images/expression/{$article['icon']}.gif" width="16" height="16" alt="">{$transship_info}{$title}</a></h2>
				<p class="m_art_by"><a class="s2" href="view_user.php?uid={$article['uid']}" onclick="return {$user_viewable}" title="{$name_alt}">{$name}</a>
					<time datetime="{$sub_dt->format('c')}">{$sub_dt->format('Y-m-d H:i')}</time></p>
			</article>
		HTML;
	}

	echo <<<HTML
	</main>
	<footer class="m_foot">
		<p class="m_switch">{$switch_links}</p>
		<p class="m_copy">Copyright &copy; {$BBS_copyright_duration} <a class="s8" href="/">{$BBS_name}({$BBS_host_name})</a> All Rights Reserved</p>
		<p class="m_cost">页面运行使用{$page_cost}毫秒{$lml_cost}</p>
	</footer>
	</body>
	</html>
	HTML;
