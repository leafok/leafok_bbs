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

	$first = $result_set["data"]["first"];
	$pagen = $result_set["data"]["pagen"];
	$total_face = $result_set["data"]["total_face"];

	$css_file = get_theme_file('css/default');
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>头像代号列表</title>
<link rel="stylesheet" href="<?= $css_file; ?>" type="text/css">
<script>
function setTextOfTextfield(objName, newText)
{
	opener.document.getElementById(objName).value=newText;
	return false;
}
</script>
</head>
<body>
<center>
<table>
	<tr><td colspan="4" align="center"><font color=red>单击头像选择</font></td></tr>
	<tr><td colspan="4"><hr size="1"></td></tr>
	<tr>
		<td colspan="4" align="center">
<?php
if ($first > $pagen)
{
?>
			<a class="s7" href="facelist.php?first=1">&lt;&lt;首页</a>&nbsp;
			<a class="s7" href="facelist.php?first=<?= ($first - $pagen); ?>">上一页</a>&nbsp;
<?php
}
else
{
?>
			<font color="999999">&lt;&lt;首页&nbsp;上一页&nbsp;</font>
<?php
}

if ($first + $pagen < $total_face)
{
?>
			<a class="s7" href="facelist.php?first=<?= ($first + $pagen); ?>">下一页</a>&nbsp;
			<a class="s7" href="facelist.php?first=<?= ($total_face - $pagen + 1); ?>">尾页&gt;&gt;</a>&nbsp;
<?php
}
else
{
?>
			<font color="999999">下一页&nbsp;尾页&gt;&gt;</font>
<?php
}
?>
		</td>
	</tr>
	<tr>
		<td width="25%" align="center">代号</td>
		<td width="25%" align="center">图片</td>
		<td width="25%" align="center">代号</td>
		<td width="25%" align="center">图片</td>
	</tr>
<?php
for ($n = $first; $n < $first + $pagen && $n <= $total_face; )
{
?>
	<tr align="center">
<?php
	for ($i = 0; $i < 2 && $n <= $total_face; $i++)
	{
		$face_id = str_pad((string) $n, 3, "0", STR_PAD_LEFT);
?>
		<td><?= $face_id; ?></td><td><a class="s7" href="#" onclick="return setTextOfTextfield('photo', '<?= $face_id; ?>');"><img src="images/face/<?= $face_id; ?>.gif" border="0"></td>
<?php
		$n++;
	}
?>
	</tr>
<?php
}
?>
	<tr>
		<td colspan="4" align="center">
			<hr size="1">
		</td>
	</tr>
	<tr>
		<td colspan="4" align="center">
			<a class="s7" href="javascript:window.close();">关闭</a>
		</td>
	</tr>
</table>
</center>
</body>
</html>
