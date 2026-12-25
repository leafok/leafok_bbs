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

	function genexpack_run(array $args) : array
	{
		$out = tempnam(sys_get_temp_dir(), "genexpack_out_");
		$err = tempnam(sys_get_temp_dir(), "genexpack_err_");

		$cmd = escapeshellarg(PHP_BINARY);
		foreach ($args as $arg)
		{
			$cmd .= " " . escapeshellarg($arg);
		}
		$cmd = "cd " . escapeshellarg(BBS_ROOT . "/manage") . " && " . $cmd .
			" > " . escapeshellarg($out) . " 2> " . escapeshellarg($err);

		exec($cmd, $ignored, $status);

		$result = array(
			"status" => $status,
			"stdout" => (string) file_get_contents($out),
			"stderr" => (string) file_get_contents($err),
		);
		unlink($out);
		unlink($err);
		return $result;
	}

	function genexpack_rmdir(string $dir) : void
	{
		if (!is_dir($dir))
		{
			return;
		}
		foreach (scandir($dir) as $name)
		{
			if ($name == "." || $name == "..")
			{
				continue;
			}
			$path = $dir . "/" . $name;
			is_dir($path) ? genexpack_rmdir($path) : unlink($path);
		}
		rmdir($dir);
	}

	return array(
		"gen_ex_pack rejects invalid arguments" => function () {
			$cases = array(
				array(),
				array("4", "out", "extra"),
				array("not-a-section"),
			);

			foreach ($cases as $args)
			{
				$res = genexpack_run(array_merge(array(BBS_ROOT . "/manage/gen_ex_pack.php"), $args));
				$label = implode(" ", $args);
				assert_same(0, $res["status"], "'$label' must exit cleanly");
				assert_same("Invalid usage", trim($res["stdout"]), "'$label' must print the usage error");
				assert_not_contains("Fatal error", $res["stderr"], "'$label' must not fail on stderr");
			}
		},

		"gen_ex_pack builds a self-contained archive and manifest" => function () {
			$dirs = glob(BBS_ROOT . "/gen_ex/[0-9]*", GLOB_ONLYDIR);
			if (!$dirs)
			{
				skip_test("no generated excerpt section to package");
			}

			$sid = 0;
			foreach ($dirs as $dir)
			{
				if (is_readable($dir . "/index.html"))
				{
					$sid = intval(basename($dir));
					break;
				}
			}
			if ($sid == 0)
			{
				skip_test("generated excerpt sections are not readable");
			}

			$out = sys_get_temp_dir() . "/genexpack_test_" . getmypid() . "_" . $sid;
			genexpack_rmdir($out);
			mkdir($out, 0750, true);

			try
			{
				$res = genexpack_run(array(BBS_ROOT . "/manage/gen_ex_pack.php", (string) $sid, $out));
				assert_same(0, $res["status"], "pack exits cleanly: " . $res["stderr"] . $res["stdout"]);
				assert_contains("[" . $sid . "]", $res["stdout"], "pack reports the section");

				$zip_path = $out . "/" . $sid . ".zip";
				$manifest_path = $out . "/" . $sid . ".manifest.json";
				assert_true(is_file($zip_path), "the archive is written");
				assert_true(is_file($manifest_path), "the manifest is written");

				$manifest = json_decode((string) file_get_contents($manifest_path), true);
				assert_true(is_array($manifest), "the manifest is JSON");
				assert_same(1, $manifest["format"], "the manifest format is declared");
				assert_same($sid, $manifest["sid"], "the manifest names the section");
				assert_same("gen_ex/" . $sid . "/index.html", $manifest["entry"], "the entry is the section index");
				assert_same(filesize($zip_path), $manifest["zip"]["size"], "the archive size is recorded");
				assert_same(hash_file("sha256", $zip_path), $manifest["zip"]["sha256"], "the archive digest matches");

				$zip = new ZipArchive();
				assert_true($zip->open($zip_path) === true, "the archive opens");
				assert_same($zip->numFiles, count($manifest["files"]),
					"the manifest lists every archive member");

				assert_true($zip->locateName($manifest["entry"]) !== false, "the entry exists in the archive");
				assert_true($zip->locateName("node_modules/jquery/dist/jquery.min.js") !== false,
					"the offline script is bundled");
				assert_true($zip->locateName("gen_ex/article.css") !== false, "the shared stylesheet is bundled");

				$rewritten = 0;
				$checked = 0;
				$referenced = array();
				for ($i = 0; $i < $zip->numFiles; $i++)
				{
					$name = $zip->getNameIndex($i);
					$meta = $manifest["files"][$name] ?? null;
					assert_true(is_array($meta), "manifest has an entry for $name");
					$data = $zip->getFromIndex($i);
					assert_same(strlen($data), $meta["size"], "size matches for $name");
					assert_same(hash("sha256", $data), $meta["sha256"], "digest matches for $name");

					if (substr($name, 0, strlen("gen_ex/" . $sid . "/")) == "gen_ex/" . $sid . "/" &&
						substr($name, -5) == ".html")
					{
						$checked++;
						if (preg_match_all('#attachment/([0-9]+\.[A-Za-z0-9]+)#', $data, $att))
						{
							foreach ($att[1] as $att_name)
							{
								$referenced[$att_name] = true;
							}
						}
						if (str_contains($data, '<base href="/gen_ex/'))
						{
							fail_test("$name still carries the site-absolute base tag");
						}
						if (str_contains($data, 'src="/node_modules/'))
						{
							fail_test("$name still carries a root-relative script URL");
						}
						if (str_contains($data, "node_modules/jquery/dist/jquery.min.js"))
						{
							$rewritten++;
						}
					}
				}

				// The count is the packer's own cross-check against the live gen_ex tree, so
				// recompute it from the archive: a deployment that pruned an attachment makes
				// the number non-zero without failing the packer
				$missing_in_zip = 0;
				foreach (array_keys($referenced) as $att_name)
				{
					if ($zip->locateName("gen_ex/attachment/" . $att_name) === false)
					{
						$missing_in_zip++;
					}
				}
				assert_same($missing_in_zip, $manifest["missing_attachments"],
					"the manifest's missing-attachment count matches the archive");

				$zip->close();
				assert_true($checked > 0, "the section has HTML pages to inspect");
				if ($rewritten == 0)
				{
					skip_test("the generated pages predate the jquery reference; nothing to rewrite");
				}
			}
			finally
			{
				genexpack_rmdir($out);
			}
		},
	);
