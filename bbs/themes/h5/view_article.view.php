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
	require_once __DIR__ . "/../../user_level.inc.php";

	$title = htmlspecialchars((string) $result_set["data"]["title"], ENT_HTML401, 'UTF-8');
	$section_scope = ($result_set["data"]["ex"] ? "文摘区" : "讨论区");
	$section_title_h = htmlspecialchars((string) $result_set["data"]["section_title"], ENT_QUOTES, 'UTF-8');
	$css_file = get_theme_file('css/h5');

	$sid = $result_set["data"]["sid"];
	$aid = $result_set["data"]["id"];
	$page = $result_set["data"]["page"];
	$page_total = $result_set["data"]["page_total"];

	// Navigation keeps the same links and privilege checks as the classic view.
	$navigator_bar = '<a href="main.php?sid=' . $sid . '">首页</a> &gt; ' .
		'<a href="list.php?sid=' . $sid . '">' . $section_title_h . '</a> &gt; ' .
		'<a href="list.php?sid=' . $sid . '&ex=' . $result_set["data"]["ex"] . '">' . $section_scope . '</a> ';

	if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) && (!$result_set["data"]["lock"]))
	{
		$navigator_bar .= '<a href="article_post.php?reply_id=' . $aid . '&quote=0">[快速回复]</a> ';
	}
	if (isset($previous_id) && $previous_id > 0)
	{
		$navigator_bar .= '<a href="view_article.php?id=' . $previous_id . '&ex=' . $result_set["data"]["ex"] .
			'&trash=' . $result_set["data"]["trash"] . '">[上一主题]</a> ';
	}
	if (isset($next_id) && $next_id > 0)
	{
		$navigator_bar .= '<a href="view_article.php?id=' . $next_id . '&ex=' . $result_set["data"]["ex"] .
			'&trash=' . $result_set["data"]["trash"] . '">[下一主题]</a>';
	}

	// The excerpt-directory selector is wired to set_ex_dir() through #ex_dir.
	$ex_dir_selector = "";
	if ($result_set["data"]["excerption"] && $page == 1 && $_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S))
	{
		$option_non_ex_checked = ($result_set["data"]["fid"] == -1 ? "selected" : "");
		$option_root_checked = ($result_set["data"]["fid"] == 0 ? "selected" : "");
		$ex_dir_selector .= '<span id="err_msg_ex_dir" name="err_msg"></span>' .
			'<select id="ex_dir" name="ex_dir" size="1">' .
			'<option value="-1" ' . $option_non_ex_checked . '>[不属于精华区]</option>' .
			'<option value="0" ' . $option_root_checked . '>(根目录)</option>';
		foreach ($result_set["data"]["section_ex_dirs"] as $section_ex_dir)
		{
			$option_checked = ($result_set["data"]["fid"] == $section_ex_dir["fid"] ? "selected" : "");
			$ex_dir_selector .= '<option value="' . $section_ex_dir["fid"] . '" ' . $option_checked . '>' .
				htmlspecialchars((string) $section_ex_dir["dir"], ENT_QUOTES, 'UTF-8') . '(' .
				htmlspecialchars((string) $section_ex_dir["name"], ENT_QUOTES, 'UTF-8') . ')</option>';
		}
		$ex_dir_selector .= '</select>';
	}
	else if ($result_set["data"]["fid"] >= 0)
	{
		$ex_dir_selector .= '<a href="/gen_ex/' . $sid . '/' . $result_set["data"]["ex_dir"] . '" target="_blank">' .
			htmlspecialchars((string) $result_set["data"]["ex_dir"], ENT_QUOTES, 'UTF-8') . '(' .
			htmlspecialchars((string) $result_set["data"]["ex_name"], ENT_QUOTES, 'UTF-8') . ')</a>';
	}

	$rpp_options = "";
	foreach ($BBS_view_rpp_options as $v)
	{
		$selected = ($v == $result_set["data"]["rpp"] ? "selected" : "");
		$rpp_options .= '<option value="' . $v . '" ' . $selected . '>' . $v . '</option>';
	}

	echo <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>{$title}</title>
<link rel="stylesheet" href="{$css_file}">
<script src="/node_modules/axios/dist/axios.min.js"></script>
<script src="/node_modules/jquery/dist/jquery.min.js"></script>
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

function refresh_err_msg(errorFieldMap)
{
	document.getElementsByName("err_msg").forEach(element => {
		element.innerHTML = (errorFieldMap.has(element.id) ? errorFieldMap.get(element.id) : "");
	});
}

