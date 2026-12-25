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

	$css_file = get_theme_file('css/default');
?>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<title>欢迎光临<?= $BBS_name; ?></title>
<link rel="stylesheet" href="<?= $css_file; ?>" type="text/css">
<style type="text/css">
TD.t1
{
	background-color: #f0f5f5;
	color: green;
	font-size: 14px;
}
</style>
<script src="/node_modules/axios/dist/axios.min.js"></script>
<script type="text/javascript">
function vn_refresh(img)
{
	img.src = "vn_display.php?ts=" + Math.random();
	return false;
}

function refresh_err_msg(errorFieldMap)
{
	document.getElementsByName("err_msg").forEach(element => {
		element.innerHTML = (errorFieldMap.has(element.id) ? errorFieldMap.get(element.id) : "");
	});
}

function check_user(f)
{
	if (f.ch_passwd.value == "0" && f.username.value == "" && f.password.value == "")
	{
		document.location = <?= json_encode($result_set["data"]["redir"]); ?>;
		return false;
	}

	if (f.ch_passwd.value == "1" && f.password_1.value != f.password_2.value)
	{
		document.getElementById("err_msg_password_confirm").innerHTML = "密码重复输入不一致<br />";
		return false;
	}

	instance.post('user_service_login.php', {
        username: f.username.value,
        password: f.password.value,
		ch_passwd: f.ch_passwd.value,
        password_new: f.password_1.value,
		agreement: (f.agreement.checked ? "1" : "0"),
		mfa: f.mfa.value,
		vn_str: f.vn_str.value,
    })
    .then(function (response) {
        var ret = response.data;
		var errorFieldMap = new Map();
        switch (ret.return.code)
        {
			case 0:
				refresh_err_msg(errorFieldMap);
				document.location = <?= json_encode($result_set["data"]["redir"]); ?>;
				break;
			case 1: // Show MFA fields
				f.mfa.value = "1";
				errorFieldMap.set("err_msg_prompt", ret.return.message);
				refresh_err_msg(errorFieldMap);
				document.getElementById("tr_vn_str").style.visibility = "visible";
				break;
			case 2: // Show change password fields
				f.ch_passwd.value = "1";
				errorFieldMap.set("err_msg_prompt", ret.return.message);
				refresh_err_msg(errorFieldMap);
				document.getElementById("tr_ch_passwd").style.visibility = "visible";
				document.getElementById("tr_password_1").style.visibility = "visible";
				document.getElementById("tr_password_2").style.visibility = "visible";
			case 3: // Login forbidden
				errorFieldMap.set("err_msg_prompt", ret.return.message);
				refresh_err_msg(errorFieldMap);
				vn_refresh(document.getElementById("vn_img"));
				break;
			case 4: // Show agreement text
				errorFieldMap.set("err_msg_prompt", "本站《用户许可协议》已更新，需要您的确认");
				refresh_err_msg(errorFieldMap);
				document.getElementById("text_agreement").value = ret.return.message;
				document.getElementById("tr_agreement_text").style.visibility = "visible";
				document.getElementById("tr_agreement_check").style.visibility = "visible";
				break;
			case 5: // Hide change password fields after password changed
				f.ch_passwd.value = "0";
				errorFieldMap.set("err_msg_prompt", ret.return.message);
				refresh_err_msg(errorFieldMap);
				document.getElementById("tr_ch_passwd").style.visibility = "collapse";
				document.getElementById("tr_password_1").style.visibility = "collapse";
				document.getElementById("tr_password_2").style.visibility = "collapse";
			case -1:
				ret.return.errorFields.forEach(field => {
					errorFieldMap.set("err_msg_" + field.id, field.errMsg + "<br />");
				});
				refresh_err_msg(errorFieldMap);
				break;
			case -2:
				console.log(ret.return.message);
				errorFieldMap.set("err_msg_prompt", "内部错误");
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

window.addEventListener("load", () => {
	var f = document.getElementById("login_form");
	f.addEventListener("submit", (e) => {
		e.preventDefault();
		check_user(f);
	});
});

</script>
</head>
<body>
<center>
<table cellSpacing="0" cellPadding="0" width="1050" border="0">
	<tr height=70>
		<td></td>
	</tr>
	<tr height=120>
		<td align=center>
			<a href="/"><img src="/images/logo/fenglinonline_1.gif" border="0"></a>
		</td>
	</tr>
	<tr height=30>
		<td></td>
	</tr>
</table>
<form method="post" id="login_form" name="login_form" action="#">
<input type="hidden" name="mfa" value="<?= $result_set["data"]["mfa"]; ?>">
<input type="hidden" name="ch_passwd" value="<?= $result_set["data"]["ch_passwd"]; ?>">
<table cols="4" cellSpacing="0" cellPadding="10" width="1050" border="0">
	<tr height=20>
		<td></td>
    	<td colspan="2" width="40" class="t1" align="center">
			<span id="err_msg_prompt" name="err_msg" style="color: red"><?= htmlspecialchars($result_set["data"]["msg_text"], ENT_HTML401, 'UTF-8'); ?><br /></span>
		</td>
		<td></td>
	</tr>
	<tr>
		<td width="5%"></td>
    	<td width="40%" class="t1" align="right">
    		用户名：
		</td>
    	<td width="50%" class="t1" align="left">
			<span id="err_msg_username" name="err_msg" style="color: red;"></span><input size="14" id="username" name="username" value="<?= htmlspecialchars($result_set["data"]["username"], ENT_QUOTES | ENT_HTML401, 'UTF-8'); ?>" onfocus="this.select();">
		</td>
		<td width="5%"></td>
	</tr>
	<tr>
		<td></td>
    	<td class="t1" align="right">
			密码：
		</td>
    	<td class="t1" align="left">
			<span id="err_msg_password" name="err_msg" style="color: red;"></span><input type="password" id="password" name="password" size="14" value="" onfocus="this.select();">
		</td>
		<td></td>
	</tr>
	<tr id="tr_ch_passwd" style="visibility: <?= ($result_set["data"]["ch_passwd"] ? "visible" : "collapse"); ?>;">
		<td></td>
    	<td colspan="2" class="t1" align="center">
			<font color=blue>密码为6-12个英文字母和数字的组合，必须同时包含大写、小写字母和数字，不能包含用户名</font>
		</td>
		<td></td>
	</tr>
	<tr id="tr_password_1" style="visibility: <?= ($result_set["data"]["ch_passwd"] ? "visible" : "collapse"); ?>;">
		<td></td>
    	<td class="t1" align="right">
			新密码：
		</td>
    	<td class="t1" align="left">
			<span id="err_msg_password_new" name="err_msg" style="color: red;"></span><input type="password" id="password_1" name="password_1" size="14" value="" onfocus="this.select();">
		</td>
		<td></td>
	</tr>
	<tr id="tr_password_2" style="visibility: <?= ($result_set["data"]["ch_passwd"] ? "visible" : "collapse"); ?>;">
		<td></td>
    	<td class="t1" align="right">
			重复新密码：
		</td>
    	<td class="t1" align="left">
			<span id="err_msg_password_confirm" name="err_msg" style="color: red;"></span><input type="password" id="password_2" name="password_2" size="14" value="" onfocus="this.select();">
		</td>
		<td></td>
	</tr>
	<tr id="tr_agreement_text" style="visibility: collapse;">
		<td></td>
		<td colspan="2" class="t1" align="center">
			<span id="err_msg_agreement" name="err_msg" style="color: red;"></span><textarea id="text_agreement" name="text_agreement" rows="15" cols="80"></textarea>
		</td>
		<td></td>
	</tr>
	<tr id="tr_agreement_check" style="visibility: collapse;">
		<td></td>
		<td colspan="2" class="t1" align="center">
			<input type="checkbox" id="agreement" name="agreement" value="1">
			我已仔细阅读并完全同意以上《用户许可协议》
		</td>
		<td></td>
	</tr>
	<tr id="tr_vn_str" style="visibility: <?= ($result_set["data"]["mfa"] ? "visible" : "collapse"); ?>;">
		<td></td>
    	<td class="t1" align="right">
			验证码：
		</td>
    	<td class="t1" align="left">
			<span id="err_msg_vn_str" name="err_msg" style="color: red;"></span><input id="vn_str" name="vn_str" size=4>
			<img id="vn_img" src="vn_display.php" onclick="return vn_refresh(this);">
			<a class="s2" href="" onclick="return vn_refresh(vn_img);">刷新</a>
		</td>
		<td></td>
	</tr>
	<tr>
		<td></td>
    	<td colspan="2" class="t1" align="center">
   			<input type=image id="submit" name="submit" src="images/login.gif" alt="登录" border="0">
    	</td>
		<td></td>
	</tr>
	<tr height=30>
		<td colspan="4"></td>
	</tr>
</table>
</form>
</center>
<?php
	include __DIR__ . "/../../foot.inc.php";
?>
</body>
</html>
