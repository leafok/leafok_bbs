// The pages that change something answer a post only, which is what makes the
// source check on them impossible to skip by accident. A form written into a
// listing would end the paragraph it sits in, so the helper assembles the
// request outside the page and the action stays the link it always was.
function bbs_post(page, fields, message)
{
	if (message && !window.confirm(message))
	{
		return false;
	}

	var form = document.createElement("form");

	form.method = "post";
	form.action = page;
	form.style.display = "none";

	for (var name in fields)
	{
		var field = document.createElement("input");

		field.type = "hidden";
		field.name = name;
		field.value = fields[name];
		form.appendChild(field);
	}

	document.body.appendChild(form);
	form.submit();

	return false;
}
