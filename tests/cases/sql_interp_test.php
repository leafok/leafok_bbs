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

	// Static guards over the sources the pages run from. The bound statements
	// themselves are exercised against the lbbs schema in lbbs_bound_test.php; what
	// these cases watch is the shape of the code, so that a value cannot move back
	// into the text of a statement without the suite noticing.

	// The same directory list as fail_db_test.php: tracked sources only, because an ignored
	// directory differs from machine to machine and the case would then measure the machine
	const SI_DIRS = array("bbs", "lib", "manage", "scripts", "gen_ex", "export_xml", "stat");

	// A double quoted string that carries SQL and then a quote with a variable
	// directly behind it puts the value in a quoted position by building the text.
	// A value that is escaped and concatenated is not this shape, which is why the
	// case below is named for what it can see.
	const SI_INTERP = '/"[^"]*(SELECT|INSERT INTO|UPDATE |DELETE FROM|WHERE|LIKE|VALUES|SET |REGEXP|ORDER BY|GROUP BY)[^"\']*\'(\s*)(\$|\{)/s';

	// Splicing covers the case the literal scan cannot see: a placeholder that is
	// replaced in the text at the call site rather than bound
	const SI_SPLICE = '/bbs_q[a-z_]*\([^;]*(str_replace|substr_replace|preg_replace)\(/s';

	// Escape and concatenate is the shape the two conversions left behind. It is not
	// injectable, but it is the shape a new site would have to be reviewed for, so the
	// count and the file set are pinned rather than left to a code review memory
	const SI_ESCAPE = '/real_escape_string\s*\(/';

	function si_escape_map() : array
	{
		$map = array();

		foreach (si_files() as $file)
		{
			$seen = (int) preg_match_all(SI_ESCAPE, (string) file_get_contents($file));
			if ($seen > 0)
			{
				$map[substr($file, strlen(BBS_ROOT) + 1)] = $seen;
			}
		}

		ksort($map);

		return $map;
	}

	function si_files() : array
	{
		static $files = null;

		if ($files == null)
		{
			$files = array();
			foreach (SI_DIRS as $dir)
			{
				if (!is_dir(BBS_ROOT . "/" . $dir))
				{
					continue;
				}

				$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BBS_ROOT . "/" . $dir));
				foreach ($it as $fi)
				{
					if (!$fi->isDir() && strcasecmp(substr($fi->getFilename(), -4), ".php") == 0)
					{
						array_push($files, $fi->getPathname());
					}
				}
			}
			sort($files);
		}

		return $files;
	}

	// Returns file:line for every match, which is what makes a failure actionable
	function si_hits(string $pattern) : array
	{
		$hits = array();
		$seen = 0;

		foreach (si_files() as $file)
		{
			$text = file_get_contents($file);
			assert_true($text !== false, "cannot read " . $file);

			if (!preg_match_all($pattern, $text, $found, PREG_OFFSET_CAPTURE))
			{
				continue;
			}

			$seen += count($found[0]);
			foreach ($found[0] as $match)
			{
				array_push($hits, substr($file, strlen(BBS_ROOT) + 1) . ":" .
					(substr_count(substr($text, 0, $match[1]), "\n") + 1));
			}
		}

		return array($seen, $hits);
	}

	return array(
		// Without this case a pattern that matches nothing would report the same clean
		// result as a pattern that guards the shape, and the suite could not tell them
		// apart. Both fixtures are lines the repository actually carried.
		"the literal scan reads the shape it claims to read" => function () {
			$old = '	$sql = "SELECT FID, name FROM ex_dir WHERE dir = \'$current_dir\' AND enable FOR SHARE";' . "\n";
			$new = '	$sql = "SELECT FID, name FROM ex_dir WHERE dir = ? AND enable FOR SHARE";' . "\n";

			// The pre conversion shape of the same statement, spread over two lines of
			// the source: the scan runs over the file text, so a literal that continues
			// on the next line is still one literal
			$old_split = '	$sql = "SELECT FID, dir FROM ex_dir WHERE SID = $sid AND dir LIKE' . "\n" .
				'				\'$current_dir%\' FOR UPDATE";';

			assert_same(1, preg_match_all(SI_INTERP, $old, $unused), "the quoted literal is a hit");
			assert_same(1, preg_match_all(SI_INTERP, $old_split, $unused), "a literal carried over the line break is a hit");
			assert_same(0, preg_match_all(SI_INTERP, $new, $unused), "the placeholder is not");

			// Named so that the blind spot stays known rather than looking like coverage
			$concat = '$sql = "SELECT FID FROM ex_dir WHERE dir = \'" . $safe . "\'";';
			assert_same(0, preg_match_all(SI_INTERP, $concat, $unused),
				"an escaped value concatenated into the text is outside what this scan sees");

			assert_same(1, preg_match_all(SI_SPLICE,
				'$rows = bbs_q($db, str_replace("?", $dir . "%", $sql), array($sid));' . "\n", $unused),
				"a value spliced into the statement at the call site is a splice hit");
			assert_same(0, preg_match_all(SI_SPLICE,
				'$rows = bbs_q($db, $sql, array($sid, $dir . "%"));' . "\n", $unused),
				"the same statement with the value bound is not");
		},
		"no page interpolates a variable into a quoted SQL position" => function () {
			list($seen, $hits) = si_hits(SI_INTERP);

			// Guards the scan against its own scope: 141 files carried the old shape and
			// the converted tree must still be scanned
			assert_true(count(si_files()) > 140, "the scan covers the application sources: " . count(si_files()) . " files");

			assert_same(array(), $hits, $seen . " statement(s) build a value into a quoted position: " .
				implode(", ", array_slice($hits, 0, 6)));
		},
		"no page splices a value into a statement at the call site" => function () {
			list($seen, $hits) = si_hits(SI_SPLICE);

			assert_same(array(), $hits, $seen . " bound call(s) edit their statement before running it: " .
				implode(", ", array_slice($hits, 0, 6)));
		},
		// A revert to mysqli_query would not be caught by the two scans above when the
		// value is escaped first, so the count of calls through the bound helpers is
		// pinned as well
		"the pages keep reaching the database through the bound helpers" => function () {
			$calls = 0;

			foreach (si_files() as $file)
			{
				$calls += (int) preg_match_all('/\bbbs_q(_one|_value|_exec)?\s*\(/', (string) file_get_contents($file));
			}

			assert_true($calls >= 80, "the bound helpers are still in use at every converted site: counted " . $calls);
		},
		// search_article v1 is maintenance only and gen_ex_list builds the static tree, so
		// these nine stay as they are. What has to be impossible is a tenth somewhere else.
		"escape and concatenate is confined to the two files it was left in" => function () {
			$shape = '$like = "%" . mysqli_real_escape_string($db_conn, $title) . "%";';
			$bound_shape = '$rows = bbs_q($db, $sql, array($title));';

			assert_same(1, (int) preg_match_all(SI_ESCAPE, $shape, $unused), "an escaped site is counted");
			assert_same(1, (int) preg_match_all(SI_ESCAPE, '$s = $db_conn->real_escape_string($t);', $unused),
				"in either spelling");
			assert_same(0, (int) preg_match_all(SI_ESCAPE, $bound_shape, $unused), "a bound call is not");

			assert_same(array("bbs/search_article.php" => 6, "manage/gen_ex_list.php" => 3), si_escape_map(),
				"the sites that build a value into a statement after escaping it");
		},
	);
