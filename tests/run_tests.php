<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// CLI-only test runner for the bbs pages.
	//
	// Usage:
	//   php tests/run_tests.php              # run everything
	//   php tests/run_tests.php public       # only case files whose name matches "public"
	//   BBS_TEST_URL=http://host/bbs php tests/run_tests.php
	//
	// HTTP cases need a reachable deployment. When the base URL does not answer
	// they report SKIP instead of failing, so the suite still works offline.

	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	define("BBS_ROOT", dirname(__DIR__));
	define("BBS_DIR", BBS_ROOT . "/bbs");
	define("BBS_TEST_BASE", rtrim(getenv("BBS_TEST_URL") ?: "http://www-dev.wk/bbs", "/"));

	class SkipTest extends Exception {}
	class AssertFail extends Exception {}

	function fail_test(string $message) : void
	{
		throw new AssertFail($message);
	}

	function assert_true($condition, string $message) : void
	{
		if (!$condition)
		{
			fail_test($message);
		}
	}

	function assert_same($expected, $actual, string $message) : void
	{
		if ($expected !== $actual)
		{
			fail_test($message . " (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")");
		}
	}

	function assert_contains(string $needle, string $haystack, string $message) : void
	{
		if (!str_contains($haystack, $needle))
		{
			fail_test($message . " (missing " . var_export($needle, true) . ")");
		}
	}

	function assert_not_contains(string $needle, string $haystack, string $message) : void
	{
		if (str_contains($haystack, $needle))
		{
			fail_test($message . " (unexpected " . var_export($needle, true) . ")");
		}
	}

	function skip_test(string $message) : void
	{
		throw new SkipTest($message);
	}

	function bbs_response_meta(array $lines) : array
	{
		$status = 0;
		$headers = array();
		foreach ($lines as $line)
		{
			if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match))
			{
				$status = intval($match[1]);
			}
			else if (str_contains($line, ":"))
			{
				list($name, $value) = explode(":", $line, 2);
				$headers[strtolower(trim($name))] = trim($value);
			}
		}

		return array("status" => $status, "headers" => $headers);
	}

	// Single HTTP GET without following redirects; returns status, headers and body.
	function bbs_http(string $url, int $timeout = 5, array $headers = array()) : array | null
	{
		$context = stream_context_create(array("http" => array(
			"method"			=> "GET",
			"follow_location"	=> 0,
			"ignore_errors"		=> true,
			"timeout"			=> $timeout,
			"header"			=> array_merge(array("User-Agent: fenglin-bbs-tests/1.0"), $headers),
		)));

		$body = @file_get_contents($url, false, $context);
		if ($body === false)
		{
			return null;
		}

		$meta = bbs_response_meta($http_response_header);

		return array("status" => $meta["status"], "body" => $body, "headers" => $meta["headers"]);
	}

	// Single HTTP POST, for the request shapes the pages answer with JSON
	function bbs_http_post(string $url, string $content, array $headers = array(), int $timeout = 5) : array | null
	{
		$context = stream_context_create(array("http" => array(
			"method"			=> "POST",
			"content"			=> $content,
			"follow_location"	=> 0,
			"ignore_errors"		=> true,
			"timeout"			=> $timeout,
			"header"			=> array_merge(array("User-Agent: fenglin-bbs-tests/1.0"), $headers),
		)));

		$body = @file_get_contents($url, false, $context);
		if ($body === false)
		{
			return null;
		}

		$meta = bbs_response_meta($http_response_header);

		return array("status" => $meta["status"], "body" => $body, "headers" => $meta["headers"]);
	}

	function bbs_server() : void
	{
		static $reachable = null;
		if ($reachable === null)
		{
			$reachable = (bbs_http(BBS_TEST_BASE . "/main.php") !== null);
		}
		if (!$reachable)
		{
			skip_test("no response from " . BBS_TEST_BASE . " (override with BBS_TEST_URL)");
		}
	}

	function bbs_get(string $path, array $headers = array()) : array
	{
		bbs_server();
		$res = bbs_http(BBS_TEST_BASE . "/" . ltrim($path, "/"), 5, $headers);
		if ($res === null)
		{
			fail_test("request failed: $path");
		}
		return $res;
	}

	function bbs_post(string $path, string $content = "", array $headers = array()) : array
	{
		bbs_server();
		$res = bbs_http_post(BBS_TEST_BASE . "/" . ltrim($path, "/"), $content, $headers);
		if ($res === null)
		{
			fail_test("request failed: $path");
		}
		return $res;
	}

	$filter = $argv[1] ?? "";

	// a theme's own cases live under tests/themes, so adding a skin does not touch the shared suite
	// and nothing that only a theme needs is placed inside the served tree; both directories are
	// globbed into one sorted list, so the filter and the run order work the same across them
	$files = array_merge((array) glob(__DIR__ . "/cases/*_test.php"),
		(array) glob(__DIR__ . "/themes/*_test.php"));
	sort($files);
	if (!$files)
	{
		echo "No case files found under tests/cases or tests/themes\n";
		exit(1);
	}

	$counts = array("PASS" => 0, "FAIL" => 0, "SKIP" => 0);
	$failures = array();
	$started = microtime(true);

	foreach ($files as $file)
	{
		if ($filter !== "" && !str_contains(basename($file), $filter))
		{
			continue;
		}

		$tests = include $file;
		if (!is_array($tests))
		{
			$counts["FAIL"]++;
			$failures[] = basename($file) . " did not return a test array";
			echo "FAIL  " . basename($file) . " did not return a test array\n";
			continue;
		}

		foreach ($tests as $name => $test)
		{
			$label = basename($file, ".php") . " :: " . $name;

			// a case that resolves a view key stands in for a request handing over to its view, and
			// the query layer remembers that for the rest of the process; the next case is a new
			// request, so the flag is cleared the way the session and the buffers are
			if (function_exists("bbs_db_view_only"))
			{
				bbs_db_view_only(false);
			}

			try
			{
				$test();
				$counts["PASS"]++;
				echo "PASS  $label\n";
			}
			catch (SkipTest $e)
			{
				$counts["SKIP"]++;
				echo "SKIP  $label (" . $e->getMessage() . ")\n";
			}
			catch (Throwable $e)
			{
				$counts["FAIL"]++;
				$failures[] = $label . " — " . $e->getMessage();
				echo "FAIL  $label — " . $e->getMessage() . "\n";
			}
		}
	}

	$elapsed = round(microtime(true) - $started, 2);
	echo "\n" . $counts["PASS"] . " passed, " . $counts["FAIL"] . " failed, " . $counts["SKIP"] . " skipped in {$elapsed}s\n";

	if ($counts["FAIL"] > 0)
	{
		echo "\nFailures:\n";
		foreach ($failures as $failure)
		{
			echo "  - $failure\n";
		}
		exit(1);
	}

	exit(0);
