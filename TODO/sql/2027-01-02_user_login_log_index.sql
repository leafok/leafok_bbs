-- 主修：加速 LBBS 查询用户末次登录 IP
--
-- LBBS utils/leafok/backend_leafok_login.c:
--   SELECT login_ip FROM user_login_log WHERE UID = ? ORDER BY login_dt DESC, ID DESC LIMIT 1
--
-- (UID, login_dt DESC, ID DESC) 让等值前缀 UID 直接按 ORDER BY 的顺序返回，
-- LIMIT 1 只需读取一条索引记录。原单列 UID 索引是新复合索引的最左前缀，
-- 一并删除；login_dt 单列索引保留，用于清理任务
-- (DELETE ... WHERE login_dt < ...) 和登录统计的日期范围查询。
--
-- 降序索引依赖 MySQL 8.0+（服务器为 8.4）。

ALTER TABLE `user_login_log`
  ADD INDEX `UID_login_dt_ID` (`UID`, `login_dt` DESC, `ID` DESC),
  DROP INDEX `UID`,
  ALGORITHM = INPLACE, LOCK = NONE;

-- 验证
SHOW INDEX FROM `user_login_log`;
EXPLAIN SELECT login_ip FROM `user_login_log`
        WHERE UID = 1 ORDER BY login_dt DESC, ID DESC LIMIT 1;
-- 期望 type=ref，key=UID_login_dt_ID

-- 回滚
-- ALTER TABLE `user_login_log`
--   ADD INDEX `UID` (`UID`),
--   DROP INDEX `UID_login_dt_ID`,
--   ALGORITHM = INPLACE, LOCK = NONE;
