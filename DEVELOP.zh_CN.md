# LeafOK BBS — 插件与主题开发者指南

英文版本: [DEVELOP.md](DEVELOP.md)

## 目录
- [本指南面向谁](#本指南面向谁)
- [一次请求是如何拼起来的](#一次请求是如何拼起来的)
- [主题：主要的扩展点](#主题主要的扩展点)
- [数据访问](#数据访问)
- [标记、文本与转义](#标记文本与转义)
- [缓存](#缓存)
- [配置](#配置)
- [扩展必须遵守的安全规则](#扩展必须遵守的安全规则)
- [后台与命令行作业](#后台与命令行作业)
- [测试](#测试)
- [文档与变更说明](#文档与变更说明)
- [完整示例：新增一个名为 abc 的主题](#完整示例新增一个名为-abc-的主题)
- [已经付过学费的坑](#已经付过学费的坑)
- [该先看哪里](#该先看哪里)

## 本指南面向谁

本项目没有插件运行时：不会扫描目录加载代码，也没有钩子注册表。下面列出的是真正的扩展点——
在这些位置，一个新文件、一个注册表键或一个配置项就能改变行为，而不必修改无关页面。

按可改动范围从大到小：

- **主题** —— 整套版面：视图、样式表、页脚。除一处注册表条目外不需要改动核心代码。
- **配置值** —— `conf/site.conf.php` 与 `lib/common.inc.php` 里的 `$BBS_*` 开关。
- **服务接口与页面** —— 在 `bbs/` 或 `manage/` 下新增遵循下述约定的文件。
- **后台作业** —— `manage/` 下由 cron 运行的脚本。
- **LML 标记** —— 在 `lib/lml.inc.php` 的渲染器里增加行内标记。

如果这些都不够，诚实的答案是改核心代码，并且像周围代码那样把改动做小、做测试、做说明。

## 一次请求是如何拼起来的

```
bbs/<页面>.php
  ├─ require lib/db_query.inc.php、lib/db_open.inc.php、lib/common.inc.php
  ├─ require bbs/session_init.inc.php      会话、权限、主题选择
  ├─ 读 $_GET、校验权限、组装 $result_set
  ├─ bbs_render("view/<名>", $result_set)  或  get_theme_file("view/<名>", $theme)
  └─ include 它返回的视图文件
```

这个结构里有三点与扩展直接相关：

1. **视图是被 include 的，不是被调用的。** 它运行在入口脚本的作用域里，因此所有全局变量
   （`$db_conn`、`$_SESSION`、`$BBS_name`、`$result_set`）都可用；同时视图不能假定自己是
   从某个特定页面进来的。所以每个视图都以下面几行开头：

   ```php
   if (!isset($result_set))
   {
       exit();
   }
   ```

   这个守卫也正是防止视图被 HTTP 直接取到的机制，测试套件会对每个 `*.view.php` 检查这一点。

2. **页面同时输出 HTML 和 JSON。** `bbs_render()` 返回视图文件；当没有任何主题提供该视图时，
   它把结果集以 JSON 输出并关闭连接（`bbs_json()`、`bbs_fail()`、`bbs_fail_field()`、
   `bbs_fail_db()`，都在 `bbs/bootstrap.inc.php`）。信封格式固定为：

   ```json
   {"return": {"code": 0, "message": "", "errorFields": []}, "data": { … }}
   ```

   `code` 为 0 表示成功，负值加 `message` 表示失败，`errorFields` 承载逐字段错误。新页面应当用
   `bbs_result_set()` 组装结果集，并以 include 视图或调用某个 fail 辅助函数结束——不要手写
   错误页。

3. **输出之前事务已经结束。** `bbs_render()` 在返回文件名前回滚只读事务并关闭连接，因此视图
   里绝不能执行查询。视图需要的一切都必须已经在 `$result_set["data"]` 里。这条不只是文档约定，
   而是被强制的：解析 `view/...` 键会告知查询层「接下来是视图」，此后 `bbs_stmt()` 抛出点名该规则
   的 `LogicException`，而不是等到后来以「server has gone away」的形式失败。
   `tests/cases/view_db_guard_test.php` 还会扫描所有已发布视图与页脚里的查询调用，所以新写的视图
   不必被人用 HTTP 访问到，就会在测试里失败。

## 主题：主要的扩展点

主题就是 `bbs/theme.inc.php` 顶部 `$BBS_theme_set` 里的一个名字，加上目录
`bbs/themes/<名字>/`。注册表把**键**映射到该目录下的文件名：

| 键前缀 | 示例 | `get_theme_file()` 返回什么 |
| --- | --- | --- |
| `view/` | `view/list` | 绝对路径，供 `include` 使用——不加时间戳 |
| `css/` | `css/default` | 追加了 `?v=<文件 mtime>` 的 URL |
| `js/` | `js/lml_assistant` | 带时间戳的 URL |
| `images/` | `images/dl` | 带时间戳的 URL |
| `xsl/` | `xsl/1` | 带时间戳的 URL |

让主题写起来很便宜的几条规则：

- **主题没有注册的键会从 `default` 借用，而主题本身不会改变。** `xml`、`gen_ex`、`portal`、
  `export_xml` 都只注册一两个键，却仍然拿到自己的样式表。这是这套机制最重要的一条性质：你
  可以只注册一个视图，其它一概不管。
- **不在注册表里的名字不是主题。** `get_theme_file()` 回退到 `default`，`theme_select()` 返回
  空串从而不写会话。所以 `?theme=bogus` 不会把访客困在一个没有视图的主题上。
- **静态资源加时间戳，视图不加。** 浏览器按 URL 缓存，因此样式表改动后会以一个从未缓存过的
  URL 到达，而未改动的仍能命中本地副本。不要给已带时间戳的 URL 再加自己的版本号，也不要把
  带时间戳的 URL 交给 `include`。
- **页脚可以按主题分开。** 页面 include 的是 `bbs/foot.inc.php`，它会先查找
  `bbs/themes/<当前主题>/foot.inc.php`，存在就交给它。使用主题名拼路径之前会先用注册表校验
  （`isset($BBS_theme_set[$name])`），因此这个名字永远不会被当作来自请求的路径。
- **页面修正是输出时补的，不写在视图里。** 主题层加载时会以输出缓冲区安装
  `theme_page_filter()`：补 doctype、插入 viewport，但只针对以文档开头的输出（`<html` 或视图
  自己声明的 `<!doctype`）。订阅流、JSON 信封、重定向、缓存片段一律不动。视图若自己捕获输出，
  必须在开始捕获**之前**就已加载主题层，并且不能用 `ob_get_clean()` 去关闭过滤器的缓冲区。

### 一次请求是如何拿到主题的

`bbs/theme.inc.php` 里的 `theme_select($wanted, $saved, $user_agent)`，在
`bbs/session_init.inc.php` 中紧接 `session_start()` 调用：

1. `?theme=<名>` 优先，前提是名字已注册，并被记住；
2. 其次是会话里已存的 `$_SESSION["BBS_theme_name"]`；
3. 再次才是按 User-Agent 猜测——且只在「尚未做过选择」时生效（会话值为空表示未选择；若在那里
   存 `default`，就会在访客第一个请求上压过猜测）；
4. 最终选择会同步写入 `BBS_theme` cookie，从而在退出登录（会销毁会话）之后仍然有效。

`?tn=<名>` 是另一套更老的机制：只有 `bbs/view_article.php` 读它，它**仅对该页**覆盖会话主题
（并顺带改变取多少回复），且从不写入会话。在文章页上 `tn=` 优先于 `theme=`。

读者用来切换版面的链接由 `theme_switch_links()` 生成，其标签表是 `bbs/theme.inc.php` 里的字面量
——新主题只有加进这张表才会出现在切换入口里。`theme_switch_href()` 会重建当前 URL，把主题参数
**替换**而非追加，保留其它所有参数和锚点，并拒绝任何不是本站路径的值。

## 数据访问

所有查询都走 `lib/db_query.inc.php`：

```php
$rows       = bbs_q($db_conn, "SELECT … WHERE SID = ?", array($sid));
$row        = bbs_q_one($db_conn, $sql, $params);          // 首行或 null
$one_value  = bbs_q_value($db_conn, $sql, $params);        // 单列
$affected   = bbs_q_exec($db_conn, $sql, $params);
```

- 值**一律绑定**。用请求数据拼语句既不是本仓库风格，也没有必要：查询层接受参数数组。
- 每次失败都会变成 `BbsDbError`，其中 `$sql` 携带语句原文；`bbs_db_error_logged()` 只写一次
  日志并返回给 JSON 信封使用的消息。`lib/db_open.inc.php` 会设置
  `mysqli_report(MYSQLI_REPORT_OFF)`，于是失败语句是异常而不是打进页面里的警告。
- 捕获 `BbsDbError` 的页面以 `bbs_fail_db($result_set, $prefix, $e)` 结束；那些前缀字符串
  （"Query data error: "、"Query article list error: "）是日志格式的一部分，值得保持稳定。
- 用到索引提示的地方，代码里会写明原因和实测数字。你增删提示时要么保持这条注释属实，要么
  别留——否则下一个读者会相信一条过期结论。

权限来自会话对象：`$_SESSION["BBS_priv"]->checkpriv($sid, S_LIST)`、
`checkpriv($sid, S_POST)`、`checkpriv($sid, S_MAN_S)`、`checklevel(P_ADMIN_M | P_ADMIN_S)`、
`levelname()`。版块与等级常量定义在权限类里，不在页面里。

## 标记、文本与转义

- **文章正文**由 `lib/lml.inc.php` 的 `LML($text, $width, …)` 渲染。它返回 HTML 并保留作者的
  换行，因此自带视图把它放在 `<pre>` 里输出；换成普通 `<div>` 会把所有段落挤成一行。
- **标题与单行文本**先过 `htmlspecialchars($text, ENT_HTML401, 'UTF-8')`，需要限长时再过
  `lib/str_process.inc.php` 的 `split_line($text, "", $chars, $lines, "<br />")`。
- **属性值**需要 `ENT_QUOTES`：凡是可能出现在 `title="…"` 或 `href="…"` 里的内容，都用
  `ENT_QUOTES | ENT_HTML401` 转义。
- **URL** 用 `http_build_query()` / `rawurlencode()` 构造，绝不用字符串拼接自由文本。
- **heredoc 里** `{$a ? "x" : "y"}` 是语法错误——先把值算出来。双引号字符串甚至 `//` 注释里
  出现的 `?>` 会退出 PHP 模式。

## 缓存

`lib/cache_ver.inc.php` 提供全部缓存 API：`bbs_cache_path($prefix, $uid)`、
`bbs_cache_load($path, $max_age, $not_before)`、`bbs_cache_store($path, $body)`、
`bbs_cache_bump()`、`bbs_cache_version()`。两种模式值得照抄：

- **会过期的整页 HTML** —— 统计页、精华静态页：按配置里的 `$max_age` 加载，过期就重建，并且
  存的是**实际输出**的内容，而不是尚未被过滤器处理的内容。
- **按账号生成的标记** —— 版块菜单和版块 option 列表会在缓存早于本次登录时间时重建，因为它们
  列出的内容取决于当时会话的权限。把 `$_SESSION["BBS_login_tm"]` 作为 `$not_before` 传入。

缓存文件属于构建产物：改了生成器的输出，要么升版本，要么删旧文件，并在变更说明里写清做了
哪一种。

## 配置

站点配置在 `conf/site.conf.php`，数据库与 SMTP 凭据在 `conf/db_conn.conf.php` 和
`conf/smtp.conf.php`，而某个站点配置里可能缺失的值的默认值在 `lib/common.inc.php`。大约 35 个
`$BBS_*` 值控制行为——分页大小（`$BBS_list_rpp_options`、`$BBS_view_rpp_options`）、保留期
（`$BBS_article_purge_duration`、`$BBS_normal_log_retention`、`$BBS_critical_log_retention`）、
会话时长、时区（`$BBS_timezone`、`$BBS_runtime_tz`）、上传限制、文摘版块、公告版块 id。

新增开关的规则：

- 在 `lib/common.inc.php` 里给出默认值，这样还没更新配置文件的站点照样能跑；并且只在一个地方
  读取它；
- 按它控制的东西命名，沿用现有 `$BBS_*` 风格；
- 绝不把凭据文件里的值写进日志或页面，也绝不提交；
- 如果它会改变被缓存页面的内容，就必须参与缓存键或版本。

## 扩展必须遵守的安全规则

- **每条写入路径都以权限校验和来源守卫开头。** 改变状态的页面在碰数据库之前调用
  `lib/origin.inc.php` 的 `bbs_guard_write()` / `bbs_guard_write_origin()`，已有约三十个文件
  这么做。新接口少了这一层就是漏洞，不是省事。
- **会话 cookie** 名为 `BBS`，`HttpOnly`、`SameSite=Lax`、path `/`，`secure` 取决于本次请求是否
  走 HTTPS（`session_init.inc.php` 里的 `$BBS_session_cookie_params` 数组）。你新加的 cookie
  应当保持同样的标记，除非把理由写下来。
- **来自请求的名字绝不当作路径。** 主题层就是范例：拼 `themes/<name>/…` 之前先
  `isset($BBS_theme_set[$name])`。
- **转义按上下文区分**（见「标记、文本与转义」）：HTML 文本、属性值、URL 各有各的写法。
- **IP 按等级掩码**（`ip_mask($ip, $level)`，level 取决于读者权限）——不要把原始地址打进页面。
- **失败时收紧。** 未知主题、读不了的缓存、不存在的版块：现有代码回退到安全的一侧并记录日志，
  而不是猜。

## 后台与命令行作业

`manage/` 存放批处理脚本（cron）：`db_cleanup.php`（保留期与注销账号清理）、
`gen_ex_list.php`、`gen_ex_section.php`、`gen_ex_section_index.php`（静态精华树）、
`upload_process.php`（附件审核）等。约定：

- 参数个数不对时打印用法并干净退出；
- 逐步报告结果，失败写日志而不是静默中止；
- `db_cleanup.php` 维护一张「账号注销会清理哪些表」的映射。往里加表是**数据删除**决策：必须
  评审，并把理由写在条目旁的注释里（站内信表是**故意不在**映射里的——信件比先离开的账号活得更久）；
- `bbs/view_article.php` 接受命令行参数（`gen_ex`、`export_xml`）以按特定主题渲染主题帖——
  静态树就是这样生成的，这也是「页面驱动的批处理」应有的样子。

不要把批处理脚本当作验证手段：按下一节的做法在测试库里复现它的语句。

## 测试

`php tests/run_tests.php [名称过滤]` 会运行 `tests/cases/` 与 `tests/themes/` 下文件名包含该过滤词
的每个文件。主题自己的用例放在 `tests/themes/`，这样新增、修改或撤掉一个主题都不会碰到共享套件——
也绝不放在主题目录里，因为那在文档根（可被 HTTP 访问）之下。一个用例文件返回 `描述 => 闭包` 的数组：

```php
	return array(
		"the picker offers only sections" => function () {
			$res = bbs_get("list.php?sid=" . $sid);
			assert_contains('<form action="list.php"', $res["body"], "…");
		},
	);
```

可用辅助函数：`bbs_get($path, $headers)`、`bbs_http($url, $timeout, $headers)`、
`bbs_http_post(...)`、`assert_true`、`assert_same`、`assert_contains`、`assert_not_contains`、
`skip_test`。

本套件的规则——每一条都来自一次「测试通过而代码是错的」：

- **目标要从部署里发现。** 不要在用例里硬编码文章 id、版块 id 或用户名：去读 `main.php` 列出
  的内容，或按属性挑选候选。不存在的文章会以 `200` 返回 JSON 信封，因此只看状态码发现不了。
- **skip 只用于环境缺失，绝不用于「没有结果」。** 在任何「这里没东西可查」的 skip 之前，先断言
  你期望的那个页面确实应答了（当前视图、当前主题、当前记录）。一条同时接受两种相反形态的断言，
  无法察觉两者被调换。
- **只在 `lbbs` 测试库里写**，且只在一个最终回滚的事务里，每个用例再有自己的 savepoint。板载
  库只用于读取其表结构与数据，绝不修改。
- **新断言必须能够失败。** 用变异来证明：被守护的代码改坏后，运行必须在预期的那条消息上变红；
  文件必须按 sha256 逐字节还原；锚点匹配不上的变异要如实报告为「未施加」，不能算通过。被改文件
  若经 php-fpm 提供，要等 opcache 生效，并以 `php -l` 作为闸门——构建坏了会继续提供旧文件，看起来
  是绿的。
- **涉及语句、缓存路径、表映射时，读已发布源码而不是在测试里重抄一遍**：从文件里解析出来，这样
  改代码改变的是测试的输入，而不是把测试变窄。

## 文档与变更说明

- `CHANGELOG.md` 与 `CHANGELOG.zh_CN.md` 只记录**用户可见**的变化，两份文件的顺序保持一致。
- 顶层文档都是中英成对（`README.md` / `README.zh_CN.md`），顶部互相链接，目录与标题同步。
  更新成对文档时核对标题列表，而不是用正则去数数字。
- 代码注释解释「为什么」，并在该选择可被他人推翻时附上使其成立的实测数字
  （例如「偏移量变大后优化器会离开这个索引——7.3 ms 对 1.9 ms」）。

## 完整示例：新增一个名为 abc 的主题

1. 建目录 `bbs/themes/abc/`，放入样式表 `bbs/themes/abc/css/default.css`。
2. 在 `bbs/theme.inc.php` 的 `$BBS_theme_set` 里注册，只写自己拥有的键：

   ```php
   		"abc" => array(
   			"css/default" => "css/default.css",
   			"view/list" => "list.view.php",
   		),
   ```

   其它视图自动从 `default` 借用，而主题仍是 `abc`。
3. 若网格形状不适合手机，写 `bbs/themes/abc/list.view.php`。契约照抄自带视图：`$result_set`
   守卫、用 `get_theme_file('css/default')` 取样式表、`include __DIR__ . "/../../foot.inc.php"`
   （或你自己的 `themes/abc/foot.inc.php`，共享页脚会自动交给它）、与 `bbs/list.php` 完全一致的
   表单字段名，以及用 `section_list_choices()` 处理版块选择器。
4. 让它可达：开发期用 `?theme=abc`；需要自动命中时改 `theme_select()` 里的 User-Agent 判定；
   需要读者能切换时把它加进 `theme_switch_links()` 的标签表。
5. 加测试，放在 `tests/themes/<名>_test.php`：键列表与选择真值表；一条服务页用例，在任何允许 skip
   之前先断言你的视图应答了；再检查该主题没有声明任何全局函数、也没有第二份注册表清单——一个主题
   定义的全局 helper 会被后加载的另一个主题静默沿用。
6. 若访问者能看出差别，写进 `CHANGELOG`（中英两份）。

## 已经付过学费的坑

- 借用某个键的主题不应因此丢掉主题本身——这个 bug 曾静默地弄坏所有稀疏主题。
- `ob_get_clean()` 会连同**回调一起**丢弃缓冲区；在主题过滤器的缓冲区里捕获页面，doctype 和
  viewport 就没了。
- `<select>` 的首项若为 `disabled`，浏览器会前进到第一个**可用**项；所以「占位项不可选」和
  「任何版块都算一次变更」需要 `<option value="" disabled selected>`。
- 按记录的作者做 `INNER JOIN`，会在作者不存在时把记录一起藏起来。附件审核队列曾经因此是空的。
- `DISTINCT` 搭配不在选择列表里的 `ORDER BY` 列会被拒绝；给 `mediumint` 列写一个「加上一个大数」
  得到的 id 会超出范围。
- 以 `200` 返回 JSON 信封的页面，光看状态码与正常页面无法区分。
- Chrome 158 起不再执行 XSLT，因此带 `<?xml-stylesheet?>` 的订阅流在那里只是裸标签；xml 主题
  改为在服务端完成转换。

## 该先看哪里

| 要改什么 | 先看哪里 |
| --- | --- |
| 一套版面 | `bbs/theme.inc.php`，然后 `bbs/themes/<名>/` |
| 某个页面送出的内容 | `bbs/<页面>.php` 及其 `themes/default/<页面>.view.php` |
| 一次请求用哪个主题 | `bbs/theme.inc.php` 的 `theme_select()`，由 `bbs/session_init.inc.php` 调用 |
| 一条查询 | API 看 `lib/db_query.inc.php`，语句看具体页面 |
| 文章标记 | `lib/lml.inc.php` |
| 被缓存的页面 | `lib/cache_ver.inc.php` 与生成它的那段代码 |
| 一个限制或时长 | `lib/common.inc.php`（默认值）与 `conf/site.conf.php`（站点值） |
| 保留期与清理 | `manage/db_cleanup.php` |
| 一个测试 | 辅助函数看 `tests/run_tests.php`，共享用例看 `tests/cases/`，某主题自己的用例看 `tests/themes/` |
