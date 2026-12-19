-- 主修：站内信件增加类型与主题字段
--
-- 字段与线上表一致：
--   type     enum('private','reply','sysop','mention','like') NOT NULL
--            信件类型：private 用户信件 / reply 回复文章通知 / sysop 管理员操作通知。
--            当前代码使用 private、reply、sysop；mention、like 为枚举中预留值。
--            枚举第一个值为 private，未显式写入 type 时默认即 private。
--   subject  varchar(80) NOT NULL
--            信件主题，允许为空字符串；列表只在主题非空时显示，为空时保持原有样式。
--
-- ADD COLUMN 未指定默认值：存量行的 type 会取枚举第一个值 'private'，subject 取 ''。
--
-- 用法：直接执行本段。回滚段在末尾，已注释，需要时单独执行。

ALTER TABLE `bbs_msg`
  ADD COLUMN `type` enum('private','reply','sysop','mention','like') NOT NULL AFTER `MID`,
  ADD COLUMN `subject` varchar(80) NOT NULL AFTER `toUID`;

-- 验证
SHOW CREATE TABLE `bbs_msg`;
SELECT `type`, COUNT(*) AS `row_count` FROM `bbs_msg` GROUP BY `type`;
SELECT COUNT(*) AS `subject_filled` FROM `bbs_msg` WHERE `subject` <> '';

-- 回滚
-- ALTER TABLE `bbs_msg`
--   DROP COLUMN `subject`,
--   DROP COLUMN `type`;
