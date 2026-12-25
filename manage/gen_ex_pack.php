<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Package one generated excerpt tree (or all of them) for the desktop client.
	//
	// Output under gen_ex/pack/:
	//   <sid>.zip            layout: gen_ex/... plus the shared assets the pages reach
	//   <sid>.manifest.json  sha256/size of the archive and of each member
	//
	// The generated pages were written for the live site and carry a site-absolute
	// <base href="/gen_ex/..."> and /node_modules/jquery script. A desktop client
	// opens them from a local directory, so the archive writer drops the base tag
	// and rewrites the script to a relative path; every other asset reference on
	// the static pages is already relative and resolves with the same directory
	// structure as the site.
	//
	// Usage: php gen_ex_pack.php <sid|all> [output_dir]

	if (PHP_SAPI != "cli")
	{
		http_response_code(403);
		echo "Invalid usage";
		exit();
	}

	if ($_SERVER["argc"] < 2 || $_SERVER["argc"] > 3)
	{
		echo "Invalid usage";
		exit();
	}

	chdir(dirname($_SERVER["argv"][0]));

	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";

	function gen_ex_pack_section(mysqli $db_conn, int $sid, string $section_title, string $out_dir) : bool
	{
		$src_dir = "../gen_ex/$sid";

		if (!is_dir($src_dir))
		{
			echo ("[" . $sid . "]" . $section_title . " 尚未生成\n");
			return false;
		}

		if (!is_dir($out_dir) && !mkdir($out_dir, 0750, true))
		{
			echo ("Create output directory error: " . $out_dir . "\n");
			return false;
		}

		$row = bbs_q_one($db_conn, "SELECT ex_gen_tm, ex_update FROM section_config WHERE SID = ?",
			array($sid));
		$ex_gen_tm = ($row != null ? $row["ex_gen_tm"] : "");

		$tmp_zip = $out_dir . "/" . $sid . ".zip.tmp";
		$zip_path = $out_dir . "/" . $sid . ".zip";

		if (file_exists($tmp_zip))
		{
			unlink($tmp_zip);
		}

		$zip = new ZipArchive();
		if ($zip->open($tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true)
		{
			echo ("Open zip error: " . $tmp_zip . "\n");
			return false;
		}

		$files = array();
		$attachments = array();

		$add_string = function (string $path, string $content) use ($zip, &$files) : void
		{
			$zip->addFromString($path, $content);
			$files[$path] = array(
				"size" => strlen($content),
				"sha256" => hash("sha256", $content),
			);
		};

		$add_file = function (string $src, string $path) use ($zip, &$files) : void
		{
			$zip->addFile($src, $path);
			$files[$path] = array(
				"size" => filesize($src),
				"sha256" => hash_file("sha256", $src),
			);
		};

		// Shared assets around the per-section directory
		foreach (array("article.css", "list.css", "bbs.gif", "leafok.gif", "readme.txt") as $name)
		{
			$src = "../gen_ex/" . $name;
			if (is_file($src))
			{
				$add_file($src, "gen_ex/" . $name);
			}
		}

		if (is_file("../gen_ex/index.html"))
		{
			$content = (string) file_get_contents("../gen_ex/index.html");
			$add_string("gen_ex/index.html", $content);
		}

		// Expression icons referenced by the static article pages
		$icon_dir = "../bbs/images/expression";
		if (is_dir($icon_dir))
		{
			$icons = glob($icon_dir . "/*.gif");
			sort($icons);
			foreach ($icons as $icon)
			{
				$add_file($icon, "bbs/images/expression/" . basename($icon));
			}
		}

		// Offline copy of the script the gen_ex pages load for image sizing
		$jquery = "../node_modules/jquery/dist/jquery.min.js";
		if (is_file($jquery))
		{
			$add_file($jquery, "node_modules/jquery/dist/jquery.min.js");
		}
		else
		{
			error_log("gen_ex_pack: jquery is missing, offline images will stay hidden");
		}

		// Section tree
		$src_dir_abs = realpath($src_dir);
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($src_dir_abs, FilesystemIterator::SKIP_DOTS));

		$section_files = array();
		foreach ($iterator as $file)
		{
			if ($file->isFile())
			{
				$section_files[] = substr($file->getPathname(), strlen($src_dir_abs) + 1);
			}
		}
		sort($section_files);

		foreach ($section_files as $rel)
		{
			$rel = str_replace(DIRECTORY_SEPARATOR, "/", $rel);
			$path_in_zip = "gen_ex/" . $sid . "/" . $rel;
			$src = $src_dir_abs . "/" . $rel;
			$ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));

			if ($ext == "html" || $ext == "htm")
			{
				$content = (string) file_get_contents($src);

				// Drop the site-absolute base: the document's own directory is the same one
				$content = preg_replace('#\s*<base\s+href="/gen_ex/[^"]*"\s*/?>\s*#i', "\n", $content);

				// Rewrite the root-relative script URL relative to the archive root
				$depth = substr_count(dirname($path_in_zip), "/") + 1;
				$prefix = str_repeat("../", $depth);
				$content = str_replace('src="/node_modules/', 'src="' . $prefix . 'node_modules/', $content);

				preg_match_all('#attachment/([0-9]+\.[A-Za-z0-9]+)#', $content, $matches);
				foreach ($matches[1] as $attachment_name)
				{
					$attachments[$attachment_name] = true;
				}

				$add_string($path_in_zip, $content);
			}
			else
			{
				$add_file($src, $path_in_zip);
			}
		}

		// Referenced attachments, copied from the shared directory
		$attachment_names = array_keys($attachments);
		sort($attachment_names);
		$missing = 0;
		foreach ($attachment_names as $attachment_name)
		{
			$src = "../gen_ex/attachment/" . $attachment_name;
			if (!is_file($src))
			{
				error_log("gen_ex_pack: attachment " . $attachment_name . " of section " . $sid . " is missing");
				$missing++;
				continue;
			}
			$add_file($src, "gen_ex/attachment/" . $attachment_name);
		}

		if (!$zip->close())
		{
			echo ("Close zip error: " . $tmp_zip . "\n");
			return false;
		}

		if (!rename($tmp_zip, $zip_path))
		{
			echo ("Rename zip error: " . $zip_path . "\n");
			return false;
		}

		ksort($files);

		$manifest = array(
			"format" => 1,
			"sid" => $sid,
			"section_title" => $section_title,
			"ex_gen_tm" => $ex_gen_tm,
			"generated_at" => date("Y-m-d H:i:s"),
			"entry" => "gen_ex/" . $sid . "/index.html",
			"zip" => array(
				"name" => $sid . ".zip",
				"size" => filesize($zip_path),
				"sha256" => hash_file("sha256", $zip_path),
			),
			"missing_attachments" => $missing,
			"files" => $files,
		);

		$manifest_path = $out_dir . "/" . $sid . ".manifest.json";
		$manifest_json = json_encode($manifest,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
		if ($manifest_json === false ||
			file_put_contents($manifest_path, $manifest_json) === false)
		{
			echo ("Write manifest error: " . $manifest_path . "\n");
			return false;
		}

		echo ("[" . $sid . "]" . $section_title . " -> " . $zip_path .
			" (" . count($files) . " files, " . filesize($zip_path) . " bytes)\n");

		return true;
	}

	$target = $_SERVER["argv"][1];
	$out_dir = ($_SERVER["argc"] == 3 ? rtrim($_SERVER["argv"][2], "/") : "../gen_ex/pack");

	$ok = true;

	try
	{
		if ($target == "all")
		{
			$sections = bbs_q($db_conn,
				"SELECT section_config.SID, section_config.title FROM section_config
					INNER JOIN section_class ON section_config.CID = section_class.CID
					WHERE section_config.enable AND section_class.enable
					ORDER BY section_class.sort_order, section_config.sort_order");

			foreach ($sections as $section)
			{
				if (!is_dir("../gen_ex/" . intval($section["SID"])))
				{
					continue;
				}

				if (!gen_ex_pack_section($db_conn, intval($section["SID"]), $section["title"], $out_dir))
				{
					$ok = false;
				}
			}
		}
		else if (preg_match("/^[0-9]+$/", $target))
		{
			$sid = intval($target);
			$section = bbs_q_one($db_conn,
				"SELECT SID, title FROM section_config WHERE SID = ? AND enable", array($sid));

			if ($section == null)
			{
				echo ("版块不存在！\n");
				exit();
			}

			$ok = gen_ex_pack_section($db_conn, $sid, $section["title"], $out_dir);
		}
		else
		{
			echo "Invalid usage";
			exit();
		}
	}
	catch (BbsDbError $e)
	{
		bbs_cli_db_error("Query section error: ", $db_conn);
		$ok = false;
	}

	mysqli_close($db_conn);

	if (!$ok)
	{
		exit(1);
	}
