<?php
declare(strict_types=1);

use Slingshot\Tools\LastError;
use Slingshot\Tools\Logs;
use Slingshot\Tools\ReadLogEntries;
use Slingshot\Tools\ToolError;

$log = function (string $content): string {
	$file = tmpdir() . '/php.log';
	file_put_contents($file, $content);
	return $file;
};

return [
	'groups stack traces and drops access lines and known noise' => function () use ($log): void {
		$file = $log(implode("\n", [
			'[Thu Dec 17 00:53:19 2026] 127.0.0.1:43728 Accepted',
			'[Thu Dec 17 00:53:19 2026] PHP Warning:  Undefined array key "QUERY_STRING" in /x/libraries/icms.php on line 384',
			'[Thu Dec 17 00:53:19 2026] 127.0.0.1:43728 [200]: GET /boom.php',
			'[Thu Dec 17 00:53:30 2026] PHP Fatal error:  Uncaught RuntimeException: Plain failure in /x/boom.php:2',
			'Stack trace:',
			'#0 /x/boom.php(3): boom()',
			'[Thu Dec 17 00:54:00 2026] PHP Deprecated:  something old',
			'',
		]));
		$entries = (new Logs([$file]))->entries($file);
		same(2, count($entries));
		same('error', $entries[0]['level']);
		check(str_contains($entries[0]['message'], "Stack trace:\n#0 /x/boom.php(3): boom()"));
		same('notice', $entries[1]['level']);
	},
	'reads JSON-lines event logs' => function () use ($log): void {
		$file = $log('{"time":"2026-12-17T00:00:00Z","level":"error","message":"Module install failed","module":"news"}' . "\n");
		$e = (new Logs([$file]))->entries($file)[0];
		same('error', $e['level']);
		same(['module' => 'news'], $e['context']);
	},
	'last_error finds the newest error, warnings only when asked' => function () use ($log): void {
		$file = $log("[a] PHP Fatal error:  first\n[b] PHP Warning:  later warning\n");
		$tool = new LastError(new Logs([$file]));
		same('a', $tool->call([])['error']['time']);
		same('b', $tool->call(['include_warnings' => true])['error']['time']);
	},
	'read_log_entries filters by level and limits' => function () use ($log): void {
		$file = $log("[1] PHP Notice:  n\n[2] PHP Warning:  w\n[3] PHP Fatal error:  e\n");
		$tool = new ReadLogEntries(new Logs([$file]));
		same(['3', '2'], array_column($tool->call(['min_level' => 'warning'])['entries'], 'time'));
		same(['3'], array_column($tool->call(['entries' => 1])['entries'], 'time'));
	},
	'a helpful error without log files' => fn () => throws(ToolError::class, fn () => (new LastError(new Logs(['/nonexistent.log'])))->call([]), 'log_files'),
];
