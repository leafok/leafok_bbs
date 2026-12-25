<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Turns one $_FILES entry into a list of uploads, covering both the scalar
	// fields of <input name="file"> and the arrays of name="file[]".
	// Empty inputs (UPLOAD_ERR_NO_FILE) are dropped so they neither count
	// against per-user limits nor fail as bad uploads.
	function normalize_uploaded_files(array $files) : array
	{
		if (!isset($files["error"]))
		{
			return array();
		}

		$count = (is_array($files["error"]) ? count($files["error"]) : 1);
		$uploads = array();

		for ($i = 0; $i < $count; $i++)
		{
			$upload = array();
			foreach (array("error", "size", "name", "tmp_name") as $field)
			{
				$value = null;
				if (isset($files[$field]))
				{
					$value = (is_array($files[$field]) ? ($files[$field][$i] ?? null) : $files[$field]);
				}

				$upload[$field] = $value;
			}

			if ($upload["error"] == UPLOAD_ERR_NO_FILE)
			{
				continue;
			}

			$uploads[] = $upload;
		}

		return $uploads;
	}

	// Attachment types the article uploader accepts, with the MIME types each extension may
	// carry. The list is per extension: a file has to look like what its name claims, which
	// the old one-MIME-per-extension table did not enforce. Office documents are OLE
	// containers and OOXML/ODF files are zip containers, so libmagic's container-level
	// answers are accepted next to the exact type.
	const UPLOAD_ATTACHMENT_OK = 0;
	const UPLOAD_ATTACHMENT_BAD_EXT = -1;
	const UPLOAD_ATTACHMENT_BAD_MIME = -2;

	function upload_attachment_size_ok(int $size, int $limit_mb) : bool
	{
		return $size <= $limit_mb * 1024 * 1024;
	}

	function upload_attachment_check(string $filename, string $tmp_name) : int
	{
		static $types = array(
			"bmp" => array("image/x-ms-bmp", "image/bmp"),
			"gif" => array("image/gif"),
			"jpg" => array("image/jpeg"),
			"jpeg" => array("image/jpeg"),
			"png" => array("image/png"),
			"tif" => array("image/tiff"),
			"tiff" => array("image/tiff"),
			"webp" => array("image/webp"),
			"txt" => array("text/plain"),
			"csv" => array("text/csv", "text/plain"),
			"md" => array("text/markdown", "text/plain"),
			"markdown" => array("text/markdown", "text/plain"),
			"pdf" => array("application/pdf"),
			"zip" => array("application/zip", "application/x-zip-compressed"),
			"rar" => array("application/x-rar", "application/vnd.rar", "application/x-rar-compressed"),
			"7z" => array("application/x-7z-compressed"),
			"doc" => array("application/msword", "application/vnd.ms-office", "application/x-ole-storage", "application/CDFV2"),
			"xls" => array("application/vnd.ms-excel", "application/vnd.ms-office", "application/x-ole-storage", "application/CDFV2"),
			"ppt" => array("application/vnd.ms-powerpoint", "application/vnd.ms-office", "application/x-ole-storage", "application/CDFV2"),
			"docx" => array("application/vnd.openxmlformats-officedocument.wordprocessingml.document", "application/zip"),
			"xlsx" => array("application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "application/zip"),
			"pptx" => array("application/vnd.openxmlformats-officedocument.presentationml.presentation", "application/zip"),
			"odt" => array("application/vnd.oasis.opendocument.text", "application/zip"),
			"ods" => array("application/vnd.oasis.opendocument.spreadsheet", "application/zip"),
			"odp" => array("application/vnd.oasis.opendocument.presentation", "application/zip"),
		);

		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		if (!isset($types[$ext]))
		{
			return UPLOAD_ATTACHMENT_BAD_EXT;
		}

		if (!is_file($tmp_name))
		{
			return UPLOAD_ATTACHMENT_BAD_MIME;
		}

		$finfo = new finfo(FILEINFO_MIME_TYPE);
		$mime = $finfo->file($tmp_name);

		return (is_string($mime) && in_array($mime, $types[$ext], true)) ?
			UPLOAD_ATTACHMENT_OK : UPLOAD_ATTACHMENT_BAD_MIME;
	}

