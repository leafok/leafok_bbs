<?php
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
