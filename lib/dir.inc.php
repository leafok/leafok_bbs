<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
function delTree(string $dir) : bool
{
	$files = @scandir($dir);
	if ($files === false)
	{
		return false;
	}

	foreach (array_diff($files, array('.', '..')) as $file)
	{
		if (is_dir("$dir/$file"))
		{
			if (!delTree("$dir/$file"))
			{
				return false;
			}
		}
		else if (!unlink("$dir/$file"))
		{
			return false;
		}
	}

	return rmdir($dir);
}
