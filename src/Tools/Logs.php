<?php
declare(strict_types=1);

namespace Slingshot\Tools;

/**
 * Reads the site's log files without booting it, so the logs stay readable when the site
 * itself is broken. Sources: "log_files" from slingshot.json, the JSON-lines event log of
 * the core (ICMS_LOG_FILE) and PHP's own error_log, when they exist.
 */
final class Logs
{
	private const TAIL_BYTES = 262144;
	private const NOISE = ['Undefined array key "QUERY_STRING"'];

	/** @param list<string> $configured */
	public function __construct(private readonly array $configured)
	{
	}

	/** @return list<string> existing log files */
	public function sources(): array
	{
		$candidates = $this->configured;
		foreach ([getenv('ICMS_LOG_FILE') ?: null, ini_get('error_log') ?: null] as $file) {
			if ($file !== null && $file !== 'syslog') {
				$candidates[] = $file;
			}
		}
		return array_values(array_unique(array_filter($candidates, 'is_file')));
	}

	/** @return list<array<string, mixed>> entries of one file, oldest first */
	public function entries(string $file): array
	{
		$size = (int) filesize($file);
		$handle = fopen($file, 'rb');
		if ($handle === false) {
			return [];
		}
		if ($size > self::TAIL_BYTES) {
			fseek($handle, -self::TAIL_BYTES, SEEK_END);
			fgets($handle); // skip the partial first line
		}
		$entries = [];
		$current = null;
		while (($line = fgets($handle)) !== false) {
			$line = rtrim($line, "\r\n");
			if ($line === '') {
				continue;
			}
			$json = $line[0] === '{' ? json_decode($line, true) : null;
			if (is_array($json)) {
				$entries[] = $current;
				$current = null;
				$entries[] = self::fromJson($json);
				continue;
			}
			if ($line[0] === '[' || $current === null) {
				$entries[] = $current;
				$current = self::fromText($line);
			} else {
				$current['message'] .= "\n" . $line; // stack trace and other continuation lines
			}
		}
		$entries[] = $current;
		fclose($handle);

		return array_values(array_filter($entries, static function (?array $e): bool {
			if ($e === null || $e['level'] === 'request') {
				return false;
			}
			foreach (self::NOISE as $noise) {
				if (str_contains($e['message'], $noise)) {
					return false;
				}
			}
			return true;
		}));
	}

	/** @return array<string, mixed> */
	private static function fromText(string $line): array
	{
		$time = null;
		if (preg_match('/^\[([^\]]+)\]\s*(.*)$/s', $line, $m) === 1) {
			$time = $m[1];
			$line = $m[2];
		}
		$level = 'info';
		if (preg_match('/^\S+:\d+ \[\d{3}\]: |^\S+:\d+ (Accepted|Closing)$/', $line) === 1) {
			$level = 'request'; // php -S access lines
		} elseif (preg_match('/PHP (Fatal error|Parse error)|Uncaught |PHP Error|Allowed memory size/i', $line) === 1) {
			$level = 'error';
		} elseif (preg_match('/PHP Warning/i', $line) === 1) {
			$level = 'warning';
		} elseif (preg_match('/PHP (Notice|Deprecated|Strict)/i', $line) === 1) {
			$level = 'notice';
		}
		return ['time' => $time, 'level' => $level, 'message' => $line];
	}

	/** @param array<string, mixed> $json @return array<string, mixed> */
	private static function fromJson(array $json): array
	{
		$level = strtolower((string) ($json['level'] ?? $json['level_name'] ?? 'info'));
		$level = match ($level) {
			'emergency', 'alert', 'critical', 'error', 'fatal' => 'error',
			'warning', 'warn' => 'warning',
			'notice', 'deprecated' => 'notice',
			default => 'info',
		};
		return [
			'time' => $json['time'] ?? $json['timestamp'] ?? $json['datetime'] ?? null,
			'level' => $level,
			'message' => (string) ($json['message'] ?? $json['event'] ?? json_encode($json)),
			'context' => array_diff_key($json, array_flip(['time', 'timestamp', 'datetime', 'level', 'level_name', 'message'])),
		];
	}

	public static function rank(string $level): int
	{
		return ['info' => 0, 'notice' => 1, 'warning' => 2, 'error' => 3][$level] ?? 0;
	}
}
