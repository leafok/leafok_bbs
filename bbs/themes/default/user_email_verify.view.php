<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	$css_file = get_theme_file('css/default');
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>修改邮件地址确认</title>
<link rel="stylesheet" href="<?= $css_file; ?>" type="text/css">
</head>
<body>
	<p align="center">
		&nbsp;
	</p>
	<p align="center">
		<?= htmlspecialchars($result_set["data"]["message"], ENT_HTML401, 'UTF-8'); ?>
	</p>
	<p align="center">
		&nbsp;
	</p>
<?php
	include __DIR__ . "/../../foot.inc.php";
?>
</body>
</html>