function upload_del(id)
{
	if (window.confirm('真的要删除吗？') == false)
	{
		return false;
	}

	instance.post('upload_service_del.php', {
		aid: id,
	})
	.then(function (response) {
		var ret = response.data;
		var errorFieldMap = new Map();
		switch (ret.return.code)
		{
			case 0:
			case 1:
				document.getElementById("attachment_" + id).style.display = "none";
				refresh_err_msg(errorFieldMap);
				break;
			case -1:
				errorFieldMap.set("err_msg_attachment_" + id, ret.return.message);
				refresh_err_msg(errorFieldMap);
				break;
			case -2:
				errorFieldMap.set("err_msg_attachment_" + id, "内部错误<br />");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
		}
	})
	.catch(function (error) {
		console.log(error);
	});

	return false;
}

function article_op(op_type, id, set, confirm = false)
{
	var opService = new Map([
		["delete", "article_service_del.php"],
		["restore", "article_service_restore.php"],
		["excerption", "article_service_excerption.php"],
		["ontop", "article_service_ontop.php"],
		["lock", "article_service_lock.php"],
		["transship", "article_service_transship.php"],
		["favorite", "article_service_favor.php"],
	]);

	var opNeedRefresh = new Set([
		"delete",
		"restore",
	]);

	if (confirm && window.confirm('真的要操作吗？') == false)
	{
		return false;
	}

	instance.post(opService.get(op_type), {
		id: id,
		set: set,
	})
	.then(function (response) {
		var ret = response.data;
		var errorFieldMap = new Map();
		switch (ret.return.code)
		{
			case 0:
			case 1:
				if (opNeedRefresh.has(op_type))
				{
					document.location = "view_article.php?trash=1&rpp={$result_set["data"]["rpp"]}&ts=" + Date.now() + "&id=" + id + "#" + id;
					break;
				}
				document.getElementById("set_" + op_type + "_" + id).style.display = (set ? "none" : "inline");
				document.getElementById("unset_" + op_type + "_" + id).style.display = (set ? "inline" : "none");
				refresh_err_msg(errorFieldMap);
				break;
			case -1:
				errorFieldMap.set("err_msg_ctrl_" + id, ret.return.message);
				refresh_err_msg(errorFieldMap);
				break;
			case -2:
				errorFieldMap.set("err_msg_ctrl_" + id, "内部错误");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
		}
	})
	.catch(function (error) {
		console.log(error);
	});

	return false;
}

function move_article(sid)
{
	instance.post('article_service_move.php', {
		id: {$aid},
		sid: sid,
	})
	.then(function (response) {
		var ret = response.data;
		var errorFieldMap = new Map();
		switch (ret.return.code)
		{
			case 0:
				refresh_err_msg(errorFieldMap);
				document.location = "view_article.php?id={$aid}&trash={$result_set["data"]["trash"]}&rpp={$result_set["data"]["rpp"]}&ts=" + Date.now();
				break;
			case -1:
				errorFieldMap.set("err_msg_move", ret.return.message);
				refresh_err_msg(errorFieldMap);
				break;
			case -2:
				errorFieldMap.set("err_msg_move", "内部错误");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
		}
	})
	.catch(function (error) {
		console.log(error);
	});

	return false;
}

function set_ex_dir(fid)
{
	instance.post('article_service_genex.php', {
		id: {$aid},
		fid: fid,
	})
	.then(function (response) {
		var ret = response.data;
		var errorFieldMap = new Map();
		switch (ret.return.code)
		{
			case 0:
				refresh_err_msg(errorFieldMap);
				document.location = "view_article.php?id={$aid}&trash={$result_set["data"]["trash"]}&rpp={$result_set["data"]["rpp"]}&ts=" + Date.now();
				break;
			case -1:
				errorFieldMap.set("err_msg_ex_dir", ret.return.message);
				refresh_err_msg(errorFieldMap);
				break;
			case -2:
				errorFieldMap.set("err_msg_ex_dir", "内部错误");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
		}
	})
	.catch(function (error) {
		console.log(error);
	});

	return false;
}

const instance = axios.create({
	withCredentials: true,
	timeout: 3000,
	baseURL: document.location.protocol + '//' + document.location.hostname + (document.location.port=='' ? '' : (':' + document.location.port)) + '/bbs/',
});

