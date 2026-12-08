<?php
	// The H5 views are complete documents of their own and never include the classic
	// footer, so this skin wraps the shared switch links in a bar of its own. The shared
	// list already offers the H5 layout, so the three pages simply reuse it instead of
	// keeping a second list of themes here.
	if (!function_exists("bbs_theme_switch_html"))
	{
		function bbs_theme_switch_html() : string
		{
			return '<div class="bbs-theme-switch">' . theme_switch_links() . '</div>';
		}
	}
