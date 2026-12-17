<?php
declare(strict_types=1);

use Slingshot\Tools\ToolError;
use Slingshot\Worker\SqlGuard;

return [
	'accepts read statements' => function (): void {
		foreach (['SELECT 1', 'select * from icms_users where uid = 1;', 'SHOW TABLES', 'DESCRIBE icms_users', 'DESC icms_users', 'EXPLAIN SELECT 1',
			'WITH x AS (SELECT 1 AS a) SELECT a FROM x', '(SELECT 1) UNION (SELECT 2)', "SELECT 'drop table; update' AS s",
			'SELECT uid FROM icms_users ORDER BY uid DESC', 'SELECT last_update FROM t', "SELECT FIND_IN_SET('a', 'a,b')"] as $sql) {
			SqlGuard::assertReadOnly($sql);
		}
	},
	'strips a trailing semicolon' => fn () => same('SELECT 1', SqlGuard::assertReadOnly("SELECT 1;\n")),
	'rejects writes and DDL' => function (): void {
		foreach (['UPDATE t SET a = 1', 'DELETE FROM t', 'INSERT INTO t VALUES (1)', 'DROP TABLE t', 'TRUNCATE t', 'SET @a = 1', 'CALL p()', 'LOCK TABLES t READ'] as $sql) {
			throws(ToolError::class, fn () => SqlGuard::assertReadOnly($sql));
		}
	},
	'rejects writes hidden in a read statement' => function (): void {
		foreach (['WITH x AS (SELECT 1) DELETE FROM t', "SELECT * INTO OUTFILE '/tmp/x' FROM t", 'SELECT LOAD_FILE("/etc/passwd")', 'SELECT * FROM t FOR UPDATE', 'SELECT SLEEP(10)'] as $sql) {
			throws(ToolError::class, fn () => SqlGuard::assertReadOnly($sql));
		}
	},
	'rejects more than one statement' => function (): void {
		throws(ToolError::class, fn () => SqlGuard::assertReadOnly('SELECT 1; DROP TABLE t'), 'one statement');
		throws(ToolError::class, fn () => SqlGuard::assertReadOnly("SELECT 1 /* ; */ ; SELECT 2"), 'one statement');
	},
	'ignores comments and literals' => function (): void {
		SqlGuard::assertReadOnly("SELECT 1 -- ; DROP TABLE t\n");
		SqlGuard::assertReadOnly("SELECT 'it''s; DELETE' AS a, \"x\\\";y\" AS b, `odd;name` FROM t");
		throws(ToolError::class, fn () => SqlGuard::assertReadOnly("/* SELECT */ DELETE FROM t"));
	},
	'rejects an empty query' => fn () => throws(ToolError::class, fn () => SqlGuard::assertReadOnly(' ; '), 'empty'),
];
