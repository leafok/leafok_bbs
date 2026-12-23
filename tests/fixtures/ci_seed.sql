-- Minimal board data for the CI test suite.
-- TODO/sql/sample_data.sql provides the administrator account and sections 1/2;
-- db_query_test expects an article in SID 4, and the page tests discover the
-- first section from main.php (SID 1).

INSERT INTO `section_config`
  (`SID`, `sname`, `CID`, `title`, `comment`, `topic_retention`, `announcement`,
   `enable`, `exp_get`, `recommend`, `set_UID`, `set_dt`, `set_ip`, `sort_order`,
   `read_user_level`, `write_user_level`)
VALUES
  (4, 'Test4', 1, '测试版', '', 0, '', 1, 0, 0, 1, '2026-01-01 00:00:00', '127.0.0.1', 4, 0, 1);

INSERT INTO `bbs_content` (`CID`, `AID`, `content`) VALUES
  (1, 1, 'CI 测试正文'),
  (2, 2, 'CI 测试正文（首个版块）');

INSERT INTO `bbs`
  (`AID`, `SID`, `TID`, `UID`, `username`, `nickname`, `title`, `CID`, `sub_dt`,
   `sub_ip`, `visible`, `last_reply_dt`, `last_reply_UID`, `last_reply_username`,
   `last_reply_nickname`, `icon`, `length`, `reply_count`, `attachment_count`)
VALUES
  (1, 4, 0, 1, 'sysop', '懂王', 'CI 测试主题', 1, '2026-01-01 00:00:00',
   '127.0.0.1', 1, '2026-01-01 00:00:00', 0, NULL, NULL, 1, 10, 0, 0),
  (2, 1, 0, 1, 'sysop', '懂王', 'CI 测试主题（首版）', 2, '2026-01-01 00:00:00',
   '127.0.0.1', 1, '2026-01-01 00:00:00', 0, NULL, NULL, 1, 10, 0, 0);
