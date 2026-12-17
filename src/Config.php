<?php
declare(strict_types=1);

namespace Slingshot;

/**
 * Settings from slingshot.json. The file is optional: without it Slingshot looks for
 * an ImpressCMS web root in the current folder (./htdocs or .).
 */
final class Config
{
	public const FILE = 'slingshot.json';

	/**
	 * @param list<string> $logFiles absolute paths
	 * @param list<string> $allowedHosts extra hosts besides the built-in local ones
	 * @param list<int>|null $asGroups
	 */
	public function __construct(
		public readonly string $baseDir,
		public readonly ?string $file,
		public readonly ?string $webRoot,
		public readonly string $php,
		public readonly ?string $asUser,
		public readonly ?array $asGroups,
		public readonly array $logFiles,
		public readonly array $allowedHosts,
		public readonly int $timeout,
	) {
	}

	public static function load(?string $startDir = null): self
	{
		$startDir = $startDir ?? (string) getcwd();
		$file = getenv('SLINGSHOT_CONFIG') ?: self::find($startDir);
		$data = [];
		if ($file !== null) {
			if (!is_file($file)) {
				throw new \RuntimeException("Config file not found: {$file}");
			}
			$data = json_decode((string) file_get_contents($file), true);
			if (!is_array($data)) {
				throw new \RuntimeException("{$file} is not valid JSON");
			}
		}
		$baseDir = $file !== null ? dirname((string) realpath($file)) : $startDir;

		return self::fromArray($data, $baseDir, $file !== null ? (string) realpath($file) : null);
	}

	/** @param array<string, mixed> $data */
	public static function fromArray(array $data, string $baseDir, ?string $file = null): self
	{
		$webRoot = isset($data['web_root']) ? self::absolute((string) $data['web_root'], $baseDir) : self::detectWebRoot($baseDir);
		$profile = is_array($data['profile'] ?? null) ? $data['profile'] : [];
		$groups = $profile['as_groups'] ?? null;

		return new self(
			baseDir: $baseDir,
			file: $file,
			webRoot: $webRoot,
			php: (string) ($data['php'] ?? PHP_BINARY),
			asUser: isset($profile['as_user']) ? (string) $profile['as_user'] : null,
			asGroups: is_array($groups) ? array_map('intval', $groups) : null,
			logFiles: array_map(static fn ($f): string => self::absolute((string) $f, $baseDir), (array) ($data['log_files'] ?? [])),
			allowedHosts: array_map('strval', (array) ($data['allowed_hosts'] ?? [])),
			timeout: max(1, (int) ($data['timeout'] ?? 30)),
		);
	}

	public static function find(string $dir): ?string
	{
		$dir = realpath($dir) ?: $dir;
		while (true) {
			if (is_file($dir . '/' . self::FILE)) {
				return $dir . '/' . self::FILE;
			}
			$parent = dirname($dir);
			if ($parent === $dir) {
				return null;
			}
			$dir = $parent;
		}
	}

	public static function detectWebRoot(string $dir): ?string
	{
		foreach ([$dir . '/htdocs', $dir] as $candidate) {
			if (is_file($candidate . '/mainfile.php') && is_dir($candidate . '/libraries')) {
				return realpath($candidate) ?: $candidate;
			}
		}
		return null;
	}

	public static function absolute(string $path, string $baseDir): string
	{
		if ($path === '' || $path[0] === '/' || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1) {
			return $path;
		}
		return rtrim($baseDir, '/\\') . '/' . $path;
	}
}
