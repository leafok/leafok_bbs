<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
function photo_path(int $uid, mysqli $db_conn) : string | false
{
	$photo_id = 0;
	$photo_enable = 0;
	$photo_ext = "";

	$sql = "SELECT photo, photo_enable, photo_ext FROM user_pubinfo WHERE UID = $uid";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		return false;
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$photo_id = $row["photo"];
		$photo_enable = $row["photo_enable"];
		$photo_ext = $row["photo_ext"];
	}
	mysqli_free_result($rs);

	if ($photo_id != 999)
	{
		// Padded the same way as the id list rendered by facelist.view.php
		$path = "images/face/" . str_pad((string) $photo_id, 3, "0", STR_PAD_LEFT) . ".gif";
	}
	else
	{
		if ($photo_enable)
		{
			if ($photo_ext == "")
			{
				$path = "images/face/000.gif";
			}
			else
			{
				$path = "images/face/upload_photo/face_" . $uid . "." . $row["photo_ext"];
			}
		}
		else
		{
			$path = "images/face/check.gif";
		}
	}

	return $path;
}
