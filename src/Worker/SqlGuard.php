<?php
declare(strict_types=1);

namespace Slingshot\Worker;

use Slingshot\Tools\ToolError;

/**
 * First line of defence for database_query: one statement, and only statements that read.
 * The second line is the READ ONLY transaction the query runs in.
 */
final class SqlGuard
{
	private const ALLOWED_FIRST = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH'];
	private const FORBIDDEN = [
		'INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'MERGE', 'CREATE', 'ALTER', 'DROP', 'TRUNCATE', 'RENAME',
		'GRANT', 'REVOKE', 'LOCK', 'UNLOCK', 'CALL', 'DO', 'HANDLER', 'LOAD', 'SET', 'INTO', 'OUTFILE', 'DUMPFILE',
		'LOAD_FILE', 'SLEEP', 'BENCHMARK', 'GET_LOCK',
	];

	/** Returns the statement without a trailing semicolon, or throws ToolError. */
	public static function assertReadOnly(string $sql): string
	{
		$sql = trim($sql);
		$sql = rtrim($sql, "; \t\n\r");
		if ($sql === '') {
			throw new ToolError('The query is empty.');
		}
		$code = self::strip($sql);
		if (str_contains($code, ';')) {
			throw new ToolError('Only one statement per call is allowed.');
		}
		if (preg_match('/^\s*\(*\s*([A-Za-z]+)/', $code, $m) !== 1 || !in_array(strtoupper($m[1]), self::ALLOWED_FIRST, true)) {
			throw new ToolError('Only read queries are allowed: SELECT, SHOW, DESCRIBE, EXPLAIN or WITH … SELECT.');
		}
		if (preg_match('/\b(' . implode('|', self::FORBIDDEN) . ')\b/i', $code, $m) === 1) {
			throw new ToolError("The query contains {$m[1]}, which is not allowed in a read-only query.");
		}
		if (preg_match('/\bFOR\s+(UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b/i', $code) === 1) {
			throw new ToolError('Locking reads are not allowed.');
		}
		return $sql;
	}

	/** The SQL with comments removed and string literals and quoted names emptied. */
	public static function strip(string $sql): string
	{
		$out = '';
		$len = strlen($sql);
		for ($i = 0; $i < $len; $i++) {
			$c = $sql[$i];
			$next = $sql[$i + 1] ?? '';
			if ($c === '/' && $next === '*') {
				$end = strpos($sql, '*/', $i + 2);
				$i = $end === false ? $len : $end + 1;
				$out .= ' ';
			} elseif (($c === '-' && $next === '-') || $c === '#') {
				$end = strpos($sql, "\n", $i);
				$i = $end === false ? $len : $end;
				$out .= ' ';
			} elseif ($c === "'" || $c === '"' || $c === '`') {
				$j = $i + 1;
				while ($j < $len) {
					if ($sql[$j] === '\\' && $c !== '`') {
						$j += 2;
						continue;
					}
					if ($sql[$j] === $c) {
						if (($sql[$j + 1] ?? '') === $c) {
							$j += 2;
							continue;
						}
						break;
					}
					$j++;
				}
				$out .= $c === '`' ? '`x`' : "''";
				$i = $j;
			} else {
				$out .= $c;
			}
		}
		return $out;
	}
}
