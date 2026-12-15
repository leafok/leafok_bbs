-- 主修：复活 BBS<->Usenet 转信桥（innbbsd）所需的四张表 + 伪用户
-- 依据：innwebd 1.6.0 的 schema（fenglin CVS TODO/sql/db_stru.sql rev 1.2）现代化：
--   1) innd_conf: 列名 group -> newsgroup（保留词），新增 passive_mode/last_in_dt
--   2) innd_log:  去掉 PRIMARY KEY (AID)，改为 ID + UNIQUE(msg_id)：一篇文章可能既有入站又有出站记录，
--                 远端 Message-ID 也可能没有本地 AID；唯一键让重试可 ON DUPLICATE KEY UPDATE 幂等
--   3) innd_state: 新增，持久化出站 op-log 水位（loader 的水位在共享内存里且不关心 'A'）
--   4) innd_access: 同时承担入站授权与出站 peer 列表（server/ip/port/use_post/use_ihave/enable）；
--                 标量 news_server/news_port/innd_out_mode 只在没有任何 peer 行时作为默认上游
--   代码：innbbsd 的被动/主动两条路径都写 'A' 到 bbs_article_op（不是旧的 'I'）
-- 用法：按段执行。"主修"段可直接 source；"回滚"段是应急语句，不要和主修段一起 source（会立刻删表）。

