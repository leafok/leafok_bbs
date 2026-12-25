<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!defined("_BBS_CACHE_VER_"))
	{
		define("_BBS_CACHE_VER_", 1);

		// Rendered pages are cached per user, so an edit has to expire exactly the
		// readers it affects. The old code unlinked the few file names a given
		// script knew about, which cannot reach a cache written elsewhere or under
		// another name. Instead every cached file carries two epochs in its name:
		// one shared by all users and one per user, kept in small counter files.
		// Bumping an epoch makes the readers rebuild themselves on their own next
		// request, and the previous version is dropped when the new one is stored.

		// Paths are built from this file's own location so the cache stays the same
		// directory no matter which script serves the request
		function bbs_cache_dir(string $dir = "") : string
		{
			return ($dir == "" ? __DIR__ . "/../bbs/cache" : $dir);
		}

		function bbs_cache_key(string $prefix, int $uid = 0, string $dir = "") : string
		{
			return bbs_cache_dir($dir) . "/" . $prefix . "_" . $uid;
		}

		// The counter body, not the modification time, because two bumps can happen
		// in the same second
		function bbs_cache_epoch(string $path) : int
		{
			$body = @file_get_contents($path);

			return ($body === false ? 0 : (int) $body);
		}

		// False when the counter could not be written, which means the cached pages
		// this bump was meant to expire stay stale
		function bbs_cache_bump_file(string $path) : bool
		{
			$dir = dirname($path);
			if (!is_dir($dir))
			{
				@mkdir($dir, 0755, true);
			}

			$handle = @fopen($path, "c+");
			if ($handle === false)
			{
				return false;
			}

			$ok = false;
			if (flock($handle, LOCK_EX))
			{
				$epoch = (int) stream_get_contents($handle);

				ftruncate($handle, 0);
				rewind($handle);
				$ok = fwrite($handle, (string) ($epoch + 1)) !== false;
				fflush($handle);
				flock($handle, LOCK_UN);
			}

			fclose($handle);

			return $ok;
		}

		// $uid 0 expires what every visitor shares, a positive $uid only that user
		function bbs_cache_bump(int $uid = 0, string $dir = "") : bool
		{
			$dir = bbs_cache_dir($dir);

			return bbs_cache_bump_file($dir . ($uid > 0 ? "/epoch_user_" . $uid : "/epoch_all"));
		}

		function bbs_cache_version(int $uid = 0, string $dir = "") : string
		{
			$dir = bbs_cache_dir($dir);

			$version = (string) bbs_cache_epoch($dir . "/epoch_all");
			if ($uid > 0)
			{
				$version .= "_" . bbs_cache_epoch($dir . "/epoch_user_" . $uid);
			}

			return $version;
		}

		function bbs_cache_path(string $prefix, int $uid = 0, string $dir = "") : string
		{
			return bbs_cache_key($prefix, $uid, $dir) . ".v" . bbs_cache_version($uid, $dir);
		}

		// $max_age limits how stale a body may be, $not_before rejects one written
		// before the given time - the login moment for caches that hold data only
		// some privileges may see
		function bbs_cache_load(string $path, int $max_age = 0, int $not_before = 0) : ?string
		{
			$mtime = @filemtime($path);
			if ($mtime === false)
			{
				return null;
			}

			if ($max_age > 0 && time() - $mtime > $max_age)
			{
				return null;
			}

			if ($not_before > 0 && $mtime < $not_before)
			{
				return null;
			}

			$body = @file_get_contents($path);

			return ($body === false ? null : $body);
		}

		function bbs_cache_store(string $path, string $body) : bool
		{
			$dir = dirname($path);
			if (!is_dir($dir))
			{
				@mkdir($dir, 0755, true);
			}

			if (@file_put_contents($path, $body, LOCK_EX) === false)
			{
				return false;
			}

			// Drop the versions this key had before the last epoch bump
			$cut = strrpos($path, ".v");
			$old_list = ($cut === false ? false : glob(substr($path, 0, $cut) . ".v*"));
			if ($old_list !== false)
			{
				foreach ($old_list as $old_path)
				{
					if ($old_path !== $path)
					{
						@unlink($old_path);
					}
				}
			}

			return true;
		}
	}
