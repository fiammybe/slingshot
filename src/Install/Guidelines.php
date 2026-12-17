<?php
declare(strict_types=1);

namespace Slingshot\Install;

/**
 * Reads docs/guidelines/<area>/<topic>.md (format of the core's OpenSpec change
 * add-ai-guidelines). Only topics with status decided or legacy-allowed reach agents.
 */
final class Guidelines
{
	public const FOR_AGENTS = ['decided', 'legacy-allowed'];

	/** @return list<array{topic: string, area: string, status: string, summary: string, applies_to: list<string>, path: string}> */
	public static function read(string $dir): array
	{
		$topics = [];
		foreach (glob(rtrim($dir, '/') . '/*/*.md') ?: [] as $file) {
			$meta = self::frontmatter((string) file_get_contents($file));
			if (!isset($meta['topic'], $meta['status'])) {
				continue;
			}
			$topics[] = [
				'topic' => (string) $meta['topic'],
				'area' => basename(dirname($file)),
				'status' => (string) $meta['status'],
				'summary' => (string) ($meta['summary'] ?? ''),
				'applies_to' => array_values((array) ($meta['applies_to'] ?? [])),
				'path' => $file,
			];
		}
		usort($topics, static fn (array $a, array $b): int => [$a['area'], $a['topic']] <=> [$b['area'], $b['topic']]);
		return $topics;
	}

	/** @return list<array<string, mixed>> */
	public static function forAgents(string $dir): array
	{
		return array_values(array_filter(self::read($dir), static fn (array $t): bool => in_array($t['status'], self::FOR_AGENTS, true)));
	}

	/**
	 * Minimal YAML frontmatter: "key: value" scalars and "key:" followed by "- item" lists.
	 *
	 * @return array<string, string|list<string>>
	 */
	public static function frontmatter(string $markdown): array
	{
		if (preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n/s', $markdown, $m) !== 1) {
			return [];
		}
		$data = [];
		$key = null;
		foreach (preg_split('/\r?\n/', $m[1]) ?: [] as $line) {
			if (preg_match('/^([a-z_]+):\s*(.*)$/', $line, $kv) === 1) {
				$key = $kv[1];
				$data[$key] = $kv[2] === '' ? [] : self::unquote($kv[2]);
			} elseif ($key !== null && preg_match('/^\s+-\s+(.*)$/', $line, $item) === 1 && is_array($data[$key])) {
				$data[$key][] = self::unquote($item[1]);
			}
		}
		return $data;
	}

	private static function unquote(string $value): string
	{
		$value = trim($value);
		if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
			return substr($value, 1, -1);
		}
		return $value;
	}
}
