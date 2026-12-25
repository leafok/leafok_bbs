<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Prevent load standalone
	if (!isset($result_set))
	{
		exit();
	}

	require_once __DIR__ . "/../../../lib/lml.inc.php";
	require_once __DIR__ . "/../../../lib/str_process.inc.php";
	require_once __DIR__ . "/../../user_level.inc.php";

	$xsl_file = get_theme_file('xsl/1');

	// A browser is served the transformed page. Chrome 158 stopped applying XSLT in November 2026, so
	// the instruction below now only ever reaches raw tags there; anything that does not name html in
	// its Accept keeps the document itself, which is what a feed reader or a script expects, and a
	// browser can still ask for it with raw=1.
	function xml_theme_wants_html() : bool
	{
		if (isset($_GET["raw"]) && $_GET["raw"] == "1")
		{
			return false;
		}

		$accept = (string) ($_SERVER["HTTP_ACCEPT"] ?? "");

		return stripos($accept, "text/html") !== false || stripos($accept, "application/xhtml+xml") !== false;
	}

	// The stylesheet is read from disk rather than through the stamped url: that url is what a client
	// doing the transform itself needs, and this one is a file on this server. Every way this can fail
	// answers with the document unstyled and says so in the log - the data is correct either way, and
	// silence would make the fallback look like the feature.
	function xml_theme_transform(string $xml) : string | null
	{
		if (!class_exists("XSLTProcessor"))
		{
			error_log("xml theme: the xsl extension is not loaded, serving the document unstyled");
			return null;
		}

		$sheet_path = __DIR__ . "/xsl/1.xsl";

		if (!is_file($sheet_path))
		{
			error_log("xml theme: no stylesheet at " . $sheet_path);
			return null;
		}

		$document = new DOMDocument();

		if (!@$document->loadXML($xml))
		{
			error_log("xml theme: the generated document did not parse");
			return null;
		}

		$sheet = new DOMDocument();

		if (!@$sheet->load($sheet_path))
		{
			error_log("xml theme: the stylesheet did not parse: " . $sheet_path);
			return null;
		}

		$proc = new XSLTProcessor();
		$proc->importStylesheet($sheet);
		$html = $proc->transformToXML($document);

		if ($html === false)
		{
			error_log("xml theme: the transform failed for " . $sheet_path);
			return null;
		}

		return $html;
	}

	$title = htmlspecialchars($result_set["data"]["title"], ENT_HTML401, 'UTF-8');
	$section_title = htmlspecialchars((string) $result_set["data"]["section_title"], ENT_HTML401, 'UTF-8');

	// built as a string because the answer depends on who asked, and that is only known once the
	// document exists. This buffer is the theme filter's child, so closing it leaves the filter in
	// place under it - the page fixes still run over whichever of the two is echoed.
	ob_start();

	echo <<<HTML
	<?xml version="1.0" encoding="UTF-8" ?>
	<?xml-stylesheet type="text/xsl" href="{$xsl_file}"?>
	<Topic>
		<Subject>
			<SectionId>{$result_set["data"]["sid"]}</SectionId>
			<SectionTitle>{$section_title}</SectionTitle>
			<TopicId>{$result_set["data"]["id"]}</TopicId>
			<TopicTitle>{$title}</TopicTitle>
		</Subject>
		<Articles>
	HTML;

	foreach ($result_set["data"]["articles"] as $article)
	{
		$username = htmlspecialchars($article["username"], ENT_HTML401, 'UTF-8');
		$nickname = htmlspecialchars($article["nickname"], ENT_HTML401, 'UTF-8');
		$level = user_level($article["exp"]);
		$title = htmlspecialchars($article["title"], ENT_HTML401, 'UTF-8');
		$content = LML($article["content"], 130);

		$transship_info = "";
		if ($article["transship"])
		{
			$transship_info = <<<HTML
				 [转载]
			HTML;
		}

		echo <<< HTML
			<Article>
				<PostUserId>{$article["uid"]}</PostUserId>
				<PostUserName>{$username}</PostUserName>
				<PostUserNickName>{$nickname}</PostUserNickName>
				<rank>{$level}</rank>
				<credit>{$article["exp"]}</credit>
				<photo>{$article["photo_path"]}</photo>
				<ArticleId>{$article["aid"]}</ArticleId>
				<ArticleTitle>{$title}{$transship_info}</ArticleTitle>
				<ExpressionIcon>{$article["icon"]}</ExpressionIcon>
				<PostDateTime>{$article["sub_dt"]->format("Y-m-d H:i:s (\U\T\C P)")}</PostDateTime>
				<PostIP>{$article["sub_ip"]}</PostIP>
				<Content><![CDATA[{$content}]]></Content>
				<Length>{$article["length"]}</Length>
				<Visible>{$article["visible"]}</Visible>
			</Article>

		HTML;
	}

	echo <<<HTML
		</Articles>
	</Topic>
	HTML;

	$xml = ob_get_clean();

	if (xml_theme_wants_html())
	{
		$html = xml_theme_transform($xml);

		if ($html !== null)
		{
			header('Content-Type: text/html; charset=UTF-8');
			echo $html;

			return;
		}
	}

	header('Content-Type: text/xml; charset=UTF-8');
	echo $xml;
