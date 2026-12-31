<?php
/*
 * SPDX-FileCopyrightText: 2001-2027 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Default config
	$BBS_sys_uid				=	1;
	$BBS_notice_sid				=	1;
	$BBS_default_cid			=	1;
	$BBS_default_sid			=	1;
	$BBS_name					=	"MyBBS";
	$BBS_host_name				=	"localhost";
	$BBS_copyright_duration		=	"2026-2027";
	$BBS_timezone				=	'Asia/Shanghai';

	// Override by user config
	include __DIR__ . "/../conf/site.conf.php";

	$BBS_subject_width_limit	=	80;
	$BBS_content_width_limit	=	1024;
	$BBS_content_line_limit		=	65536;
	$BBS_quote_line_limit		=	20;
	$BBS_sign_width_limit		=	80;
	$BBS_sign_line_limit		=	10;

	$BBS_max_user_per_email		=	3;

	$BBS_session_lifetime		=	60 * 60 * 24 * 7;
	$BBS_user_off_line			=	60 * 15;
	$BBS_keep_alive_interval	= 	60;
	$BBS_check_msg_interval		= 	30;

	$BBS_list_rpp_options		=	array(
		10,
		20,
		30,
		50,
	);

	$BBS_view_rpp_options		=	array(
		1,
		5,
		10,
		20,
	);

	$BBS_msg_rpp_options		=	array(
		5,
		10,
		20,
		30,
	);

	$BBS_exp					= array(
		PHP_INT_MIN,	// 0
		50,				// 1
		200,			// 2
		500,			// 3
		1000,			// 4
		2000,			// 5
		5000,			// 6
		10000,			// 7
		20000,			// 8
		30000,			// 9
		50000,			// 10
		60000,			// 11
		70000,			// 12
		80000,			// 13
		90000,			// 14
		100000,			// 15
	);

	$BBS_level					= array(
		"新手上路",		// 0
		"初来乍练",		// 1
		"白手起家",		// 2
		"略懂一二",		// 3
		"小有作为",		// 4
		"对答如流",		// 5
		"精于此道",		// 6
		"博大精深",		// 7
		"登峰造极",		// 8
		"论坛砥柱",		// 9
		"☆☆☆☆☆",	// 10
		"★☆☆☆☆",	// 11
		"★★☆☆☆",	// 12
		"★★★☆☆",	// 13
		"★★★★☆",	// 14
		"★★★★★",	// 15
	);

	$BBS_life_immortal			= array(
		333,
		365,
		666,
		999,
	);

	$BBS_user_actions			= array(
		"ARTICLE_FAVOR" => "浏览收藏",
		"BBS_NET" => "站点穿梭",
		"CHICKEN" => "电子小鸡",
		"EDIT_ARTICLE" => "修改文章",
		"LOGIN" => "进入大厅",
		"MAIL_LIST" => "查收信件",
		"MENU" => "菜单选择",
		"POST_ARTICLE" => "撰写文章",
		"REPLY_ARTICLE" => "回复文章",
		"SEND_MAIL" => "寄语信鸽",
		"TOP10_MENU" => "十大热门",
		"USER_LIST" => "查花名册",
		"USER_ONLINE" => "环顾四周",
		"VIEW_ARTICLE" => "阅读文章",
		"VIEW_FILE" => "查看文档",
		"VIEW_MAIL" => "查看信件",
		"WWW" => "Web浏览",
	);

	$BBS_emoji_count			=	57;
	$BBS_upload_count_limit		=	3;
	$BBS_upload_size_limit		=	10; // MB
	$BBS_friend_count_limit		=	1000;
	$BBS_article_favorite_count_limit	=	2000;

	$BBS_img_max_width			=	750;
	
	$BBS_exp_score_rate			=	100;
	$BBS_score_transfer_fee		=	0.1; // 10%
	$BBS_nickname_change_fee	=	2;

	$BBS_stat_gen_interval		= 	60 * 60 * 8; // 8 hours

	$BBS_user_purge_duration	=	7;
	$BBS_article_purge_duration	=	180;
	$BBS_normal_log_retention	=	60;
	$BBS_critical_log_retention	=	365;
	$BBS_user_msg_retention		=	60;
	$BBS_new_article_period		=	365 * 40; // 40 years

	// PHP CLI path
	$PHP_bin					=	"php";

	// Keep this consistent with $DB_session_timezone in db_open.conf.php
	$BBS_runtime_tz				=	new DateTimeZone($BBS_timezone);

	// Assume DateTime fields retrieved from DB are in $BBS_runtime_tz timezone
	date_default_timezone_set($BBS_timezone);
