<?php
	// Theme views must never run on their own: loaded without the page that sets
	// $result_set they exit silently, and the web server must not serve them.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	return array(
		"standalone inclusion of any view prints nothing and exits 0" => function () {
			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			assert_true(count($views) >= 25, "expected the default theme views, found " . count($views));

			foreach ($views as $view)
			{
				$code = 'chdir(' . var_export(BBS_DIR, true) . '); include ' . var_export($view, true) . ';';
				$cmd = escapeshellarg(PHP_BINARY)
					. " -d display_errors=1 -d error_reporting=E_ALL -d log_errors=0 -r "
					. escapeshellarg($code) . " 2>&1";
				exec($cmd, $output, $status);
				$text = implode("\n", $output);

				assert_same(0, $status, basename($view) . " exited with status $status when loaded standalone: $text");
				assert_same("", $text, basename($view) . " produced output when loaded standalone");
			}
		},

		"views are blocked or empty over HTTP" => function () {
			$views = glob(BBS_DIR . "/themes/default/*.view.php");
			foreach ($views as $view)
			{
				$res = bbs_get("themes/default/" . basename($view));
				assert_true($res["status"] === 403 || $res["body"] === "",
					basename($view) . " is directly servable (HTTP " . $res["status"] . ")");
			}
		},
	);
