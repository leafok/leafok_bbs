<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/cache_ver.inc.php";
	require_once __DIR__ . "/user_section_favor.inc.php";
	require_once __DIR__ . "/section_list.inc.php";

	function section_list_gen(mysqli $db_conn) : string
	{
		// Rebuilt when it predates this login, because the options are filtered by
		// the privileges the session happens to have
		$cache_path = bbs_cache_path("section_list", intval($_SESSION["BBS_uid"]));
		$buffer = bbs_cache_load($cache_path, 0, intval($_SESSION["BBS_login_tm"]));
		if ($buffer == null)
		{
			ob_start();

			$s_favor = new section_favorite($_SESSION["BBS_uid"], $db_conn);

			if ($_SESSION["BBS_uid"] > 0)
			{
				// Load favorite section list
				$section_hierachy = array();

				$ret = load_section_list($section_hierachy,
					function (array $section, array $filter_param) : bool
					{
						return ($_SESSION["BBS_priv"]->checkpriv($section["SID"], S_LIST) && $filter_param["s_favor"]->is_in($section["SID"]));
					},
					function (array $section, array $filter_param) : mixed
					{
						return null;
					},
					$db_conn,
					array(
						"s_favor" => $s_favor,
					)
				);

				if ($ret == false)
				{
					echo <<<HTML
						<option value="0">---数据查询错误---</option>
					HTML;
				}
				else
				{
					echo <<<HTML
						<option value="0">---我收藏的版块---</option>
					HTML;
				}


				foreach ($section_hierachy as $c_index => $section_class)
				{
					echo <<<HTML
						<option value="-{$section_class['cid']}">=={$section_class["title"]}==</option>
					HTML;

					foreach ($section_class["sections"] as $s_index => $section)
					{
						echo <<<HTML
						<option value="{$section['sid']}">&nbsp;&nbsp;├{$section["title"]}</option>
						HTML;
					}
				}

				unset($section_hierachy);
			}

			// Load non-favorite section list
			$section_hierachy = array();

			$ret = load_section_list($section_hierachy,
				function (array $section, array $filter_param) : bool
				{
					return ($_SESSION["BBS_priv"]->checkpriv($section["SID"], S_LIST) && !$filter_param["s_favor"]->is_in($section["SID"]));
				},
				function (array $section, array $filter_param) : mixed
				{
					return null;
				},
				$db_conn,
				array(
					"s_favor" => $s_favor,
				)
			);

			if ($ret == false)
			{
				echo <<<HTML
					<option value="0">---数据查询错误---</option>
				HTML;
			}
			else
			{
				echo <<<HTML
					<option value="0">---看看别的版块---</option>
				HTML;
			}

			foreach ($section_hierachy as $c_index => $section_class)
			{
				echo <<<HTML
					<option value="-{$section_class['cid']}">=={$section_class["title"]}==</option>
				HTML;

				foreach ($section_class["sections"] as $s_index => $section)
				{
					echo <<<HTML
					<option value="{$section['sid']}">&nbsp;&nbsp;├{$section["title"]}</option>
					HTML;
				}
			}

			unset($section_hierachy);

			$buffer = ob_get_clean();

			bbs_cache_store($cache_path, $buffer);
		}

		return $buffer;
	}

	function section_list_choices(string $options, bool $classes_selectable = false) : string
	{
		return preg_replace_callback('/<option value="(-?\d+)">/',
			function (array $m) use ($classes_selectable) : string {
				$sid = intval($m[1]);
				$choosable = ($sid > 0) || ($classes_selectable && $sid < 0);

				return '<option value="' . $sid . '"' . ($choosable ? "" : " disabled") . '>';
			},
			$options);
	}
