<?php
	// h5 theme view index. The runtime registry is $BBS_theme_set["h5"] in
	// bbs/theme.inc.php - this file is kept as the skin's own manifest so the
	// two lists can be compared when the theme is extended. Only the three
	// converted pages are declared: every other view is borrowed from default.
	// This theme deliberately does not override css/default, so pages it has
	// not converted keep the classic styling. Add another "view/..." line and
	// the matching file (plus the same entry in bbs/theme.inc.php) to extend it.
	// foot.inc.php and switch.inc.php are loaded by the shared footer and by the
	// views themselves, so they are deliberately not registry keys.
	return array(
		"label" => "H5 版",
		"type"  => "skin",
		"views" => array(
			"css/h5"            => "css/h5.css",
			"view/main"         => "main.view.php",
			"view/list"         => "list.view.php",
			"view/view_article" => "view_article.view.php",
		),
	);
