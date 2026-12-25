<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined("_BBS_THEME_INIT_"))
{
	define("_BBS_THEME_INIT_",1);

	$BBS_theme_set = array(
		"default" => array(
			"css/default" => "css/default.css",
			"js/lml_assistant" => "js/lml_assistant.js",
			"view/list" => "list.view.php",
			"view/post" => "post.view.php",
			"view/view_article" => "view_article.view.php",
			"view/search_article" => "search_article.view.php",
			"view/search_user" => "search_user.view.php",
			"view/user_center_header" => "user_center_header.view.php",
			"view/update_profile" => "update_profile.view.php",
			"view/update_pref" => "update_pref.view.php",
			"view/user_section_favor" => "user_section_favor.view.php",
			"view/section_setting" => "section_setting.view.php",
			"view/view_user" => "view_user.view.php",
			"view/score_detail" => "score_detail.view.php",
			"view/user_suicide" => "user_suicide.view.php",
			"view/msg_read" => "msg_read.view.php",
			"view/index" => "index.view.php",
			"view/main" => "main.view.php",
			"view/facelist" => "facelist.view.php",
			"view/search_form" => "search_form.view.php",
			"view/search_form_v2" => "search_form_v2.view.php",
			"view/section_master_list" => "section_master_list.view.php",
			"view/upload_manage" => "upload_manage.view.php",
			"view/user_email_verify" => "user_email_verify.view.php",
			"view/user_reg" => "user_reg.view.php",
			"view/user_reset_pass" => "user_reset_pass.view.php",
			"view/statistics" => "statistics.view.php",
		),
		"xml" => array(
			"xsl/1" => "xsl/1.xsl",
			"view/view_article" => "view_article_xml.view.php",
		),
		"gen_ex" => array(
			"view/view_article" => "gen_ex_article.view.php",
		),
		// a phone gets its own views for the screens whose desktop shape is a table - the list is a
		// five column grid whose columns are also its sort controls, the article page is a table of two
		// columns per reply and the home page is three columns side by side; every other view is still
		// borrowed from default, which the per-key fallback above makes safe, so the rest of the mobile
		// layout stays a css concern
		"mobile" => array(
			"css/default" => "css/default.css",
			"view/main" => "main.view.php",
			"view/list" => "list.view.php",
			"view/view_article" => "view_article.view.php",
		),
		// the H5 skin is a sparse theme like mobile, but it ships its own stylesheet under a
		// separate key on purpose: pages it has not converted borrow both the default view and
		// the default css, so only the three converted pages change appearance
		"h5" => array(
			"css/h5" => "css/h5.css",
			"view/main" => "main.view.php",
			"view/list" => "list.view.php",
			"view/view_article" => "view_article.view.php",
		),
		"portal" => array(
			// the portal theme ships its own copies: ../www is a submodule that not every
			// consumer of this repository can fetch, and a page that leans on it would lose its
			// stylesheet without anything ever reporting it
			"css/default" => "css/default.css",
			"images/dl" => "images/dl.gif",
			"view/view_article" => "view_article.view.php",
		),
		"export_xml" => array(
			"view/view_article" => "export_article_xml.view.php",
		),
		// JSON feed for the desktop client: the views never render markup for a browser,
		// they serialize $result_set and the section tree so the client can draw its own
		// list, article tabs and offline library
		"bbsviewer" => array(
			"view/list" => "list.view.php",
			"view/view_article" => "view_article.view.php",
			"view/section_tree" => "section_tree.view.php",
		),
	);

	// Themes that are only served when a request names them explicitly with tn= (the desktop
	// client's JSON views). They are not offered as a visitor's layout choice
	$BBS_theme_explicit_only = array(
		"bbsviewer" => true,
	);

	$BBS_theme_current = "";

	// Which theme a request gets, as a decision rather than a pile of conditions at the call site:
	// an explicit ?theme= wins and is remembered, a choice the visitor made earlier wins over the
	// device guess, and the device guess only ever applies when nothing was chosen yet.
	// Returns "" when the requested theme is not registered, so a bad parameter cannot strand a
	// request on a theme with no views.
	function theme_select(string $wanted, string $saved, string $user_agent) : string
	{
		global $BBS_theme_set;
		global $BBS_theme_explicit_only;

		// Themes in this list are served only when a request names them with tn=; they are
		// never a visitor's saved layout, so ?theme=, the cookie and the session ignore them
		if (isset($BBS_theme_explicit_only[$wanted]))
		{
			$wanted = "";
		}
		if (isset($BBS_theme_explicit_only[$saved]))
		{
			$saved = "";
		}

		if ($wanted != "")
		{
			return isset($BBS_theme_set[$wanted]) ? $wanted : "";
		}

		if ($saved != "" && isset($BBS_theme_set[$saved]))
		{
			return $saved;
		}

		// the platforms that ship a real mobile browser; tablets are deliberately left on the
		// desktop theme, where the wide layout is usable
		if (preg_match("/Android\s+[0-9]|iPhone|iPod|Windows Phone|Mobile Safari|BlackBerry|Opera Mini|IEMobile/i",
			$user_agent) == 1)
		{
			return "mobile";
		}

		return "default";
	}

	function get_theme_file(string $view_name, string $theme_name = "") : string | null
	{
		global $BBS_theme_set;
		global $BBS_theme_current;

		if ($theme_name == "")
		{
			$theme_name = $BBS_theme_current; // Use current selected theme
		}

		if (!isset($BBS_theme_set[$theme_name]))
		{
			$theme_name = "default"; // a theme nobody registered is not a theme at all
		}

		$BBS_theme_current = $theme_name; // Remember current theme for later use

		// A theme is allowed to carry only some keys - xml, gen_ex, portal and export_xml each
		// hold one or two. A missing key borrows the default entry for that key, but does not
		// abandon the theme: a page whose views come from default still has to get the
		// stylesheet of the theme it was asked for, or a partial theme can never take effect.
		$source = $theme_name;

		if (!isset($BBS_theme_set[$source][$view_name]))
		{
			$source = "default";

			if (!isset($BBS_theme_set[$source][$view_name]))
			{
				return null; // no theme carries this key
			}
		}

		$name = $BBS_theme_set[$source][$view_name];
		$file = __DIR__ . "/themes/" . $source . "/" . $name;

		// A view is included, so it needs the absolute form: a relative one is
		// resolved against the working directory, not this file. Assets only go
		// into href/src, where the path is read relative to the request, and an
		// asset is what a browser keeps, so every one of them is stamped below.
		$is_view = strncmp($view_name, "view/", 5) == 0;

		// resolving a view key is the last thing an entry script does before including it, and the
		// transaction is closed around that include, so from here on a statement is a bug: the query
		// layer is told, and bbs_stmt() refuses rather than failing later as "server has gone away"
		if ($is_view && function_exists("bbs_db_view_only"))
		{
			bbs_db_view_only(true);
		}

		if ($is_view)
		{
			return $file;
		}

		if (!file_exists($file))
		{
			// The theme has no copy of its own, so the request lands under bbs/ instead.
			// The stamp has to come from that file, or the url would never move.
			$served = __DIR__ . "/" . $name;

			if (file_exists($served))
			{
				return theme_asset_version($name, filemtime($served));
			}

			return $name; // nothing on disk either, as before
		}

		// the url follows the directory the file was actually found in, not the theme that was
		// asked for, or a borrowed asset would point at a path that does not exist
		return theme_asset_version("../bbs/themes/" . $source . "/" . $name, filemtime($file));
	}

	// Which page a switch link points at: this request, with the theme parameter replaced rather
	// than appended, so walking back and forth does not accumulate duplicates. Anything that is
	// not a path on this host is refused - REQUEST_URI is what the client sent, and a value
	// starting with two slashes would be read by the browser as a different site.
	function theme_switch_href(string $target) : string
	{
		$uri = (string) ($_SERVER["REQUEST_URI"] ?? "");

		if (strncmp($uri, "/", 1) != 0 || strncmp($uri, "//", 2) == 0)
		{
			return "";
		}

		$hash = "";
		$at = strpos($uri, "#");
		if ($at !== false)
		{
			$hash = substr($uri, $at);
			$uri = substr($uri, 0, $at);
		}

		$path = $uri;
		$parts = array();

		$at = strpos($uri, "?");
		if ($at !== false)
		{
			$path = substr($uri, 0, $at);

			foreach (explode("&", substr($uri, $at + 1)) as $pair)
			{
				if ($pair != "" && strncmp($pair, "theme=", 6) != 0 && $pair != "theme")
				{
					array_push($parts, $pair);
				}
			}
		}

		array_push($parts, "theme=" . rawurlencode($target));

		return $path . "?" . implode("&", $parts) . $hash;
	}

	// The footer line that offers the selectable layouts. The one in use is plain text so the
	// reader can see where they are, and the others are links that keep them on the same page.
	function theme_switch_links() : string
	{
		global $_SESSION;

		$current = (isset($_SESSION["BBS_theme_name"]) && $_SESSION["BBS_theme_name"] != "") ?
			$_SESSION["BBS_theme_name"] : "default";

		$labels = array("default" => "桌面版", "mobile" => "移动版", "h5" => "H5 版");
		$parts = array();

		foreach ($labels as $theme => $label)
		{
			$href = theme_switch_href($theme);

			// the layout in use is not a link: it keeps the same class as its neighbours so it
			// matches them, and a span because there is nowhere to go
			if ($theme == $current || $href == "")
			{
				array_push($parts, '<span class="s4">' . $label . '</span>');
				continue;
			}

			array_push($parts, '<a class="s4" href="' .
				htmlspecialchars($href, ENT_QUOTES | ENT_HTML401, 'UTF-8') . '">' . $label . '</a>');
		}

		return implode(" | ", $parts);
	}

	// The query belongs to the url, not to the file: the browser keys its cache on the url, so
	// an asset that changed on disk arrives under a name it has never cached, while an
	// unchanged one still hits the copy it holds. Only assets take this path - a view is
	// included by name, and a query there would break the include rather than the cache.
	function theme_asset_version(string $url, int $stamp) : string
	{
		return $url . "?v=" . $stamp;
	}

	// Two things are added to a finished page on the way out, in one place rather than in each of
	// the twenty-nine views that produce them:
	//
	// - a doctype, because without one every browser renders these pages in quirks mode, where the
	//   box model and the image baselines differ from what a phone's layout engine assumes;
	// - a viewport, because a phone otherwise lays the page out at a desktop width and the
	//   narrow-screen rules in the stylesheet never get a chance to apply.
	//
	// Only a body that begins as a document qualifies - at <html>, or at a doctype a view already
	// chose to declare: the xml theme emits a feed, the service endpoints emit a json envelope, a
	// redirect emits nothing, and a cached fragment starts at a table row. None of them may gain
	// either line.
	function theme_page_filter(string $page) : string
	{
		$meta = '<meta name="viewport" content="width=device-width, initial-scale=1">';

		$head = ltrim($page, " \t\r\n\x0B\x0C");

		if (strncasecmp($head, "<html", 5) != 0)
		{
			// a view that declared a doctype is still a page, and still needs the viewport line
			if (strncasecmp($head, "<!doctype", 9) != 0)
			{
				return $page;
			}
		}
		else
		{
			$head = "<!DOCTYPE html>\n" . $head;
		}

		if (stripos($head, $meta) === false)
		{
			// the charset meta is the one line every view prints before anything else in its head
			$at = stripos($head, 'charset=UTF-8">');
			if ($at === false)
			{
				$at = stripos($head, "<head>");
				$at = $at === false ? -1 : $at + strlen("<head>");
			}
			else
			{
				$at += strlen('charset=UTF-8">');
			}

			if ($at >= 0)
			{
				$head = substr($head, 0, $at) . "\n" . $meta . substr($head, $at);
			}
		}

		return $head;
	}

	ob_start("theme_page_filter");
}
