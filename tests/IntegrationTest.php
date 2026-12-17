<?php
declare(strict_types=1);

use Slingshot\Catalog;
use Slingshot\Config;
use Slingshot\Tools\ToolError;

// Runs against a real local site: SLINGSHOT_TEST_WEB_ROOT=/path/to/htdocs php tests/run.php
$webRoot = getenv('SLINGSHOT_TEST_WEB_ROOT') ?: null;
$tools = [];
if ($webRoot !== null) {
	foreach (Catalog::tools(Config::fromArray(['web_root' => $webRoot], sys_get_temp_dir())) as $tool) {
		$tools[$tool->name()] = $tool;
	}
}
$skip = fn (callable $test) => fn () => $webRoot === null ? 'skip' : $test();

return [
	'application_info boots the site' => $skip(function () use ($tools): void {
		$info = $tools['application_info']->call([]);
		check(str_starts_with((string) $info['impresscms']['version'], 'ImpressCMS'));
		check(in_array('system', array_column($info['modules'], 'dirname'), true));
		same('developer', $info['acting_as']['mode']);
	}),
	'as_user and as_groups change permissions' => $skip(function () use ($tools): void {
		$admin = $tools['application_info']->call(['as_user' => '1'])['modules'][0];
		$anon = $tools['application_info']->call(['as_groups' => [3]])['modules'][0];
		same(true, $admin['can_admin']);
		same(false, $anon['can_admin']);
		throws(ToolError::class, fn () => $tools['application_info']->call(['as_user' => 'no-such-user-xyz']), 'Unknown user');
	}),
	'database tools are read-only' => $skip(function () use ($tools): void {
		check(count($tools['database_schema']->call([])['tables']) > 30);
		same('uid', $tools['database_schema']->call(['table' => 'users'])['columns'][0]['name']);
		same(1, count($tools['database_query']->call(['query' => 'SELECT uid FROM {prefix}_users WHERE uid = 1'])['rows']));
		throws(ToolError::class, fn () => $tools['database_query']->call(['query' => 'DELETE FROM {prefix}_users']));
		same(true, $tools['database_query']->call(['query' => 'SELECT uid FROM {prefix}_users', 'max_rows' => 1])['row_count'] === 1);
	}),
	'unknown arguments are refused' => $skip(fn () => throws(ToolError::class, fn () => $tools['database_schema']->call(['tabel' => 'users']), 'Unknown argument')),
];
