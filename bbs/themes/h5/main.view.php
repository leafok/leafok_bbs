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


	$css_file = get_theme_file('css/h5');
	$site_name_h = htmlspecialchars((string) $BBS_name, ENT_QUOTES, 'UTF-8');

	// section_menu is a cached <tr>/<td> fragment produced for the classic
	// layout. Pull its class and section anchors out and rebuild them as H5
	// group cards, so main.php keeps one theme-independent data contract.
	$h5_groups = array();
	$h5_cid = "";
	$h5_menu = (string) $result_set["data"]["section_menu"];
	if (preg_match_all('#<a\s+class="s5"[^>]*onclick="return ch_cid\((\d+)\);"[^>]*>(.*?)</a>|<a\s+class="s6"\s+href="list\.php\?sid=(\d+)"[^>]*>(.*?)</a>#is',
		$h5_menu, $h5_matches, PREG_SET_ORDER))
	{
		foreach ($h5_matches as $h5_m)
		{
			if (isset($h5_m[3]) && $h5_m[3] !== "")
			{
				if ($h5_cid !== "")
				{
					$h5_groups[$h5_cid]["boards"][] = array(
						"sid" => $h5_m[3],
						"name" => trim(html_entity_decode(strip_tags($h5_m[4]), ENT_QUOTES, 'UTF-8')),
					);
				}
			}
			else
			{
				$h5_cid = $h5_m[1];
				$h5_groups[$h5_cid] = array(
					"name" => trim(html_entity_decode(strip_tags($h5_m[2]), ENT_QUOTES, 'UTF-8')),
					"boards" => array(),
				);
			}
		}
	}

	$h5_hot = function (string $label, array $rows) : string {
		if (!$rows)
		{
			return "";
		}

		$html = '<div class="hot-box"><h3>◆ ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</h3>';
		foreach ($rows as $row)
		{
			$board_h = htmlspecialchars((string) $row["s_title"], ENT_QUOTES, 'UTF-8');
			$html .= '<a class="hot-row" href="view_article.php?id=' . $row["aid"] . '">' .
				'<span class="tag">[' . $board_h . ']</span>' .
				'<span class="t">' . $row["title"] . '</span></a>';
		}
		return $html . '</div>';
	};

	echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">' .
		'<title>' . $site_name_h . '</title>' .
		'<link rel="stylesheet" href="' . $css_file . '"></head><body>';

	echo '<div class="topbar"><a class="brand" href="main.php"><span class="mark">枫</span>' .
		$site_name_h . '</a><div class="actions">';
	if (!$result_set["data"]["logged_in"])
	{
		echo '<a href="index.php">登录</a>';
	}
	else
	{
		if ($result_set["data"]["new_msg"] > 0)
		{
			echo '<a href="msg_read.php">' . $result_set["data"]["new_msg"] . ' 封新信件</a>';
		}
		echo '<a href="update_pref.php">' .
			htmlspecialchars((string) $result_set["data"]["username"], ENT_QUOTES, 'UTF-8') .
			'</a><a href="logout.php">退出</a>';
	}
	echo '<a href="search_form_v2.php">搜索</a></div></div><div class="page">';

	if ($result_set["data"]["onshelf"])
	{
		echo '<div class="h5-block"><h3>◆ 本站公告</h3>';
		foreach ($result_set["data"]["onshelf"] as $row)
		{
			echo '<div class="hot-row"><span class="tag">[' . $row["dt"] . ']</span>' .
				'<span class="t"><a href="view_article.php?id=' . $row["aid"] . '">' . $row["title"] . '</a></span></div>';
		}
		echo '</div>';
	}

	echo $h5_hot("本站热点", $result_set["data"]["hotspots"]);
	echo $h5_hot("最新发帖", $result_set["data"]["latest"]);

	$h5_index = 0;
	foreach ($h5_groups as $h5_group)
	{
		$group_name_h = htmlspecialchars((string) $h5_group["name"], ENT_QUOTES, 'UTF-8');
		echo '<section class="group' . ($h5_index > 1 ? ' collapsed' : '') . '">' .
			'<div class="group-head"><span class="bar"></span><span class="name">' . $group_name_h . '</span>' .
			'<span class="arrow"><svg viewBox="0 0 24 24"><path d="M12 15.5L5.5 9l1.4-1.4L12 12.7l5.1-5.1L18.5 9z" fill="currentColor"/></svg></span>' .
			'</div><div class="group-body">';
		foreach ($h5_group["boards"] as $h5_board)
		{
			echo '<a class="board-item" href="list.php?sid=' . urlencode((string) $h5_board["sid"]) . '">' .
				'<span class="title">' . htmlspecialchars((string) $h5_board["name"], ENT_QUOTES, 'UTF-8') . '</span>' .
				'<span class="badge zero">&rsaquo;</span></a>';
		}
		echo '</div></section>';
		$h5_index++;
	}

	if (!$h5_groups)
	{
		echo '<div class="tip">暂无版面数据</div>';
	}

	echo '<div class="h5-block"><h3>◆ 更多</h3><div class="h5-links">' .
		'<a href="section_master_list.php">版主</a>' .
		'<a href="doc/management.xml">论坛章程</a>' .
		'<a href="doc/board_manage.xml">版面条例</a>' .
		'<a href="search_user.php">找用户</a>' .
		'<a href="search_user.php?online=1">在线用户</a>' .
		'<a href="search_form_v2.php">全功能检索</a>' .
		'<a href="../gen_ex/">精华区</a>' .
		'<a href="statistics.php">访问统计</a>' .
		'</div></div>';

	// one footer for the whole theme: the shared file hands over to themes/h5/foot.inc.php because
	// this page resolved its stylesheet under the h5 theme, and $h5_own_nav tells that footer the page
	// already carries navigation, so it does not add the account links a second time
	$h5_own_nav = true;
	include __DIR__ . "/../../foot.inc.php";
?>
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function () {
	var heads = document.querySelectorAll('.group-head');
	for (var i = 0; i < heads.length; i++)
	{
		heads[i].addEventListener('click', function () {
			this.parentNode.classList.toggle('collapsed');
		});
	}
});
</script>
</div>
</body>
</html>
