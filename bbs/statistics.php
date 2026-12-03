<?php
	require_once __DIR__ . "/session_init.inc.php";

	force_login();

	$no_cache = (isset($_GET["cache"]) && $_GET["cache"] == "0");

	$cache_path = "../stat/stat.html";
	$buffer = false;
	if (!$no_cache && file_exists($cache_path))
	{
		if (time() - filemtime($cache_path) < $BBS_stat_gen_interval)
		{
			$buffer = file_get_contents($cache_path);
		}
	}
	if ($buffer == false)
	{
		ob_start();

		include __DIR__ . "/stat_gen.inc.php";

		$buffer = ob_get_clean();

		file_put_contents($cache_path, $buffer);
	}

	echo $buffer;
?>
