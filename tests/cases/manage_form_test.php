<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// The pages that change something answer a post only, which is what makes the
	// source check of lib/origin.inc.php impossible to skip by accident. The list
	// pages keep the action a link, so the post is assembled by manage/js rather
	// than written into the page - a form inside a paragraph ends that paragraph
	$guarded = array(
		"upload_process.php",
		"photo_process.php",
		"gen_ex_section.php",
		"gen_ex_context.php",
		"gen_ex_pack_section.php",
		"gen_ex_pack_all.php",
		"delete_ex.php",
		"reset_ex_menu.php",
	);

	return array(
		"an endpoint that writes says how it may be asked" => function () use ($guarded) {
			foreach ($guarded as $page)
			{
				$src = (string) file_get_contents(BBS_ROOT . "/manage/" . $page);
				$guard = strpos($src, "bbs_guard_write();");

				assert_true($guard !== false, "$page must gate the request");
				if ($guard === false)
				{
					continue;
				}

				// The login check comes first: a guest has to be sent to the login
				// page rather than to a 405 it can do nothing about
				$login = strpos($src, "force_login();");
				assert_true($login !== false && $login < $guard, "$page must gate after the login check");

				$param = strpos($src, '$_POST["');
				assert_true($param === false || $guard < $param, "$page must gate before it reads the request");
			}
		},
		"the list pages reach those endpoints with the post helper" => function () use ($guarded) {
			$reached = array();

			foreach (glob(BBS_ROOT . "/manage/*.php") as $file)
			{
				$src = (string) file_get_contents($file);
				$name = basename($file);

				if (in_array($name, $guarded, true))
				{
					continue; // the endpoint itself has nothing to send
				}

				// Nothing may navigate to these pages: a link is a get, and the
				// endpoints answer a post only. gen_ex_daily.php runs one of them
				// directly, which is a command line call rather than a request
				foreach ($guarded as $page)
				{
					assert_true(!preg_match('#\b(href|action|src)\s*=\s*["\']?[^"\'\s>]*'
						. preg_quote($page, '#') . '#i', $src),
						"$name must not reach $page with a request of its own");

					if (str_contains($src, "bbs_post('" . $page . "'"))
					{
						$reached[$page] = ($reached[$page] ?? 0) + 1;
					}
				}

				if (str_contains($src, "bbs_post("))
				{
					assert_contains('src="js/bbs_post.js"', $src, "$name must load the post helper");
					assert_not_contains("<form", $src, "$name must hold no form, which would end its paragraphs");
				}
			}

			foreach ($guarded as $page)
			{
				assert_true(($reached[$page] ?? 0) > 0, "$page must be reachable from a link of its own");
			}
		},
		"the post helper sends what the links ask for" => function () {
			$js = (string) file_get_contents(BBS_ROOT . "/manage/js/bbs_post.js");

			assert_contains('form.method = "post"', $js, "the assembled request is a post");
			assert_contains("form.action = page", $js, "and goes to the endpoint the link named");
			assert_contains("form.style.display", $js, "the form itself is never visible");
			assert_contains("window.confirm(message)", $js, "a destructive link still asks first");
			assert_contains("return false", $js, "so the link itself never navigates");
		},
	);
