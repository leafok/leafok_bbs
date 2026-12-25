<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/lml.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/../lib/upload.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/check_sub.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	force_login();

	function check_input_data(string $input_str, string $id_str, array & $result_set, int $max_line_cnt) : bool
	{
		$bw_count = 0;
		$r_input_str = check_badwords($input_str, "****", $bw_count);
		if ($bw_count > 0)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => $id_str,
				"errMsg" => "非法内容已被过滤",
				"updateValue" => $r_input_str,
			));

			return false;
		}

		$r_input_str = LML($input_str, 80);
		if (split_line($r_input_str, "", 256, $max_line_cnt) != $r_input_str)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => $id_str,
				"errMsg" => "内容超过长度限制",
				"updateValue" => $input_str,
			));

			return false;
		}

		return true;
	}

	$user_tz = (isset($_POST["user_tz"]) ? $_POST["user_tz"] : "");
	$photo = (isset($_POST["photo"]) ? intval($_POST["photo"]) : 0);
	$introduction = str_replace("\r\n", "\n", (isset($_POST["introduction"]) ? $_POST["introduction"] : ""));
	$sign_1 = str_replace("\r\n", "\n", (isset($_POST["sign_1"]) ? $_POST["sign_1"] : ""));
	$sign_2 = str_replace("\r\n", "\n", (isset($_POST["sign_2"]) ? $_POST["sign_2"] : ""));
	$sign_3 = str_replace("\r\n", "\n", (isset($_POST["sign_3"]) ? $_POST["sign_3"] : ""));

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	// Validate input data
	$timezone_identifiers = DateTimeZone::listIdentifiers();
	if (!in_array($user_tz, $timezone_identifiers, true))
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "user_tz",
			"errMsg" => "不存在的时区",
		));
	}

	check_input_data($introduction, "introduction", $result_set, 10);

	check_input_data($sign_1, "sign_1", $result_set, 10);
	check_input_data($sign_2, "sign_2", $result_set, 10);
	check_input_data($sign_3, "sign_3", $result_set, 10);

	if ($result_set["return"]["code"] != 0)
	{
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Validate photo file
	$photo_files = normalize_uploaded_files($_FILES['photo_file'] ?? array());

	if (count($photo_files) > 1)
	{
		$result_set["return"]["code"] = -1;
		array_push($result_set["return"]["errorFields"], array(
			"id" => "photo_file",
			"errMsg" => "只能上传单个文件",
		));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Store photo file
	$photo_uploaded = false;
	$ext = "";
	foreach ($photo_files as $photo_file)
	{
		if ($photo_file['error'] != UPLOAD_ERR_OK)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "photo_file",
				"errMsg" => "上传文件错误",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$filesize = $photo_file['size'];
		$filename = $photo_file['name'];
		$tmp_name = $photo_file['tmp_name'];

		if ($filesize <= 0)
		{
			continue;
		}

		if ($filesize > 1024 * 16)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "photo_file",
				"errMsg" => "文件大小超过限制",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		switch ($ext)
		{
			case "bmp":
			case "gif":
			case "jpg":
			case "jpeg":
			case "png":
			case "tif":
			case "tiff":
				break;
			default:
				$result_set["return"]["code"] = -1;
				array_push($result_set["return"]["errorFields"], array(
					"id" => "photo_file",
					"errMsg" => "不支持的文件扩展名",
				));

				mysqli_close($db_conn);
				exit(json_encode($result_set));
		}

		$finfo = new finfo(FILEINFO_MIME_TYPE);
		$mime_type = $finfo->file($tmp_name);
		$real_ext = array_search($mime_type, array(
				'bmp' => 'image/x-ms-bmp',
				'jpg' => 'image/jpeg',
				'png' => 'image/png',
				'gif' => 'image/gif',
				'tif' => 'image/tiff',
				), true);

		if ($real_ext === false)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "photo_file",
				"errMsg" => "不支持的文件格式",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if (($size = getimagesize($tmp_name))==NULL)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "photo_file",
				"errMsg" => "分析文件出错",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		if ($size[0] > 120 || $size[1] > 120)
		{
			$result_set["return"]["code"] = -1;
			array_push($result_set["return"]["errorFields"], array(
				"id" => "photo_file",
				"errMsg" => "图片尺寸超过限制",
			));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$file_path = "images/face/upload_photo/face_" . $_SESSION["BBS_uid"] . "." . $ext;

		if(!move_uploaded_file($tmp_name, $file_path))
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = "Copy file error";

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		$photo_uploaded = true;
	}

	try
	{
		bbs_q_exec($db_conn, "UPDATE user_pubinfo SET user_timezone = ?, introduction = ?, ".
			"sign_1 = ?, sign_2 = ?, sign_3 = ?, ".
			($photo_uploaded ? "photo = 999, photo_enable = 0, photo_ext = ?" : "photo = ?") .
			" WHERE UID = ?",
			array($user_tz, $introduction, $sign_1, $sign_2, $sign_3,
				($photo_uploaded ? $ext : $photo), $_SESSION["BBS_uid"]));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update data error: ",
			$e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Update user_tz in session data
	$_SESSION["BBS_user_tz"] = new DateTimeZone($user_tz);

	mysqli_close($db_conn);
	exit(json_encode($result_set));
