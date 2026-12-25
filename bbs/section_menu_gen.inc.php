<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/cache_ver.inc.php";
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/section_list.inc.php";

	function section_menu_gen(mysqli $db_conn) : string
	{
		// Rebuilt when it predates this login, because the menu only lists the
		// sections the session happens to be allowed to read
		$cache_path = bbs_cache_path("section_menu", intval($_SESSION["BBS_uid"]));
		$buffer = bbs_cache_load($cache_path, 0, intval($_SESSION["BBS_login_tm"]));
		if ($buffer == null)
		{
			ob_start();

			echo <<<HTML
				<tr>
					<td align="center">
			HTML;
			// Load section list
			$section_hierachy = array();

			$ret = load_section_list($section_hierachy,
				function (array $section, array $filter_param) : bool
				{
					return ($_SESSION["BBS_priv"]->checkpriv($section["SID"], S_LIST));
				},
				function (array $section, array $filter_param) : mixed
				{
					return null;
				},
				$db_conn);

			if ($ret == false)
			{
				echo (bbs_db_error_logged("Query section list error: ", mysqli_error($db_conn)));
			}

			foreach ($section_hierachy as $c_index => $section_class)
			{
				echo <<<HTML
					</td>
				</tr>
				<tr>
					<td align="center">
						<a class="s5" href="#" onclick="return ch_cid({$section_class['cid']});">{$section_class["title"]}</a>
					</td>
				</tr>
				<tr>
					<td id="class_{$section_class['cid']}" align="center" style="display:none;">
				HTML;

				foreach ($section_class["sections"] as $s_index => $section)
				{
					$comment_f = LML($section['comment'], 80, true);
					echo <<<HTML
						<a class="s6" href="list.php?sid={$section['sid']}" title="{$comment_f}">{$section['title']}</a><br />
					HTML;
				}
			}

			echo <<<HTML
					</td>
				</tr>
			HTML;

			unset($section_hierachy);

			$buffer = ob_get_clean();

			bbs_cache_store($cache_path, $buffer);
		}

		return $buffer;
	}
