<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-FileContributor: 2026 老黑噜 <51919849+ytht@users.noreply.github.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	require_once __DIR__ . "/../../../lib/lml.inc.php";
	require_once __DIR__ . "/../../../lib/str_process.inc.php";

	$section_scope = ($result_set["data"]["ex"] ? "文摘区" : "讨论区");
	$css_file = get_theme_file('css/h5');

	$sid = $result_set["data"]["sid"];
	$page = $result_set["data"]["page"];
	$page_total = $result_set["data"]["page_total"];
	$section_title_h = htmlspecialchars((string) $result_set["data"]["section_title"], ENT_QUOTES, 'UTF-8');
	$class_title_h = htmlspecialchars((string) $result_set["data"]["class_title"], ENT_QUOTES, 'UTF-8');
	$redir_h = htmlspecialchars((string) $result_set["data"]["redir"], ENT_QUOTES, 'UTF-8');
	$search_text_h = htmlspecialchars((string) $result_set["data"]["search_text"], ENT_QUOTES, 'UTF-8');

	$top_right_info = "";
	if ($_SESSION["BBS_uid"] == 0)
	{
		$top_right_info = '<a href="index.php?redir=' . $redir_h . '">登录</a>';
	}
	else
	{
		if ($_SESSION["BBS_new_msg"] > 0)
		{
			$top_right_info .= '<a href="msg_read.php">' . $_SESSION["BBS_new_msg"] . ' 封新信件</a>';
		}
		$top_right_info .= '<a href="update_pref.php">' .
			htmlspecialchars((string) $_SESSION["BBS_username"], ENT_QUOTES, 'UTF-8') .
			'</a><a href="logout.php">退出</a>';
	}

	$section_master_info = "";
	foreach ($result_set["data"]["section_masters"] as $master)
	{
		$section_master_info .= '<a href="view_user.php?uid=' . $master["uid"] . '">' .
			htmlspecialchars((string) $master["username"], ENT_QUOTES, 'UTF-8') . '</a> ';
	}

	$announcement_info = "";
	if ($result_set["data"]["announcement"] != "")
	{
		$annoucement = LML($result_set["data"]["announcement"], 100);
		$announcement_info = '<div class="h5-block h5-announce"><h3>◆ 本版公告</h3><pre>' . $annoucement . '</pre></div>';
	}

	$article_op_bar = "";
	if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST))
	{
		$article_op_bar .= '<a href="article_post.php?sid=' . $sid . '">发帖</a>';
	}

	$scope_switch = ($result_set["data"]["ex"] ? "讨论区" : "文摘区");
	$reply_switch = ($result_set["data"]["reply"] ? "主题" : "普通");

	$article_op_bar .= '<a href="" onclick="return ch_ex(' . ($result_set["data"]["ex"] ? 0 : 1) . ')">' . $scope_switch . '</a>' .
		'<a href="/gen_ex/' . $sid . '/" target="_blank">精华区</a>' .
		'<a href="" onclick="return ch_reply(' . ($result_set["data"]["reply"] ? 0 : 1) . ')">' . $reply_switch . '</a>' .
		'<a href="" onclick="return use_nick(' . ($result_set["data"]["use_nick"] ? 0 : 1) . ')">用户名/昵称</a>' .
		'<a href="" onclick="return ch_sort(\'topic\')">按主题</a>' .
		'<a href="" onclick="return ch_sort(\'hot\')">按人气</a>' .
		'<a href="" onclick="return ch_sort(\'reply\')">按回复</a>';

	$rpp_options = "";
	foreach ($BBS_list_rpp_options as $v)
	{
		$selected = ($v == $result_set["data"]["rpp"] ? "selected" : "");
		$rpp_options .= '<option value="' . $v . '" ' . $selected . '>' . $v . '</option>';
	}

	echo <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>{$section_title_h}——{$section_scope}</title>
<link rel="stylesheet" href="{$css_file}">
<script type="text/javascript">
function ch_page(page)
{
	document.change_page.page.value = page;
	document.change_page.submit();
	return false;
}

function ch_rpp()
{
	document.change_page.page.value = Math.floor((document.change_page.page.value - 1) * {$result_set["data"]["rpp"]} / document.change_page.rpp.value) + 1;
	document.change_page.submit();
	return false;
}

function ch_sect(sid)
{
	if (sid > 0)
	{
		document.change_page.sid.value = sid;
		document.change_page.page.value = 1;
		document.change_page.submit();
	}
	return false;
}

function ch_ex(ex)
{
	document.change_page.ex.value = ex;
	document.change_page.submit();
	return false;
}

function ch_reply(reply)
{
	document.change_page.reply.value = reply;
	document.change_page.submit();
	return false;
}

function use_nick(use)
{
	document.change_page.use_nick.value = use;
	document.change_page.submit();
	return false;
}

function ch_sort(type)
{
	document.change_page.sort.value = type;
	document.change_page.submit();
	return false;
}

window.addEventListener("load", () => {
	var s = document.change_section.sid;
	for (i = 0; i < s.options.length; i++)
	{
		if (s.options[i].value == {$sid})
		{
			s.selectedIndex = i;
			break;
		}
	}
});
</script>
</head>
<body>
<div class="topbar">
	<a class="back" href="main.php?sid={$sid}"><svg viewBox="0 0 24 24"><path d="M15.5 4.5L8 12l7.5 7.5 1.4-1.4L10.8 12l6.1-6.1z" fill="currentColor"/></svg></a>
	<a class="brand" href="list.php?sid={$sid}">{$section_title_h}</a>
	<div class="actions">{$top_right_info}<a href="search_form_v2.php?sid={$sid}">搜索</a></div>
