# LeafOK BBS — Plugin and Theme Developer Guide

Chinese version: [DEVELOP.zh_CN.md](DEVELOP.zh_CN.md)

## Table of Contents
- [Who This Guide Is For](#who-this-guide-is-for)
- [How a Request Is Put Together](#how-a-request-is-put-together)
- [Themes: the Main Extension Point](#themes-the-main-extension-point)
- [Data Access](#data-access)
- [Markup, Text and Escaping](#markup-text-and-escaping)
- [Caching](#caching)
- [Configuration](#configuration)
- [Security Rules an Extension Must Keep](#security-rules-an-extension-must-keep)
- [Background and Command Line Jobs](#background-and-command-line-jobs)
- [Tests](#tests)
- [Documentation and Release Notes](#documentation-and-release-notes)
- [Worked Example: a New Theme Called abc](#worked-example-a-new-theme-called-abc)
- [Pitfalls Already Paid For](#pitfalls-already-paid-for)
- [Where to Look First](#where-to-look-first)

## Who This Guide Is For

There is no plugin runtime in this project: nothing scans a directory for code to load, and
there is no hook registry. Everything below is a real extension point — a place where the
shipped code is written so that a new file, a new registry key or a new configuration value
changes behaviour without editing unrelated pages.

In rough order of how much they let you change:

- **Themes** — a whole layout: views, stylesheet, footer. No core file changes beyond one
  registry entry.
- **Configuration values** — the `$BBS_*` knobs in `conf/site.conf.php` and `lib/common.inc.php`.
- **Service endpoints and pages** — new files under `bbs/` or `manage/` that follow the
  conventions below.
- **Background jobs** — scripts under `manage/` run from cron.
- **LML markup** — new inline markup handled by the renderer in `lib/lml.inc.php`.

If you need something none of these reach, the honest answer is to change core code and keep
the change small, tested and documented the same way the surrounding code is.

## How a Request Is Put Together

```
bbs/<page>.php
  ├─ require lib/db_query.inc.php, lib/db_open.inc.php, lib/common.inc.php
  ├─ require bbs/session_init.inc.php      session, privileges, theme choice
  ├─ read $_GET, check privileges, build $result_set
  ├─ bbs_render("view/<name>", $result_set)  or  get_theme_file("view/<name>", $theme)
  └─ include <the view file it returns>
```

Three things about that shape matter to an extension:

1. **The view is included, not called.** It runs in the entry script's scope, so every global
   (`$db_conn`, `$_SESSION`, `$BBS_name`, `$result_set`) is available and the view must not
   assume it was reached through any particular page. Every view therefore opens with:

   ```php
   if (!isset($result_set))
   {
       exit();
   }
   ```

   That guard is also what keeps a view from being fetched directly over HTTP; the test suite
   checks it for every `*.view.php`.

2. **Pages answer JSON as well as HTML.** `bbs_render()` returns a view file, and when no theme
   provides one it answers the result set as JSON and closes the connection
   (`bbs_json()`, `bbs_fail()`, `bbs_fail_field()`, `bbs_fail_db()` in `bbs/bootstrap.inc.php`).
   The envelope is always:

   ```json
   {"return": {"code": 0, "message": "", "errorFields": []}, "data": { … }}
   ```

   `code` 0 is success; a negative `code` with a `message` is a failure, and `errorFields`
   carries per-input errors. A new page should build `$result_set` with `bbs_result_set()` and
   end with either a view include or one of the fail helpers — never a hand-rolled error page.

3. **The transaction is closed before output.** `bbs_render()` rolls back the read transaction
   and closes the connection before returning the file name, so a view must never run a query.
   Anything a view needs has to be in `$result_set["data"]`. This is enforced, not just
   documented: resolving a `view/...` key tells the query layer a view follows, and `bbs_stmt()`
   then throws a `LogicException` naming the rule rather than failing later as "server has gone
   away". A `tests/cases/view_db_guard_test.php` scan also reads every shipped view and footer
   for a query call, so a new view fails the suite without anyone having to reach it over HTTP.

## Themes: the Main Extension Point

A theme is a name in `$BBS_theme_set` at the top of `bbs/theme.inc.php`, plus a directory
`bbs/themes/<name>/`. The registry maps **keys** to file names inside that directory:

| Key prefix | Example | What `get_theme_file()` returns |
| --- | --- | --- |
| `view/` | `view/list` | an absolute path, for `include` — never stamped |
| `css/` | `css/default` | a URL with `?v=<file mtime>` appended |
| `js/` | `js/lml_assistant` | a stamped URL |
| `images/` | `images/dl` | a stamped URL |
| `xsl/` | `xsl/1` | a stamped URL |

The rules that make a theme cheap to write:

- **A key the theme does not carry is borrowed from `default`, and the theme is kept.**
  `xml`, `gen_ex`, `portal` and `export_xml` each register one or two keys and still get their
  own stylesheet. This is the single most important property of the layer: you can register
  one view and nothing else.
- **A name that is not in the registry is not a theme.** `get_theme_file()` falls back to
  `default`, and `theme_select()` returns an empty string so the session is left alone. That is
  why `?theme=bogus` cannot strand a visitor on a theme with no views.
- **Assets are stamped, views are not.** The browser keys its cache on the URL, so a changed
  stylesheet arrives under a URL it has never cached, and an unchanged one still hits the copy
  it holds. Do not add your own version query to a stamped URL, and do not pass a stamped URL
  to `include`.
- **The footer can be per-theme.** Pages include `bbs/foot.inc.php`, which first looks for
  `bbs/themes/<current theme>/foot.inc.php` and hands over to it when it exists. The theme name
  is checked against the registry before it is used as a directory, so it is never a path taken
  from a request.
- **The page fixes are added on the way out, not in the view.** `theme_page_filter()` is
  installed as an output buffer when the theme layer loads; it prepends a doctype and inserts a
  viewport, but only for output that starts as a document (`<html` or a `<!doctype` the view
  chose itself). A feed, a JSON envelope, a redirect or a cached fragment is left untouched.
  A view that captures its own output must keep the theme layer installed **before** it starts
  buffering, and must not close the filter's buffer with `ob_get_clean()`.

### How a request gets its theme

`theme_select($wanted, $saved, $user_agent)` in `bbs/theme.inc.php`, called from
`bbs/session_init.inc.php` right after `session_start()`:

1. `?theme=<name>` wins, if the name is registered, and is stored;
2. otherwise the choice already stored in `$_SESSION["BBS_theme_name"]` wins;
3. otherwise the user-agent guess applies — and only when nothing has been chosen yet
   (an empty session value means "not chosen"; storing `default` there would outvote the
   guess on a visitor's first request);
4. the resolved choice is mirrored into a `BBS_theme` cookie so it outlives a logout, which
   destroys the session.

`?tn=<name>` is a different, older mechanism: it is read only by `bbs/view_article.php`, it
overrides the session theme **for that one page** (and changes how many replies are fetched),
and it is never stored. On that page `tn=` wins over `theme=`.

The links a reader uses to switch layouts come from `theme_switch_links()`, whose label table
is a literal in `bbs/theme.inc.php` — a new theme appears in the switch UI only when that map
is extended. `theme_switch_href()` rebuilds the current URL with the theme parameter replaced
rather than appended, keeps every other parameter and the fragment, and refuses anything that
is not a path on this host.

## Data Access

All queries go through `lib/db_query.inc.php`:

```php
$rows       = bbs_q($db_conn, "SELECT … WHERE SID = ?", array($sid));
$row        = bbs_q_one($db_conn, $sql, $params);          // first row or null
$one_value  = bbs_q_value($db_conn, $sql, $params);        // one column
$affected   = bbs_q_exec($db_conn, $sql, $params);
```

- Values are **always bound**. Building a statement out of request data is not the house style
  and is not needed; the layer takes the parameters as an array.
- Every failure becomes a `BbsDbError`, which carries the statement text in `$sql`, and
  `bbs_db_error_logged()` writes it to the log once and returns a message for the JSON
  envelope. `mysqli_report(MYSQLI_REPORT_OFF)` is set by `lib/db_open.inc.php` so a failed
  statement is an exception rather than a warning printed into a page.
- A page that catches `BbsDbError` ends with `bbs_fail_db($result_set, $prefix, $e)`; the
  prefix strings ("Query data error: ", "Query article list error: ") are part of the log
  format and are worth keeping stable.
- Where an index hint is used, the file says why, with the measured numbers. If you add or
  remove one, keep that comment honest or the next reader will trust a stale one.

Privileges come from the session object: `$_SESSION["BBS_priv"]->checkpriv($sid, S_LIST)`,
`checkpriv($sid, S_POST)`, `checkpriv($sid, S_MAN_S)`, `checklevel(P_ADMIN_M | P_ADMIN_S)`,
`levelname()`. Section and level constants live with the privilege class, not in the pages.

## Markup, Text and Escaping

- **Article bodies** are rendered by `LML($text, $width, …)` from `lib/lml.inc.php`. It returns
  HTML and keeps the author's line breaks in the string, which is why the shipped views print
  it inside a `<pre>`; a plain `<div>` collapses every paragraph into one run.
- **Titles and one-line text** go through `htmlspecialchars($text, ENT_HTML401, 'UTF-8')` and,
  when they must be limited, `split_line($text, "", $chars, $lines, "<br />")` from
  `lib/str_process.inc.php`.
- **Attribute values** need `ENT_QUOTES`: anything that can end up inside `title="…"` or an
  `href="…"` is escaped with `ENT_QUOTES | ENT_HTML401`.
- **URLs** built for a form or a link go through `http_build_query()` / `rawurlencode()`, never
  string interpolation of free text.
- **In a heredoc**, `{$a ? "x" : "y"}` is a parse error — compute the value first. A `?>`
  sequence inside a double-quoted string or even a `//` comment closes PHP mode.

## Caching

`lib/cache_ver.inc.php` provides the whole cache API: `bbs_cache_path($prefix, $uid)`,
`bbs_cache_load($path, $max_age, $not_before)`, `bbs_cache_store($path, $body)`,
`bbs_cache_bump()` and `bbs_cache_version()`. Two patterns are worth copying exactly:

- **Generated HTML that ages out** — statistics page, static excerpt pages: load with a
  `$max_age` from configuration, rebuild when it is older, and store what was served, not what
  was about to be filtered.
- **Generated markup that is per-account** — the section menu and the section option list are
  rebuilt when the cache predates the current login, because what they list depends on the
  privileges the session happened to have. Pass `$_SESSION["BBS_login_tm"]` as `$not_before`.

A cache file is a build product: if you change what a generator emits, either bump its version
or delete the stale file, and say in the change note which one you did.

## Configuration

Site configuration is `conf/site.conf.php`, database and SMTP credentials are
`conf/db_conn.conf.php` and `conf/smtp.conf.php`, and the defaults a value may be missing from
are in `lib/common.inc.php`. Roughly 35 `$BBS_*` values control behaviour — page sizes
(`$BBS_list_rpp_options`, `$BBS_view_rpp_options`), retention
(`$BBS_article_purge_duration`, `$BBS_normal_log_retention`, `$BBS_critical_log_retention`),
session lifetime, timezone (`$BBS_timezone`, `$BBS_runtime_tz`), upload limits, digest
sections, and the notice section id.

Rules for a new knob:

- define the default in `lib/common.inc.php` so a site that has not updated its conf file still
  runs, and read it in one place;
- name it after what it controls, in the existing `$BBS_*` style;
- never log or echo a value from a credentials file, and never commit one;
- if it changes what a cached page contains, it has to take part in the cache key or version.

## Security Rules an Extension Must Keep

- **Every write path starts with a privilege check and the origin guard.** Pages that change
  state call `bbs_guard_write()` / `bbs_guard_write_origin()` from `lib/origin.inc.php` before
  they touch the database; about thirty files already do. A new endpoint that does not is a
  hole, not a shortcut.
- **Session cookie** is `BBS`, `HttpOnly`, `SameSite=Lax`, path `/`, and `secure` set from
  whether the request itself came in over HTTPS (`session_init.inc.php`, the
  `$BBS_session_cookie_params` array). Anything new you set as a cookie should keep the same
  flags unless there is a reason written down.
- **A name taken from a request is never a path.** The theme layer is the model: it checks
  `isset($BBS_theme_set[$name])` before building `themes/<name>/…`.
- **Escaping is per-context** (see the markup section): HTML text, attribute values and URLs
  each need their own.
- **IP addresses are masked by level** (`ip_mask($ip, $level)`, where the level comes from the
  reader's privileges) — do not print a raw address into a page.
- **Fail closed.** An unknown theme, an unreadable cache, a missing section: the shipped code
  falls back to something safe and logs what happened. It does not guess.

## Background and Command Line Jobs

`manage/` holds the batch scripts (cron): `db_cleanup.php` (retention and the dead-account
purge), `gen_ex_list.php`, `gen_ex_section.php`, `gen_ex_section_index.php` (the static digest
tree), `upload_process.php` (attachment review) and so on. Conventions:

- they print a usage line and exit cleanly on a wrong argument count;
- they report per-step results and log failures rather than stopping silently;
- `db_cleanup.php` keeps a map of which tables an account's departure cleans. Adding a table
  there is a data-loss decision: it must be reviewed, and the reason recorded in the comment
  next to the entry (the mail table is deliberately **not** in the map, because a letter
  outlives whichever account goes);
- `bbs/view_article.php` accepts CLI arguments (`gen_ex`, `export_xml`) to render a topic for a
  specific theme — that is how the static tree is generated, and it is the model for a
  page-driven batch job.

Never run a batch job as a way to test something: reproduce its statements against the test
schema instead (see below).

## Tests

`php tests/run_tests.php [name-filter]` runs every file in `tests/cases/` and `tests/themes/`
whose name contains the filter. A theme's own cases go in `tests/themes/`, so adding, changing or
dropping a skin never touches the shared suite - and never inside the theme directory, which is
under the document root. A case file returns an array of `description => closure`:

```php
	return array(
		"the picker offers only sections" => function () {
			$res = bbs_get("list.php?sid=" . $sid);
			assert_contains('<form action="list.php"', $res["body"], "…");
		},
	);
```

Available helpers: `bbs_get($path, $headers)`, `bbs_http($url, $timeout, $headers)`,
`bbs_http_post(...)`, `assert_true`, `assert_same`, `assert_contains`,
`assert_not_contains`, `skip_test`.

The rules this suite runs by — each of them was earned by a test that passed while the code
was wrong:

- **Discover targets from the deployment.** Never hard-code an article id, a section id or a
  user name into a case: read what `main.php` lists, or pick the candidate by property. A
  missing article answers `200` with a JSON envelope, so a status check alone will not notice.
- **A skip is only for a missing environment, never for a missing result.** Assert that the
  page you expected actually answered (the current view, the current theme, the current
  record) *before* any "nothing to check here" skip. An assertion that accepts both of two
  opposite shapes cannot notice a swap.
- **Nothing is written outside the `lbbs` test schema**, and only inside one transaction that
  is rolled back, with a savepoint per case. The board database is opened to read its schema
  and its data, never to change either.
- **A new assertion must be able to fail.** Prove it by mutating the code it guards: the run
  has to go red on the intended message, the file has to be restored byte-identically
  (`sha256`), and a mutation whose anchor does not match is reported as not applied rather
  than counted as a pass. When the mutated file is served through php-fpm, wait for opcache to
  notice it, and gate the run on `php -l` — a broken build serves the old file and looks green.
- **Read the shipped source rather than restating it** when a case is about a statement, a
  cache path or a table map: parse it out of the file so that changing the code changes the
  test's input instead of narrowing it.

## Documentation and Release Notes

- `CHANGELOG.md` and `CHANGELOG.zh_CN.md` record **user-visible** changes only, in the same
  order in both files.
- Every top-level document is a bilingual pair (`README.md` / `README.zh_CN.md`), each linking
  the other at the top and keeping its table of contents and headings in sync. Check the
  heading list, not a grep for digits, when you update a pair.
- A code comment explains why, with the measurement that made it true, when it is about a
  choice someone could otherwise undo ("the planner walks away from that index once the offset
  grows — 7.3 ms against 1.9 ms").

## Worked Example: a New Theme Called abc

1. Create `bbs/themes/abc/` and put a stylesheet at `bbs/themes/abc/css/default.css`.
2. Register the theme in `$BBS_theme_set` in `bbs/theme.inc.php` with only what it owns:

   ```php
   		"abc" => array(
   			"css/default" => "css/default.css",
   			"view/list" => "list.view.php",
   		),
   ```

   Everything else is borrowed from `default` while the theme stays `abc`.
3. Write `bbs/themes/abc/list.view.php` if the grid shape does not fit a phone. Copy the
   contract from the shipped view: the `$result_set` guard, `get_theme_file('css/default')` for
   the stylesheet, `include __DIR__ . "/../../foot.inc.php"` (or your own
   `themes/abc/foot.inc.php`, which the shared footer hands over to automatically), the same
   form field names `bbs/list.php` reads, and `section_list_choices()` for the section picker.
4. Reach it: `?theme=abc` for development; add it to the user-agent decision in
   `theme_select()` when it is meant to be automatic; add it to the label table in
   `theme_switch_links()` when a reader should be able to switch to it.
5. Test it, in `tests/themes/<name>_test.php`: the key list and the selection truth table, a served
   case that asserts your view answered before anything may skip, and a check that the theme ships
   no file declaring a global helper and no second copy of the registry - a helper one skin defines
   is silently reused by the next skin whose file loads second.
6. Note it in `CHANGELOG` (both languages) if a visitor can see the difference.

## Pitfalls Already Paid For

- A theme that borrows a key must not abandon the theme — that bug silently broke every sparse
  theme.
- `ob_get_clean()` discards the buffer **and its callback**; capturing a page inside the theme
  filter's buffer threw away the doctype and viewport.
- A `<select>` whose first option is `disabled` advances to the first *enabled* one, so
  "make the placeholder unchoosable" and "make every choice a change" need
  `<option value="" disabled selected>`.
- An `INNER JOIN` on the author of a record hides the record when the author is gone. The
  attachment review queue was once empty for exactly that reason.
- `DISTINCT` with an `ORDER BY` column outside the select list is rejected; a `mediumint`
  column rejects an id you invented by adding a large number.
- A page that answers `200` with a JSON envelope is indistinguishable from a working page by
  status code alone.
- Chrome 158 no longer applies XSLT, so a `<?xml-stylesheet?>` feed is raw tags there; the xml
  theme is transformed server side instead.

## Where to Look First

| To change | Start in |
| --- | --- |
| a layout | `bbs/theme.inc.php`, then `bbs/themes/<name>/` |
| what a page sends | `bbs/<page>.php` and its `themes/default/<page>.view.php` |
| the theme a request gets | `theme_select()` in `bbs/theme.inc.php`, called from `bbs/session_init.inc.php` |
| a query | `lib/db_query.inc.php` for the API, the page for the statement |
| article markup | `lib/lml.inc.php` |
| a cached page | `lib/cache_ver.inc.php` and the generator that writes it |
| a limit or a duration | `lib/common.inc.php` (default) and `conf/site.conf.php` (site value) |
| retention and cleanup | `manage/db_cleanup.php` |
| a test | `tests/run_tests.php` for the helpers, `tests/cases/` for shared cases, `tests/themes/` for one theme's own |
