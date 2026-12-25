<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!defined("_BBS_BOOTSTRAP_"))
	{
		define("_BBS_BOOTSTRAP_", 1);

		// Built from this file's own directory so an entry script outside bbs/ can
		// use it too - the modules below keep their original relative requires,
		// which point at the same fenglin/ layout from either directory.
		require_once __DIR__ . "/../lib/common.inc.php";
		require_once __DIR__ . "/../lib/db_open.inc.php";
		require_once __DIR__ . "/../lib/client_addr.inc.php";
		require_once __DIR__ . "/../lib/db_query.inc.php";
		require_once __DIR__ . "/../lib/cache_ver.inc.php";
		require_once __DIR__ . "/../lib/origin.inc.php";
		require_once __DIR__ . "/session_init.inc.php";
		require_once __DIR__ . "/theme.inc.php";

		// Set while a transaction is open and unfinished
		$BBS_tx_open = false;

		// The envelope every entry point answers with
		function bbs_result_set() : array
		{
			return array(
				"return" => array(
					"code" => 0,
					"message" => "",
					"errorFields" => array(),
				)
			);
		}

		// Rolls back an unfinished transaction, closes the connection and answers
		function bbs_json(array $result_set, int $status = 200) : never
		{
			global $db_conn;

			if ($status != 200)
			{
				http_response_code($status);
			}

			header("Content-Type:application/json; charset=utf-8");

			bbs_tx_rollback();
			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}

		function bbs_fail(array $result_set, int $code, string $message) : never
		{
			$result_set["return"]["code"] = $code;
			$result_set["return"]["message"] = $message;

			bbs_json($result_set);
		}

		function bbs_fail_field(array $result_set, int $code, string $id, string $errMsg) : never
		{
			$result_set["return"]["code"] = $code;
			array_push($result_set["return"]["errorFields"], array(
				"id" => $id,
				"errMsg" => $errMsg,
			));

			bbs_json($result_set);
		}

		// Turns a query failure into the response shape the pages already expect,
		// keeping only the envelope and the exit here
		function bbs_fail_db(array $result_set, string $prefix, BbsDbError $e) : never
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged($prefix, $e->getMessage(), $e->sql);

			bbs_json($result_set);
		}

		// Returns the view file for the caller to include, so the view keeps the
		// entry script scope; answers JSON when no theme provides the view
		function bbs_render(string $view, array $result_set) : string
		{
			global $db_conn;
			global $BBS_theme_set;

			// A tn= naming a registered theme applies to this request only: the XML feeds and
			// the desktop client's JSON views are called that way, never through a saved choice
			$theme = (isset($_GET["tn"]) && is_string($_GET["tn"]) &&
				isset($BBS_theme_set[trim($_GET["tn"])]) ?
				trim($_GET["tn"]) : ($_SESSION["BBS_theme_name"] ?? ""));

			$file = get_theme_file($view, $theme);
			if ($file == null)
			{
				bbs_json($result_set); // ends the response and closes the connection
			}

			bbs_tx_rollback();
			mysqli_close($db_conn);

			return $file;
		}

		function bbs_tx_begin() : void
		{
			global $db_conn, $BBS_tx_open;

			if (!$db_conn->begin_transaction())
			{
				throw new BbsDbError($db_conn->error);
			}

			$BBS_tx_open = true;
			register_shutdown_function("bbs_tx_guard");
		}

		function bbs_tx_commit() : void
		{
			global $db_conn, $BBS_tx_open;

			$BBS_tx_open = false;

			if (!$db_conn->commit())
			{
				throw new BbsDbError($db_conn->error);
			}
		}

		// Does nothing once the transaction was ended explicitly
		function bbs_tx_rollback() : void
		{
			global $db_conn, $BBS_tx_open;

			if (!$BBS_tx_open)
			{
				return;
			}

			$BBS_tx_open = false;
			$db_conn->rollback();
		}

		// An exit() between begin and commit used to leave the transaction to the
		// connection teardown; roll it back here so the outcome is deterministic
		function bbs_tx_guard() : void
		{
			global $db_conn, $BBS_tx_open;

			if ($BBS_tx_open && $db_conn instanceof mysqli)
			{
				bbs_tx_rollback();
			}
		}

		// Browsers attach Origin to every cross origin POST, and Referer covers the
		// ones that do not; a request carrying neither is left to the validation in
		// the entry itself, since no browser omits both
		function bbs_check_write_origin(array $result_set) : void
		{
			if (bbs_write_origin_mismatch())
			{
				bbs_fail($result_set, -1, "请求来源不被允许");
			}
		}
	}
