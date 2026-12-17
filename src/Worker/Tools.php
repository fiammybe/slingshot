<?php
declare(strict_types=1);

namespace Slingshot\Worker;

use Slingshot\Tools\ToolError;

/** The tools that need a booted site. Each method returns a JSON object. */
final class Tools
{
	private Database $db;

	public function __construct(private readonly ActingUser $actingAs)
	{
		$this->db = new Database();
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function call(string $tool, array $args): array
	{
		return match ($tool) {
			'application_info' => $this->applicationInfo(),
			'database_schema' => $this->databaseSchema($args),
			'database_query' => $this->databaseQuery($args),
			default => throw new ToolError("Unknown worker tool: {$tool}"),
		};
	}

	/** @return array<string, mixed> */
	private function applicationInfo(): array
	{
		$config = $GLOBALS['icmsConfig'] ?? [];
		$modules = [];
		foreach (\icms::handler('icms_module')->getObjects(null, false) as $module) {
			$mid = (int) $module->getVar('mid');
			$entry = [
				'dirname' => (string) $module->getVar('dirname'),
				'name' => (string) $module->getVar('name', 'n'),
				'version' => self::moduleVersion($module->getVar('version')),
				'active' => (bool) $module->getVar('isactive'),
				'has_admin' => (bool) $module->getVar('hasadmin'),
				'is_ipf' => (bool) ($module->getVar('ipf') ?? false),
			];
			if (!$this->actingAs->isDeveloper()) {
				$entry['can_read'] = $this->actingAs->can('module_read', $mid);
				$entry['can_admin'] = $this->actingAs->can('module_admin', $mid);
			}
			$modules[] = $entry;
		}

		return [
			'impresscms' => [
				'version' => defined('ICMS_VERSION_NAME') ? ICMS_VERSION_NAME : null,
				'build' => defined('ICMS_VERSION_BUILD') ? ICMS_VERSION_BUILD : null,
				'system_db_version' => defined('ICMS_SYSTEM_DBVERSION') ? ICMS_SYSTEM_DBVERSION : null,
				'headless_support' => method_exists('icms', 'setUser'),
			],
			'php' => ['version' => PHP_VERSION, 'extensions' => self::relevantExtensions()],
			'site' => [
				'url' => ICMS_URL,
				'root_path' => ICMS_ROOT_PATH,
				'trust_path' => ICMS_TRUST_PATH,
				'language' => $config['language'] ?? null,
				'theme' => $config['theme_set'] ?? null,
				'debug_mode' => self::debugMode($config['debug_mode'] ?? null),
				'closed' => (bool) ($config['closesite'] ?? false),
			],
			'database' => [
				'type' => defined('XOOPS_DB_TYPE') ? XOOPS_DB_TYPE : null,
				'server' => $this->db->serverVersion(),
				'name' => $this->db->name(),
				'table_prefix' => $this->db->prefix(),
			],
			'modules' => $modules,
			'acting_as' => $this->actingAs->describe(),
		];
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	private function databaseSchema(array $args): array
	{
		$prefix = $this->db->prefix();
		$table = isset($args['table']) && $args['table'] !== '' ? (string) $args['table'] : null;
		if ($table !== null && !str_starts_with($table, $prefix . '_')) {
			$table = $prefix . '_' . $table;
		}

		return $this->db->readOnly(function (\PDO $pdo) use ($prefix, $table): array {
			if ($table === null) {
				$stmt = $pdo->prepare(
					'SELECT t.TABLE_NAME AS name, t.ENGINE AS engine, t.TABLE_ROWS AS rows_estimate, t.TABLE_COMMENT AS comment,
						GROUP_CONCAT(c.COLUMN_NAME ORDER BY c.ORDINAL_POSITION SEPARATOR ",") AS columns
					FROM information_schema.TABLES t
					JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
					WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME LIKE ?
					GROUP BY t.TABLE_NAME, t.ENGINE, t.TABLE_ROWS, t.TABLE_COMMENT
					ORDER BY t.TABLE_NAME'
				);
				$stmt->execute([addcslashes($prefix, '_%') . '\_%']);
				$tables = array_map(static fn (array $r): array => [
					'name' => $r['name'],
					'engine' => $r['engine'],
					'rows_estimate' => $r['rows_estimate'] === null ? null : (int) $r['rows_estimate'],
					'columns' => explode(',', (string) $r['columns']),
				] + ($r['comment'] !== '' ? ['comment' => $r['comment']] : []), $stmt->fetchAll());

				return ['table_prefix' => $prefix, 'tables' => $tables, 'hint' => 'Pass "table" for the columns and indexes of one table.'];
			}

			$stmt = $pdo->prepare(
				'SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS `default`,
					COLUMN_KEY AS `key`, EXTRA AS extra, COLUMN_COMMENT AS comment
				FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION'
			);
			$stmt->execute([$table]);
			$columns = array_map(static function (array $c): array {
				$c['nullable'] = $c['nullable'] === 'YES';
				return array_filter($c, static fn ($v): bool => $v !== '' && $v !== null || is_bool($v));
			}, $stmt->fetchAll());
			if ($columns === []) {
				throw new ToolError("Table {$table} does not exist. Call database_schema without a table to list them.");
			}
			$stmt = $pdo->prepare(
				'SELECT INDEX_NAME AS name, NON_UNIQUE AS non_unique, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns
				FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
				GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME = "PRIMARY" DESC, INDEX_NAME'
			);
			$stmt->execute([$table]);
			$indexes = array_map(static fn (array $i): array => [
				'name' => $i['name'],
				'unique' => !(int) $i['non_unique'],
				'columns' => explode(',', (string) $i['columns']),
			], $stmt->fetchAll());

			return ['table' => $table, 'columns' => $columns, 'indexes' => $indexes];
		});
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	private function databaseQuery(array $args): array
	{
		$sql = SqlGuard::assertReadOnly(str_replace('{prefix}', $this->db->prefix(), (string) ($args['query'] ?? '')));
		$max = min(1000, max(1, (int) ($args['max_rows'] ?? 100)));

		return $this->db->readOnly(function (\PDO $pdo) use ($sql, $max): array {
			$started = microtime(true);
			$stmt = $pdo->query($sql);
			$rows = [];
			$truncated = false;
			while (($row = $stmt->fetch()) !== false) {
				if (count($rows) === $max) {
					$truncated = true;
					break;
				}
				$rows[] = $row;
			}
			$columns = [];
			for ($i = 0; $i < $stmt->columnCount(); $i++) {
				$columns[] = $stmt->getColumnMeta($i)['name'] ?? (string) $i;
			}
			return [
				'columns' => $columns,
				'rows' => $rows,
				'row_count' => count($rows),
				'truncated' => $truncated,
				'duration_ms' => round((microtime(true) - $started) * 1000, 1),
			];
		});
	}

	private static function moduleVersion(mixed $version): string
	{
		// Older modules store 1.23 as 123.
		if (is_numeric($version) && !str_contains((string) $version, '.')) {
			return number_format(((int) $version) / 100, 2, '.', '');
		}
		return (string) $version;
	}

	private static function debugMode(mixed $value): ?string
	{
		return match ((int) $value) {
			0 => 'off',
			1 => 'inline',
			2 => 'popup',
			3 => 'smarty',
			default => $value === null ? null : (string) $value,
		};
	}

	/** @return list<string> */
	private static function relevantExtensions(): array
	{
		return array_values(array_filter(
			['pdo_mysql', 'mysqli', 'mbstring', 'gd', 'curl', 'intl', 'xml', 'zip', 'opcache', 'xdebug', 'pdo_sqlite'],
			'extension_loaded',
		));
	}
}
