-- 主修：让来源闸门走索引
ALTER TABLE send_pass_log ADD INDEX dt (dt, ip), ALGORITHM=INPLACE, LOCK=NONE;

-- 验证
SHOW INDEX FROM send_pass_log;
EXPLAIN SELECT COUNT(*) AS sent_count FROM send_pass_log
        WHERE dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE) AND ip LIKE '10.20.30.%';   -- 期望 type=range key=dt
EXPLAIN SELECT COUNT(*) AS sent_count FROM send_pass_log
        WHERE UID = 1 AND dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE);                -- 期望仍 type=ref key=UID
-- 回滚
ALTER TABLE send_pass_log DROP INDEX dt;
