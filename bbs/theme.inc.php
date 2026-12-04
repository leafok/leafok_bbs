<?php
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
	);

	$BBS_theme_current = "";

	function get_theme_file(string $view_name, string $theme_name = "") : string | null
	{
		global $BBS_theme_set;
		global $BBS_theme_current;

		if ($theme_name == "")
		{
			$theme_name = $BBS_theme_current; // Use current selected theme
		}

		if (!isset($BBS_theme_set[$theme_name]) || !isset($BBS_theme_set[$theme_name][$view_name]))
		{
			$theme_name = "default"; // fallback
		}

		$BBS_theme_current = $theme_name; // Remember current theme for later use

		if (!isset($BBS_theme_set[$theme_name][$view_name]))
		{
			return null; // View not exist
		}

		$name = $BBS_theme_set[$theme_name][$view_name];
		$file = __DIR__ . "/themes/" . $theme_name . "/" . $name;

		if (!file_exists($file))
		{
			return $name; // fallback file without theme
		}

		// A view is included, so it needs the absolute form: a relative one is
		// resolved against the working directory, not this file. Assets only go
		// into href/src, where the path is read relative to the request.
		return (strncmp($view_name, "view/", 5) == 0 ? $file : "../bbs/themes/" . $theme_name . "/" . $name);
	}
}