CREATE TABLE `innd_conf` (
  `ID` int unsigned NOT NULL AUTO_INCREMENT,
  `newsgroup` varchar(255) NOT NULL DEFAULT '',
  `server` varchar(50) NOT NULL DEFAULT '' COMMENT '上游名，与 innd_access.server 对应',
  `SID` smallint NOT NULL DEFAULT '0',
  `in` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1=接受入站',
  `out` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1=允许出站',
  `passive_mode` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '1=只由 7777 被动喂，0=主动 GROUP/HEAD/BODY 拉',
  `cancel` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1=接受 Control: cancel',
  `last_in_art_id` int unsigned NOT NULL DEFAULT '0',
  `last_in_msg_id` varchar(255) NOT NULL DEFAULT '',
  `last_in_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`ID`),
  KEY `newsgroup` (`newsgroup`),
  KEY `server` (`server`),
  KEY `server_newsgroup` (`server`,`newsgroup`),
  KEY `SID` (`SID`),
  KEY `in` (`in`),
  KEY `out` (`out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `innd_log` (
  `ID` int unsigned NOT NULL AUTO_INCREMENT,
  `msg_id` varchar(255) NOT NULL DEFAULT '',
  `SID` smallint NOT NULL DEFAULT '0',
  `server` varchar(50) NOT NULL DEFAULT '' COMMENT '入站来源 / 出站目标上游',
  `AID` int NOT NULL DEFAULT '0',
  `dir` enum('I','O') NOT NULL DEFAULT 'I',
  `code` smallint NOT NULL DEFAULT '0' COMMENT '0=待发/未确认，240=成功，其余为远端返回码',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `dt` datetime DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `server_msg` (`server`,`msg_id`),
  KEY `dir_code` (`dir`,`code`),
  KEY `SID` (`SID`),
  KEY `AID` (`AID`),
  KEY `dt` (`dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `innd_state` (
  `ID` tinyint unsigned NOT NULL DEFAULT '1',
  `last_op_mid` int unsigned NOT NULL DEFAULT '0',
  `last_run_dt` datetime DEFAULT NULL,
  `last_error` varchar(120) NOT NULL DEFAULT '',
  PRIMARY KEY (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `innd_access` (
  `ID` smallint unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT 'IPv4/IPv6 精确匹配',
  `server` varchar(50) NOT NULL DEFAULT '' COMMENT '该对端所属上游名',
  `port` smallint unsigned NOT NULL DEFAULT '0' COMMENT '出站连接端口，0 用 news_port',
  `use_post` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '作为出站目标时用 POST',
  `use_ihave` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '作为出站目标时用 IHAVE',
  `control` tinyint unsigned NOT NULL DEFAULT '0',
  `ihave` tinyint unsigned NOT NULL DEFAULT '0',
  `enable` tinyint unsigned NOT NULL DEFAULT '1',
  `comment` varchar(120) NOT NULL DEFAULT '',
  PRIMARY KEY (`ID`),
  KEY `ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 已有表（此前按旧版建表）需去掉已废弃的列：
-- ALTER TABLE `innd_access` DROP COLUMN `get`;
-- ALTER TABLE `innd_log` DROP COLUMN `art_id`;

-- 伪用户 UID 单点变量：必须与 bbsd.conf 的 innd_uid 一致。
-- 2333 是 innbbsd.conf 的历史默认值；若已被真实用户占用（本机测试库就是），改这里并同步配置。
SET @innd_uid = 2333;
-- life=999 是 login.c:458 认的免疫值（333/365/666/999），伪用户不会过期。
-- 这行的 username/nickname **不参与文章显示**：旧库 fenglin 里 UID 2333 根本没有 user_list 行，
-- 却有 169 篇 bbs 文章，显示名来自每篇的 bbs.username/bbs.nickname（如 AID 97640）。这里写行只是
-- 防御性补全，'cn.bbs' / 邮箱可随意改；nickname 有唯一键，被占用时改别的。
-- IGNORE：@innd_uid 可能已被真实用户占用，重复执行时保持原行不动，验证段会把它查出来。
INSERT IGNORE INTO `user_list` (`UID`, `username`, `password`, `temp_password`, `enable`, `verified`, `p_login`, `p_post`, `p_msg`)
VALUES (@innd_uid, 'nntp', '', '', 1, 1, 1, 1, 1);
-- 伪用户需要三张表齐全（view_user.php INNER JOIN user_reginfo；birthday/signup_dt 供 DateTimeImmutable）
INSERT IGNORE INTO `user_pubinfo` (`UID`, `nickname`, `email`, `gender`, `life`, `last_login_dt`)
VALUES (@innd_uid, 'cn.bbs', 'nntp@bbs.example.com', 'M', 999, NOW());
INSERT IGNORE INTO `user_reginfo` (`UID`, `name`, `birthday`, `signup_dt`, `signup_ip`)
VALUES (@innd_uid, 'nntp', '1970-01-01 00:00:00', NOW(), NULL);

-- 出站水位单行（重复执行保持原值，避免把已推进的水位清零）
INSERT IGNORE INTO `innd_state` (`ID`, `last_op_mid`) VALUES (1, 0);

-- 验证
SHOW CREATE TABLE `innd_conf`;
SHOW CREATE TABLE `innd_log`;
SHOW CREATE TABLE `innd_state`;
SHOW CREATE TABLE `innd_access`;
SELECT `UID`, `username`, `enable` FROM `user_list` WHERE `UID` = @innd_uid;
-- 期望返回一行 nntp；为空说明该 UID 已被真实用户占用，需换 UID
SELECT `UID`, `username` FROM `user_list` WHERE `UID` = @innd_uid AND `username` = 'nntp';
SELECT `UID`, `nickname`, `life` FROM `user_pubinfo` WHERE `UID` = @innd_uid;
SELECT `UID`, `birthday`, `signup_dt` FROM `user_reginfo` WHERE `UID` = @innd_uid;
SELECT `ID`, `last_op_mid` FROM `innd_state` WHERE `ID` = 1;
-- 存量修复（已按旧版 SQL 建过伪用户时单独执行）：
-- INSERT IGNORE INTO `user_reginfo` (`UID`, `name`, `birthday`, `signup_dt`, `signup_ip`)
-- VALUES (@innd_uid, 'nntp', '1970-01-01 00:00:00', NOW(), NULL);
-- UPDATE `user_pubinfo` SET `last_login_dt` = NOW() WHERE `UID` = @innd_uid AND `last_login_dt` IS NULL;
-- 期望走唯一键而不是全表扫描
EXPLAIN SELECT `ID` FROM `innd_log` WHERE `msg_id` = '<1.1@example.com>';
-- 期望走 dir_code
EXPLAIN SELECT `ID` FROM `innd_log` WHERE `dir` = 'O' AND `code` <> 240 AND `attempts` < 5;

-- 回滚
DROP TABLE IF EXISTS `innd_log`, `innd_state`, `innd_access`, `innd_conf`;
DELETE FROM `user_list` WHERE `UID` = @innd_uid AND `username` = 'nntp';
DELETE FROM `user_reginfo` WHERE `UID` = @innd_uid;
DELETE FROM `user_pubinfo` WHERE `UID` = @innd_uid;
