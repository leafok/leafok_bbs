-- 主修：friend_list 去掉无业务含义的自增 ID，改用 (UID, fUID) 作为主键
--
-- 先发布 bbs/user_service_friend.php 的改动（查询/删除改为按 UID + fUID），再执行本段；
-- 新版 PHP 对旧表同样可用，反过来旧版 PHP 的 SELECT ID 在新表会失败。
-- ADD PRIMARY KEY 要求表中没有重复的 (UID, fUID)，执行前先查重并清理重复行：
--   SELECT UID, fUID, COUNT(*) AS cnt, GROUP_CONCAT(ID) AS ids
--     FROM friend_list GROUP BY UID, fUID HAVING cnt > 1;
-- 保留单列 fUID 索引用于仅按 fUID 的关联/反查；单列 UID 索引被复合主键最左前缀覆盖，删除。

ALTER TABLE `friend_list`
  DROP PRIMARY KEY,
  DROP COLUMN `ID`,
  DROP KEY `UID`,
  ADD PRIMARY KEY (`UID`, `fUID`);

-- 验证
SHOW CREATE TABLE `friend_list`;
SELECT COUNT(*) AS `total`, COUNT(DISTINCT `UID`, `fUID`) AS `pairs` FROM `friend_list`;
EXPLAIN SELECT * FROM `friend_list` WHERE `UID` = 1 AND `fUID` = 2;  -- 期望 type=const 或 eq_ref，key=PRIMARY

-- 回滚（会丢失原有 ID 值，但该列无业务引用；如确需保留需提前备份）
-- ALTER TABLE `friend_list`
--   DROP PRIMARY KEY,
--   ADD COLUMN `ID` mediumint NOT NULL AUTO_INCREMENT FIRST,
--   ADD PRIMARY KEY (`ID`),
--   ADD KEY `UID` (`UID`);
