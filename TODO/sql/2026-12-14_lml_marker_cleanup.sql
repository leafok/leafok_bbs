-- 主修：去掉 [nolml] 包裹文章尾部的 [lml] 记号
-- 背景：2026-12-14 起 LML 的 [nolml] 重新生效（只关 LML 标签解析、保留 ANSI 颜色转换），且为一次性生效、
--       不再识别 [lml] 复位；以 [nolml] 开头的存量文章若以 [lml] 结尾，该记号会作为普通文本显示。
-- 范围：content LIKE '[nolml]%' 且尾部（允许尾随空白）为字面 '[lml]' 的行（只删字符串末尾）。
-- 实测基线（fenglin 库，MySQL 8.4）：192 条含 '[lml]'，其中 181 条符合本条件
--       （150 条以 [lml]\n 结尾、25 条以 [lml]\r\n 结尾、6 条为裸 [lml]）；删除量 7~14 字节。
-- 不在范围：4 条 [lml] 在正文中间（55433/63869/267324/339366，见文件末的可选段）；
--           2 条不以 [nolml] 开头（标签解析是开启的，[lml] 会作为空记号被吞掉，无需处理）。
-- 用法：按段执行；回滚段已注释，勿整文件 source。

-- 备份目标行（用于回滚与核对）
CREATE TABLE bbs_content_lmlfix_bak AS
SELECT * FROM bbs_content
WHERE content LIKE '[nolml]%'
  AND REGEXP_LIKE(content, '\\[lml\\][[:space:]]*$');

UPDATE bbs_content
SET content = REGEXP_REPLACE(content, '[[:space:]]*\\[lml\\][[:space:]]*$', '')
WHERE content LIKE '[nolml]%'
  AND REGEXP_LIKE(content, '\\[lml\\][[:space:]]*$');

-- 验证
-- 期望 181（fenglin 基线；其它库按实际基线对照）
SELECT COUNT(*) AS backup_rows FROM bbs_content_lmlfix_bak;
-- 期望 0
SELECT COUNT(*) AS remaining
FROM bbs_content
WHERE content LIKE '[nolml]%'
  AND REGEXP_LIKE(content, '\\[lml\\][[:space:]]*$');
-- 期望 min_removed=7, max_removed=14
SELECT MIN(d) AS min_removed, MAX(d) AS max_removed
FROM (SELECT LENGTH(b.content) - LENGTH(a.content) AS d
      FROM bbs_content a JOIN bbs_content_lmlfix_bak b USING (CID)) t;

-- 回滚（需要时手工执行）
-- UPDATE bbs_content a JOIN bbs_content_lmlfix_bak b USING (CID) SET a.content = b.content;
-- DROP TABLE bbs_content_lmlfix_bak;

-- 可选（先人工核对再执行）：正文中间带 [lml] 的 4 条，会显示字面 [lml]
-- SELECT CID FROM bbs_content
-- WHERE content LIKE '[nolml]%' AND content LIKE '%[lml]%'
--   AND NOT REGEXP_LIKE(content, '\\[lml\\][[:space:]]*$');
-- UPDATE bbs_content SET content = REPLACE(content, '[lml]', '')
-- WHERE CID IN (55433, 63869, 267324, 339366);
