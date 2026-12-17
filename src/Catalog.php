<?php
declare(strict_types=1);

namespace Slingshot;

use Slingshot\Tools\AbsoluteUrl;
use Slingshot\Tools\LastError;
use Slingshot\Tools\Logs;
use Slingshot\Tools\ReadLogEntries;
use Slingshot\Tools\Tool;
use Slingshot\Tools\ToolError;
use Slingshot\Tools\WorkerTool;
use Slingshot\Worker\Client;

/** All MCP tools of the MVP. */
final class Catalog
{
	/** @return list<Tool> */
	public static function tools(Config $config): array
	{
		$site = static function () use ($config): Site {
			try {
				$site = Site::fromWebRoot($config->webRoot);
				$site->assertLocal($config->allowedHosts);
				return $site;
			} catch (SiteException $e) {
				throw new ToolError($e->getMessage());
			}
		};
		$client = new Client($config, $site);

		return [
			new WorkerTool(
				$client,
				'application_info',
				'Application info',
				'Returns the ImpressCMS version, PHP version and extensions, site URL and paths, debug mode, database server and table prefix, and every installed module with its version and status. Call this first in a session. With as_user or as_groups, each module also shows whether that user may read and administer it.',
				actsAsUser: true,
			),
			new WorkerTool(
				$client,
				'database_schema',
				'Database schema',
				'Lists the site\'s tables (with the table prefix) and their columns. With "table", returns the column types, defaults and indexes of that table. Read-only.',
				['table' => ['type' => 'string', 'description' => 'One table, with or without the table prefix, for example "users" or "icms_users".']],
			),
			new WorkerTool(
				$client,
				'database_query',
				'Database query',
				'Runs one read-only SQL statement (SELECT, SHOW, DESCRIBE, EXPLAIN, WITH … SELECT) against the site\'s database, inside a READ ONLY transaction. Write "{prefix}" for the table prefix, for example SELECT uid, uname FROM {prefix}_users. Use it to inspect data; never to change it.',
				[
					'query' => ['type' => 'string', 'description' => 'The SQL statement.'],
					'max_rows' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => 'Maximum rows to return. Default 100.'],
				],
				['query'],
			),
			new AbsoluteUrl($site),
			new ReadLogEntries(new Logs($config->logFiles)),
			new LastError(new Logs($config->logFiles)),
		];
	}

	public static function instructions(Config $config): string
	{
		return implode("\n", [
			'ImpressCMS Slingshot gives read-only access to a local ImpressCMS development site.',
			'- Start with application_info to learn the core version, PHP version, table prefix and modules.',
			'- Use database_schema and database_query (read-only, "{prefix}" for the table prefix) instead of guessing table or column names.',
			'- After a page fails, call last_error or read_log_entries before changing code.',
			'- Use get_absolute_url for links to the site; never guess host or port.',
			'- Tools act without a user by default. Pass as_user (uid or login name) or as_groups to see permissions as that user.',
			'- Coding guidelines for this ImpressCMS version are in docs/guidelines/ of the core repository; follow topics with status decided or legacy-allowed.',
		]);
	}
}