window.addEventListener("load", () => {
	var s = document.getElementById("ex_dir");
	if (s)
	{
		s.addEventListener("change", (e) => {
			set_ex_dir(s.value);
		});
	}

	var f = document.getElementById("move_article");
	if (f)
	{
		f.addEventListener("submit", (e) => {
			e.preventDefault();
			if (f.sid.value > 0)
			{
				move_article(f.sid.value);
			}
		});
	}
});

// Images in LML output are plain <img> tags; give them the same tap-to-zoom
// behaviour as the reference H5 pages.
document.addEventListener('DOMContentLoaded', function () {
	var lb = document.getElementById('lightbox');
	var lbImg = document.getElementById('lb-img');
	if (!lb || !lbImg) return;
	function close() { lb.className = 'lightbox'; lbImg.src = ''; }
	var imgs = document.querySelectorAll('.floor-body img, .h5-att img');
	for (var i = 0; i < imgs.length; i++)
	{
		imgs[i].classList.add('zoomable');
		imgs[i].addEventListener('click', function () {
			lbImg.src = this.getAttribute('data-full') || this.src;
			lb.className = 'lightbox show';
		});
	}
	lb.addEventListener('click', close);
	lbImg.addEventListener('click', function (e) { e.stopPropagation(); });
	var btn = document.getElementById('lb-close');
	if (btn) btn.addEventListener('click', close);
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
});
</script>
</head>
<body>
<a name="top"></a>
<div class="topbar">
	<a class="back" href="list.php?sid={$sid}&ex={$result_set["data"]["ex"]}"><svg viewBox="0 0 24 24"><path d="M15.5 4.5L8 12l7.5 7.5 1.4-1.4L10.8 12l6.1-6.1z" fill="currentColor"/></svg></a>
	<a class="brand" href="list.php?sid={$sid}">{$section_title_h}</a>
	<div class="actions"><a href="main.php">首页</a><a href="article_post.php?reply_id={$aid}">回复</a></div>
</div>
<div class="page">
<div class="h5-tools">{$navigator_bar}</div>
<span id="err_msg_prompt" name="err_msg"></span>
<div class="article-card">
	<h1>[{$aid}]&nbsp;{$title}</h1>
