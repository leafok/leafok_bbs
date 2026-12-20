-- 主修：文章记录有效附件数
--
-- attachment_count 只统计已通过审核且有效（未删除、未拒绝）的附件：
--   upload_file.`check` = 1 AND upload_file.deny = 0 AND upload_file.deleted = 0
-- 增量由以下入口维护，计数变化时写入 bbs_article_op（type = 'C'）：
--   manage/upload_process.php    附件通过审核            +1
--   bbs/upload_service_del.php   删除已通过审核的附件     -1
--   manage/db_cleanup.php        清理失效附件             -1（按文章逐条）
-- 用法：直接执行本段。回滚段在末尾，已注释，需要时单独执行。

ALTER TABLE `bbs`
  ADD COLUMN `attachment_count` smallint NOT NULL DEFAULT '0' AFTER `old_SID`;

-- 回填存量文章的有效附件数
UPDATE `bbs` AS b
LEFT JOIN (
  SELECT `ref_AID`, COUNT(*) AS `cnt`
  FROM `upload_file`
  WHERE `check` = 1 AND `deny` = 0 AND `deleted` = 0 AND `ref_AID` > 0
  GROUP BY `ref_AID`
) AS u ON u.`ref_AID` = b.`AID`
SET b.`attachment_count` = IFNULL(u.`cnt`, 0);

-- 验证
SHOW CREATE TABLE `bbs`;
SELECT COUNT(*) AS `articles_with_attachments`, SUM(`attachment_count`) AS `attachment_total`
  FROM `bbs` WHERE `attachment_count` > 0;
SELECT COUNT(*) AS `expected_total` FROM `upload_file`
  WHERE `check` = 1 AND `deny` = 0 AND `deleted` = 0 AND `ref_AID` > 0;

-- 回滚
-- ALTER TABLE `bbs` DROP COLUMN `attachment_count`;
-- DELETE FROM `bbs_article_op` WHERE `type` = 'C';
