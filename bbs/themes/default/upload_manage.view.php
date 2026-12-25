<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (!isset($result_set))
	{
		exit();
	}

	$css_file = get_theme_file('css/default');
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>上传管理</title>
<link rel="stylesheet" href="<?= $css_file; ?>" type="text/css">
<script src="/node_modules/axios/dist/axios.min.js"></script>
<script type="text/javascript">
function refresh_err_msg(errorFieldMap)
{
	document.getElementsByName("err_msg").forEach(element => {
		element.innerHTML = (errorFieldMap.has(element.id) ? errorFieldMap.get(element.id) : "");
	});
}

function upload_del(id)
{
	if (window.confirm('真的要删除吗？') == false)
	{
		return false;
	}

	instance.post('upload_service_del.php', {
        aid: id
    })
    .then(function (response) {
        var ret = response.data;
		var errorFieldMap = new Map();
        switch (ret.return.code)
        {
			case 0: // OK
			case 1: // Already deleted
				document.getElementById("attachment_" + id).style.display = "none";
				refresh_err_msg(errorFieldMap);
				break;
			case -1: // Input validation failed
				errorFieldMap.set("err_msg_attachment_" + id, ret.return.message);
				refresh_err_msg(errorFieldMap);
				break;
			case -2: // Internal error
				console.log(ret.return.message);
				errorFieldMap.set("err_msg_attachment_" + id, "内部错误");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
        }
    })
    .catch(function (error) {
        console.log(error);
    });

	return false;
}

function upload_limit_add()
{
	if (window.confirm('真的要付费扩容吗？') == false)
	{
		return false;
	}

	instance.post('upload_service_inc_cap.php', {
	})
	.then(function (response) {
		var ret = response.data;
		var errorFieldMap = new Map();
		switch (ret.return.code)
		{
			case 0: // OK
				refresh_err_msg(errorFieldMap);
				document.location = "upload_manage.php?ts=" + Date.now();
				break;
			case -1: // Input validation failed
				ret.return.errorFields.forEach(field => {
					errorFieldMap.set("err_msg_" + field.id, field.errMsg);
				});
				refresh_err_msg(errorFieldMap);
				break;
			case -2: // Internal error
				console.log(ret.return.message);
				errorFieldMap.set("err_msg_limit", "内部错误");
				refresh_err_msg(errorFieldMap);
				break;
			default:
				console.log(ret.return.code);
				break;
		}
	})
	.catch(function (error) {
		console.log(error);
	});

	return false;
}

const instance = axios.create({
    withCredentials: true,
    timeout: 3000,
    baseURL: document.location.protocol + '//' + document.location.hostname + (document.location.port=='' ? '' : (':' + document.location.port)) + '/bbs/',
});

</script>
</head>
<body>
	<center>
		<table border="0" cellpadding="1" cellspacing="0" width="1050">
			<tr bgcolor="#d0d3F0" height="25">
				<td width="40%" align="center" class="title">
					附件
				</td>
				<td width="20%" align="middle" class="title">
					状态
				</td>
				<td width="30%" align="center" class="title">
					处理
				</td>
			</tr>
<?php
	foreach ($result_set["data"]["files"] as $file)
	{
?>
			<tr bgcolor="#f0F3Fa" height="30" id="attachment_<?= $file["aid"]; ?>">
				<td align="middle">
					<a class="s2" href="dl_file.php?aid=<?= $file["aid"]; ?>"><?= htmlspecialchars($file["filename"], ENT_HTML401, 'UTF-8'); ?></a> (<?= $file["size"]; ?>字节)
				</td>
				<td align="middle">
					<?= ($file["checked"]?($file["denied"]?"<font color=red>未通过</font>":"<font color=green>已通过</font>"):"<font color=blue>未审核</font>"); ?>
				</td>
				<td align="middle">
					<a class="s2" href="#" onclick="return upload_del(<?= $file["aid"]; ?>);">删除</a>
					<span id="err_msg_attachment_<?= $file["aid"]; ?>" name="err_msg" style="color: red;"></span>
				</td>
			</tr>
<?php
	}
?>
			<tr bgcolor="#f0F3Fa" height="5">
				<td colspan="3">
				</td>
			</tr>
			<tr height="25">
				<td align="middle">
					<font color=blue>剩余/总空间</font> <?= $result_set["data"]["free_mb"]; ?>MB / <?= $result_set["data"]["total_mb"]; ?>MB
				</td>
				<td align="middle">
					<a class="s2" href="#" onclick="return upload_limit_add();">增加10MB空间</a>
					(每次收取10积分)
				</td>
				<td align="middle">
					<span id="err_msg_limit" name="err_msg" style="color: red;"></span>
				</td>
			</tr>
			<tr bgcolor="#d0d3F0" height="5">
				<td colspan="3" class="title">
				</td>
			</tr>
		</table>
	</center>
<?php
	include __DIR__ . "/../../foot.inc.php";
?>
</body>
</html>