HTML;

	if ($ex_dir_selector != "")
	{
		echo '<div class="h5-tools">精华区：' . $ex_dir_selector . '</div>';
	}

	$floor_no = 0;
	foreach ($result_set["data"]["articles"] as $article)
	{
		$floor_no++;
		$user_viewable = (isset($result_set["data"]["author_list"][$article["uid"]]) ? "true" : "false");

		if ($article["tid"] != 0)
		{
			echo '<a name="' . $article["aid"] . '"></a>';
		}

		// The control bar keeps every set_/unset_ id used by article_op().
		$article_ctrl_bar = "";
		if ($_SESSION["BBS_priv"]->checkpriv(0, S_MSG) && $_SESSION["BBS_uid"] != $article["uid"])
		{
			$article_ctrl_bar .= '<a href="msg_read.php?sent=1&uid=' . $article["uid"] . '">信件</a>';
		}
		if ($article["visible"])
		{
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) && $_SESSION["BBS_uid"] == $article["uid"] && (!$article["excerption"]))
			{
				$article_ctrl_bar .= '<a href="article_post.php?id=' . $article["aid"] . '">修改</a>';
			}
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) &&
				($_SESSION["BBS_priv"]->checkpriv($sid, S_MAN_S) || $_SESSION["BBS_uid"] == $article["uid"]) && (!$article["excerption"]))
			{
				$article_ctrl_bar .= '<span id="set_delete_' . $article["aid"] . '"><a href="" onclick="return article_op(\'delete\', ' .
					$article["aid"] . ', 1, true);">删除</a></span>';
			}
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) && (!$result_set["data"]["lock"]))
			{
				$article_ctrl_bar .= '<a href="article_post.php?reply_id=' . $article["aid"] . '">回复</a>';
			}
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S))
			{
				$set_ex_display = ($article["excerption"] ? "none" : "inline");
				$unset_ex_display = ($article["excerption"] ? "inline" : "none");
				$article_ctrl_bar .= '<a id="set_excerption_' . $article["aid"] . '" style="display:' . $set_ex_display .
					'" href="" onclick="return article_op(\'excerption\', ' . $article["aid"] . ', 1)">收录</a>' .
					'<a id="unset_excerption_' . $article["aid"] . '" style="display:' . $unset_ex_display .
					'" href="" onclick="return article_op(\'excerption\', ' . $article["aid"] . ', 0, true)">移出</a>';
			}
			if ($article["tid"] == 0 && $_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S))
			{
				$set_ontop_display = ($result_set["data"]["ontop"] ? "none" : "inline");
				$unset_ontop_display = ($result_set["data"]["ontop"] ? "inline" : "none");
				$article_ctrl_bar .= '<a id="set_ontop_' . $article["aid"] . '" style="display:' . $set_ontop_display .
					'" href="" onclick="return article_op(\'ontop\', ' . $article["aid"] . ', 1, true)">置顶</a>' .
					'<a id="unset_ontop_' . $article["aid"] . '" style="display:' . $unset_ontop_display .
					'" href="" onclick="return article_op(\'ontop\', ' . $article["aid"] . ', 0)">取消置顶</a>';
			}
			if ($article["tid"] == 0 && $_SESSION["BBS_priv"]->checkpriv($sid, S_POST) &&
				($_SESSION["BBS_priv"]->checkpriv($sid, S_MAN_S) || $_SESSION["BBS_uid"] == $article["uid"]))
			{
				$set_lock_display = ($result_set["data"]["lock"] ? "none" : "inline");
				$unset_lock_display = ($result_set["data"]["lock"] ? "inline" : "none");
				$article_ctrl_bar .= '<a id="set_lock_' . $article["aid"] . '" style="display:' . $set_lock_display .
					'" href="" onclick="return article_op(\'lock\', ' . $article["aid"] . ', 1);">静默</a>' .
					'<a id="unset_lock_' . $article["aid"] . '" style="display:' . $unset_lock_display .
					'" href="" onclick="return article_op(\'lock\', ' . $article["aid"] . ', 0);">取消静默</a>';
			}
			if ($article["tid"] == 0 && $_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S) &&
				(!$article["transship"]) && (!$article["excerption"]))
			{
				$article_ctrl_bar .= '<a id="set_transship_' . $article["aid"] . '" href="" onclick="return article_op(\'transship\', ' .
					$article["aid"] . ', 1, true);">设为转载</a>' .
					'<a id="unset_transship_' . $article["aid"] . '" style="display:none" href=""></a>';
			}
			if ($article["tid"] == 0)
			{
				$set_favorite_display = ($result_set["data"]["topic_favorite"] ? "none" : "inline");
				$unset_favorite_display = ($result_set["data"]["topic_favorite"] ? "inline" : "none");
				$article_ctrl_bar .= '<a id="set_favorite_' . $article["aid"] . '" style="display:' . $set_favorite_display .
					'" href="" onclick="return article_op(\'favorite\', ' . $article["aid"] . ', 1);">收藏</a>' .
					'<a id="unset_favorite_' . $article["aid"] . '" style="display:' . $unset_favorite_display .
					'" href="" onclick="return article_op(\'favorite\', ' . $article["aid"] . ', 0);">取消收藏</a>';
			}
		}
		else
		{
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S) && $article["m_del"])
			{
				$article_ctrl_bar .= '<a id="set_restore_' . $article["aid"] . '" href="" onclick="return article_op(\'restore\', ' .
					$article["aid"] . ', 1, true);">恢复</a>';
			}
		}

		$username = htmlspecialchars((string) $article["username"], ENT_HTML401, 'UTF-8');
		$nickname = htmlspecialchars((string) $article["nickname"], ENT_HTML401, 'UTF-8');
		$title_f = split_line(htmlspecialchars((string) $article["title"], ENT_HTML401, 'UTF-8'), "", 65, 2, "<br />");
		$title_class = ($article["visible"] ? "title_normal" : "title_deleted");
		$content_f = LML($article["content"], 80);
		$content_class = ($article["visible"] ? "content_normal" : "content_deleted");
		$transship_info = ($article["transship"] ? '<span class="h5-quiet">[转载]</span> ' : '');
		$level = user_level($article["exp"]);
		$photo = ($article["photo_path"] != ""
			? '<img src="' . htmlspecialchars((string) $article["photo_path"], ENT_QUOTES, 'UTF-8') . '" alt="">'
			: '');
		$sub_dt = ($article["sub_dt"] instanceof DateTimeInterface
			? $article["sub_dt"]->format("Y-m-d H:i:s") : "");

		// Attachments keep attachment_<aid>, err_msg_attachment_<aid> and the
		// upload_del() hook used by the shared article service scripts.
		$atta_list = "";
		foreach ($article["attachments"] as $attachment)
		{
			$filename_h = htmlspecialchars((string) $attachment["filename"], ENT_HTML401, 'UTF-8');
			$atta_list .= '<span id="attachment_' . $attachment["aid"] . '"><a href="dl_file.php?aid=' .
				$attachment["aid"] . '" target="_blank">' . $filename_h . '</a> (' . $attachment["size"] . '字节) ';
			if (!$attachment["check"])
			{
				$atta_list .= '<span class="h5-quiet">未审核</span> ';
			}
			if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST) &&
				($_SESSION["BBS_priv"]->checkpriv($sid, S_MAN_S) || $_SESSION["BBS_uid"] == $article["uid"]) &&
				(!$article["excerption"]))
			{
				$atta_list .= '<a href="#" onclick="return upload_del(' . $attachment["aid"] . ');">删除</a>' .
					'<span id="err_msg_attachment_' . $attachment["aid"] . '" name="err_msg"></span>';
			}
			if ($attachment["check"])
			{
				$ext = strtolower(pathinfo((string) $attachment["filename"], PATHINFO_EXTENSION));
				if (in_array($ext, array("bmp", "gif", "jpg", "jpeg", "png", "tif", "tiff"), true))
				{
					$atta_list .= '<br /><img src="dl_file.php?aid=' . $attachment["aid"] . '" alt="附件图片">';
				}
			}
			$atta_list .= '</span><br />';
		}

		echo '<div class="floor"><div class="floor-head">' . $photo .
			'<div class="who"><div class="n"><a href="view_user.php?uid=' . $article["uid"] . '" onclick="return ' .
			$user_viewable . '">' . $username . '</a> <span class="h5-quiet">' . $nickname . '</span></div>' .
			'<div class="t">' . $sub_dt . ' · 来自 ' . htmlspecialchars((string) $article["sub_ip"], ENT_QUOTES, 'UTF-8') .
			' · ' . htmlspecialchars((string) $level, ENT_QUOTES, 'UTF-8') . '</div></div>' .
			'<span class="num">#' . $floor_no . '</span></div>' .
			'<div class="floor-body ' . $content_class . '" id="content_' . $article["aid"] . '">' .
			'<div class="h5-quiet"><span id="title_' . $article["aid"] . '" class="' . $title_class . '">' . $title_f .
			'</span> ' . $transship_info . $article["length"] . '字</div>' .
			'<pre>' . $content_f . '</pre>' .
			($atta_list != "" ? '<div class="h5-att">附件：' . $atta_list . '</div>' : '') .
			'</div>' .
			'<div class="h5-ctrl">' . $article_ctrl_bar .
			'<span id="err_msg_ctrl_' . $article["aid"] . '" name="err_msg"></span></div>' .
			'</div>';
	}

	echo '</div>';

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

	// change_page / move_article keep the ids and field names the shared
	// article service JavaScript expects.
	echo '<div class="h5-form-row"><form action="view_article.php" method="get" id="change_page" name="change_page">' .
		'<input type="hidden" id="id" name="id" value="' . $aid . '">' .
		'<input type="hidden" id="ex" name="ex" value="' . $result_set["data"]["ex"] . '">' .
		'<input type="hidden" id="trash" name="trash" value="' . $result_set["data"]["trash"] . '">' .
		'每页 <select size="1" id="rpp" name="rpp" onchange="ch_rpp()">' . $rpp_options . '</select> 条' .
		'第 <input id="page" name="page" value="' . $page . '" style="width:36px"> 页' .
		'</form></div>';

	if ($_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S) && (!$result_set["data"]["excerption"]))
	{
		echo '<div class="h5-form-row"><form method="post" id="move_article" name="move_article" action="#">' .
			'<select id="sid" name="sid" size="1">' . $result_set["data"]["section_list_options"] . '</select>' .
			'<input type="submit" value="移动">' .
			'<span id="err_msg_move" name="err_msg"></span></form></div>';
	}

	echo '<div class="pager"><a href="list.php?sid=' . $sid . '">返回「' . $section_title_h . '」</a> ' .
		'<a href="#top">回到页首</a></div>';

	// the theme's one footer, before the lightbox so the overlay stays the last element of the page
	$h5_own_nav = true;
	include __DIR__ . "/../../foot.inc.php";

	echo '<div class="lightbox" id="lightbox"><button class="lb-close" id="lb-close" title="关闭">&times;</button>' .
		'<img id="lb-img" src="" alt="图片预览"></div>' .
		'</div></body></html>';