</div>
<div class="page">
{$announcement_info}
<div class="h5-boardline">{$class_title_h} / {$section_title_h} · {$section_scope} · 版主：{$section_master_info}</div>
<div class="h5-tools">{$article_op_bar}</div>
HTML;

	foreach ($result_set["data"]["articles"] as $article)
	{
		$title = htmlspecialchars((string) $article["title"], ENT_QUOTES, 'UTF-8');
		$name = htmlspecialchars((string) ($result_set["data"]["use_nick"] ? $article["nickname"] : $article["username"]), ENT_QUOTES, 'UTF-8');
		$name_alt = htmlspecialchars((string) ($result_set["data"]["use_nick"] ? $article["username"] : $article["nickname"]), ENT_QUOTES, 'UTF-8');
		$user_viewable = (isset($result_set["data"]["author_list"][$article["uid"]]) ? "true" : "false");
		$last_reply_name = htmlspecialchars((string) ($result_set["data"]["use_nick"] ? $article["last_reply_nickname"] : $article["last_reply_username"]), ENT_QUOTES, 'UTF-8');
		$top_tag = ($article["ontop"] ? '<span class="top-tag">置顶</span>' : '');
		$lock_tag = ($article["lock"] ? '<span class="top-tag">锁定</span>' : '');
		$transship_tag = ($article["transship"] ? '<span class="h5-quiet">[转]</span> ' : '');
		$author_link = '<a href="view_user.php?uid=' . $article["uid"] . '" onclick="return ' . $user_viewable . '" title="' . $name_alt . '">' . $name . '</a>';
		$last_dt = ($article["last_reply_dt"] instanceof DateTimeInterface ? $article["last_reply_dt"]->format("m-d H:i") : "");
		$last_reply_info = ($last_reply_name !== "" ? '<span>最后回复：' . $last_reply_name . '</span>' : '');

		// A card must not be an <a>: the author link in .meta would close the
		// outer <a> early (HTML forbids nested anchors) and tear the white
		// block in two. Use a div plus a stretched link on the title instead.
		echo '<div class="post-item">' .
			'<div class="pt"><a class="pt-link" href="view_article.php?id=' . $article["aid"] .
			'&amp;ex=' . $result_set["data"]["ex"] . '#' . $article["aid"] . '">' .
			$top_tag . $lock_tag . $transship_tag . $title . '</a></div>' .
			'<div class="meta"><span>' . $author_link . '</span>' .
			'<span class="reply-count">' . $article["reply_count"] . ' 回复</span>' .
			'<span>' . $last_dt . '</span></div>' .
			'<div class="meta meta-sub"><span>' . $article["view_count"] . ' 浏览</span>' .
			$last_reply_info . '</div>' .
			'</div>';
	}

	if (!$result_set["data"]["articles"])
	{
		echo '<div class="tip">本版暂无帖子</div>';
	}

	echo '<div class="pager">';
	if ($page > 1)
	{
		echo '<button onclick="return ch_page(1)">首页</button>' .
			'<button onclick="return ch_page(' . ($page - 1) . ')">上一页</button>';
	}
	else
	{
		echo '<button disabled>首页</button><button disabled>上一页</button>';
	}
	echo '<span>' . $page . ' / ' . $page_total . '</span>';
	if ($page < $page_total)
	{
		echo '<button onclick="return ch_page(' . ($page + 1) . ')">下一页</button>' .
			'<button onclick="return ch_page(' . $page_total . ')">尾页</button>';
	}
	else
	{
		echo '<button disabled>下一页</button><button disabled>尾页</button>';
	}
	echo '</div>';

	// The classic view drives every switch through document.change_page.* and
	// document.change_section.sid. Keep the form names, ids and fields intact.
	echo '<div class="h5-form-row"><form action="list.php" method="get" id="change_page" name="change_page">' .
		'<input type="hidden" id="sid" name="sid" value="' . $sid . '">' .
		'<input type="hidden" id="reply" name="reply" value="' . $result_set["data"]["reply"] . '">' .
		'<input type="hidden" id="ex" name="ex" value="' . $result_set["data"]["ex"] . '">' .
		'<input type="hidden" id="use_nick" name="use_nick" value="' . $result_set["data"]["use_nick"] . '">' .
		'<input type="hidden" id="sort" name="sort" value="' . htmlspecialchars((string) $result_set["data"]["sort"], ENT_QUOTES, 'UTF-8') . '">' .
		'每页 <select size="1" id="rpp" name="rpp" onchange="ch_rpp()">' . $rpp_options . '</select> 篇' .
		'第 <input id="page" name="page" value="' . $page . '" style="width:36px"> 页' .
		'<input type="text" id="search_text" name="search_text" value="' . $search_text_h . '" size="12" placeholder="本版查找">' .
		'<button type="submit">查找</button>' .
		'<a href="search_form_v2.php?sid=' . $sid . '">高级</a>' .
		'</form></div>';

	// the shared option list carries class separators as ordinary options; the
	// helper disables them so a reader cannot jump to a negative cid
	echo '<div class="h5-form-row"><form action="" method="get" id="change_section" name="change_section">' .
		'跳转版面 <select size="1" id="sid" name="sid" onchange="ch_sect(this.value);">' .
		section_list_choices((string) $result_set["data"]["section_select_options"]) . '</select></form></div>';

	// the theme's one footer, reached through the shared file so a borrowed page and this page print
	// the same lines; $h5_own_nav keeps the account links off a page that has its own navigation
	$h5_own_nav = true;
	include __DIR__ . "/../../foot.inc.php";

	echo '</div></body></html>';
