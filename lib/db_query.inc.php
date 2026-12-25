<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!defined("_BBS_DB_QUERY_"))
	{
		define("_BBS_DB_QUERY_", 1);

		// Raised for any prepare/execute failure. $sql stays out of the message so
		// a query can never reach the client through the error text.
		class BbsDbError extends RuntimeException
		{
			public string $sql = "";
		}

		// The client-visible half of a query failure. A driver error names tables and
		// columns and a statement carries the submitted values, so both belong in the
		// error log; the caller learns only that the operation failed, since no
		// client-side retry differs. Callers keep their own envelope and exit shape.
		function bbs_db_error_logged(string $prefix, string $detail, string $sql = "") : string
		{
			error_log("bbs: " . $prefix . $detail . ($sql !== "" ? " | " . $sql : ""));

			return "数据库操作失败，请稍后重试";
		}

		// The batch jobs answer on stdout, which is what cron redirects or mails
		// somewhere. The step name is what an operator acts on and carries no schema
		// detail, so it stays on stdout; the driver text goes to the error log instead of
		// travelling with output that may end up somewhere unexpected.
		function bbs_cli_db_error(string $prefix, mysqli $db_conn) : void
		{
			error_log("bbs: " . $prefix . mysqli_error($db_conn));

			echo rtrim($prefix, " :") . "\n";
		}

		// Raised when a statement is asked for after the page has handed over to its view. A view is
		// included once the read transaction is rolled back and the connection closed, so a query from
		// a view is not a slow path or a data problem - it is a bug in the view, and the page that
		// would have shown it is already half written. It is a LogicException rather than a BbsDbError
		// because the 73 catch (BbsDbError) blocks in the entry scripts would otherwise turn a
		// programming error into the "database operation failed" envelope a reader could retry.
		function bbs_db_view_only(?bool $view = null) : bool
		{
			static $in_view = false;

			if ($view !== null)
			{
				$in_view = $view;
			}

			return $in_view;
		}

		function bbs_stmt(mysqli $db_conn, string $sql, array $params) : mysqli_stmt
		{
			if (bbs_db_view_only())
			{
				throw new LogicException("a view must not query the database: the connection is closed " .
					"before the view is included, so what a view needs belongs in the entry script");
			}

			$stmt = $db_conn->prepare($sql);
			if ($stmt === false)
			{
				$e = new BbsDbError($db_conn->error);
				$e->sql = $sql;
				throw $e;
			}

			// The statement is already prepared before the parameters are checked,
			// so every failure below has to close it instead of leaking it for the
			// rest of the request.
			try
			{
				if (count($params) != $stmt->param_count)
				{
					// Reported as a driver failure rather than a PHP fatal, and
					// without quoting the statement
					throw new BbsDbError("Wrong number of parameters: statement takes " .
						$stmt->param_count . ", got " . count($params));
				}

				if (count($params) > 0)
				{
					$types = "";
					foreach ($params as $param)
					{
						if (is_int($param))
						{
							$types .= "i";
						}
						else if (is_float($param))
						{
							$types .= "d";
						}
						else if (is_string($param) || is_bool($param) || $param === null)
						{
							$types .= "s";
						}
						else
						{
							// bind_param() renders an array or an object as "Array", so
							// the statement would quietly match nothing instead of
							// reporting the mistake
							throw new BbsDbError("Unsupported parameter type: " . gettype($param));
						}
					}

					if ($stmt->bind_param($types, ...$params) === false)
					{
						throw new BbsDbError($stmt->error);
					}
				}

				if ($stmt->execute() === false)
				{
					throw new BbsDbError($stmt->error);
				}
			}
			catch (BbsDbError $e)
			{
				$stmt->close();
				$e->sql = $sql;
				throw $e;
			}

			return $stmt;
		}

		// Rows as associative arrays, in query order
		function bbs_q(mysqli $db_conn, string $sql, array $params = array()) : array
		{
			$stmt = bbs_stmt($db_conn, $sql, $params);
			$rs = $stmt->get_result();
			$rows = ($rs === false ? array() : $rs->fetch_all(MYSQLI_ASSOC));
			$stmt->close();

			// get_result() yields native PHP types, so an INT column comes back as int,
			// while the text protocol these statements replace always yielded strings.
			// Keep the old shape: the values reach json_encode and string comparisons,
			// where the difference is visible to the client.
			foreach ($rows as $index => $row)
			{
				foreach ($row as $key => $value)
				{
					if (is_int($value) || is_float($value))
					{
						$rows[$index][$key] = (string) $value;
					}
				}
			}

			return $rows;
		}

		function bbs_q_one(mysqli $db_conn, string $sql, array $params = array()) : array | null
		{
			$rows = bbs_q($db_conn, $sql, $params);
			return (count($rows) > 0 ? $rows[0] : null);
		}

		// First column of the first row, e.g. COUNT(*) or a single id
		function bbs_q_value(mysqli $db_conn, string $sql, array $params = array()) : mixed
		{
			$rows = bbs_q($db_conn, $sql, $params);
			if (count($rows) == 0)
			{
				return null;
			}

			$values = array_values($rows[0]);
			return $values[0];
		}

		// Affected row count for INSERT/UPDATE/DELETE
		function bbs_q_exec(mysqli $db_conn, string $sql, array $params = array()) : int
		{
			$stmt = bbs_stmt($db_conn, $sql, $params);
			$affected = $stmt->affected_rows;
			$stmt->close();

			return ($affected < 0 ? 0 : $affected);
		}

		function bbs_insert_id(mysqli $db_conn) : int
		{
			return (int) $db_conn->insert_id;
		}
	}
