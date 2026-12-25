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

	require_once BBS_ROOT . "/lib/upload.inc.php";

	return array(
		"normalize_uploaded_files handles a single file input" => function () {
			// <input type="file" name="photo_file"> reports scalar fields, so
			// count() on them would be fatal on PHP 8
			$uploads = normalize_uploaded_files(array(
				"error" => UPLOAD_ERR_OK,
				"size" => 1200,
				"name" => "face.gif",
				"tmp_name" => "/tmp/phpAA",
			));

			assert_same(1, count($uploads), "one upload reported");
			assert_same(UPLOAD_ERR_OK, $uploads[0]["error"], "error carried over");
			assert_same(1200, $uploads[0]["size"], "size carried over");
			assert_same("face.gif", $uploads[0]["name"], "name carried over");
			assert_same("/tmp/phpAA", $uploads[0]["tmp_name"], "tmp_name carried over");
			assert_same(array("error", "size", "name", "tmp_name"), array_keys($uploads[0]),
				"the entry is fully normalized");
		},
		"normalize_uploaded_files drops an untouched file input" => function () {
			assert_same(array(), normalize_uploaded_files(array(
				"error" => UPLOAD_ERR_NO_FILE,
				"size" => 0,
				"name" => "",
				"tmp_name" => "",
			)), "an empty single input is not an upload");

			$uploads = normalize_uploaded_files(array(
				"error" => array(UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE),
				"size" => array(0, 30, 0),
				"name" => array("", "a.png", ""),
				"tmp_name" => array("", "/tmp/phpBB", ""),
			));

			assert_same(1, count($uploads), "only the filled slot survives");
			assert_same("a.png", $uploads[0]["name"], "remaining order preserved");
		},
		"normalize_uploaded_files keeps failed uploads visible" => function () {
			// Anything other than UPLOAD_ERR_NO_FILE must stay so the caller can
			// report it instead of silently ignoring the user's file
			$uploads = normalize_uploaded_files(array(
				"error" => array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_PARTIAL),
				"size" => array(0, 0),
				"name" => array("big.gif", "half.gif"),
				"tmp_name" => array("", ""),
			));

			assert_same(2, count($uploads), "both failures are reported");
			assert_same(UPLOAD_ERR_INI_SIZE, $uploads[0]["error"], "first error code");
			assert_same(UPLOAD_ERR_PARTIAL, $uploads[1]["error"], "second error code");
		},
		"normalize_uploaded_files handles a file list input" => function () {
			// <input type="file" name="attachment[]" multiple>
			$uploads = normalize_uploaded_files(array(
				"error" => array(UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK),
				"size" => array(10, 20, 30),
				"name" => array("a.txt", "b.txt", "c.txt"),
				"tmp_name" => array("/tmp/p1", "/tmp/p2", "/tmp/p3"),
			));

			assert_same(3, count($uploads), "every slot normalized");
			assert_same(array("a.txt", "b.txt", "c.txt"),
				array_column($uploads, "name"), "names keep their order");
			assert_same(array("/tmp/p1", "/tmp/p2", "/tmp/p3"),
				array_column($uploads, "tmp_name"), "temp paths keep their order");
		},
		"attachment type check covers pdf, office and the existing images" => function () {
			$files = array();
			$sample = function (string $name, string $content) use (&$files) : array {
				$path = tempnam(sys_get_temp_dir(), "upload");
				file_put_contents($path, $content);
				$files[] = $path;
				return array($name, $path);
			};

			try {
				list($name, $path) = $sample("report.pdf",
					"%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"a pdf is accepted");

				list($name, $path) = $sample("REPORT.PDF", "%PDF-1.4\n%%EOF\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"the extension is matched case-insensitively");

				list($name, $path) = $sample("face.gif", "GIF89a" . str_repeat("\0", 16));
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"an existing image type still passes");

				list($name, $path) = $sample("notes.txt", "hello\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"plain text still passes");

				list($name, $path) = $sample("table.csv", "a,b\n1,2\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"csv is accepted");

				list($name, $path) = $sample("notes.md", "# Title\n\n- item\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"markdown is accepted as text");

				list($name, $path) = $sample("notes.markdown", "# Title\n");
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"the long markdown extension is accepted");

				list($name, $path) = $sample("renamed.md", "GIF89a" . str_repeat("\0", 16));
				assert_same(UPLOAD_ATTACHMENT_BAD_MIME, upload_attachment_check($name, $path),
					"an image named md is refused");

				// An empty zip is the smallest real zip container, and OOXML/ODF files are
				// zip containers, so the same bytes stand in for a docx here
				$zip = "PK\x05\x06" . str_repeat("\0", 18);
				list($name, $path) = $sample("book.zip", $zip);
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"a zip is accepted");

				list($name, $path) = $sample("letter.docx", $zip);
				assert_same(UPLOAD_ATTACHMENT_OK, upload_attachment_check($name, $path),
					"a zip container named docx is accepted");

				list($name, $path) = $sample("fake.pdf", "just text\n");
				assert_same(UPLOAD_ATTACHMENT_BAD_MIME, upload_attachment_check($name, $path),
					"content that is not a pdf is refused");

				list($name, $path) = $sample("renamed.gif", "%PDF-1.4\n%%EOF\n");
				assert_same(UPLOAD_ATTACHMENT_BAD_MIME, upload_attachment_check($name, $path),
					"a pdf named gif is refused");

				list($name, $path) = $sample("setup.exe", "MZ");
				assert_same(UPLOAD_ATTACHMENT_BAD_EXT, upload_attachment_check($name, $path),
					"an unlisted extension is refused");

				assert_same(UPLOAD_ATTACHMENT_BAD_MIME,
					upload_attachment_check("gone.pdf", "/nonexistent/upload.tmp"),
					"a missing temporary file is refused");
			}
			finally
			{
				foreach ($files as $file)
				{
					@unlink($file);
				}
			}
		},
		"attachment size check follows the configured limit" => function () {
			assert_true(upload_attachment_size_ok(10 * 1024 * 1024, 10),
				"exactly 10MB fits a 10MB limit");
			assert_true(!upload_attachment_size_ok(10 * 1024 * 1024 + 1, 10),
				"one byte over the limit is refused");
			assert_true(upload_attachment_size_ok(1024, 2), "a small file fits");
			assert_true(!upload_attachment_size_ok(2 * 1024 * 1024 + 1, 2),
				"the same check at a 2MB limit");
		},
		"normalize_uploaded_files tolerates missing keys" => function () {
			assert_same(array(), normalize_uploaded_files(array()), "no error key, no upload");
			assert_same(array(), normalize_uploaded_files(array("name" => "x.gif")),
				"an entry without an error code is unusable");

			$uploads = normalize_uploaded_files(array("error" => array(UPLOAD_ERR_OK)));
			assert_same(1, count($uploads), "error alone still yields one entry");
			assert_same(null, $uploads[0]["tmp_name"], "absent fields are null, so callers reject them");
		},
	);
