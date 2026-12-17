<?php
/**
 * Slingshot worker: boots the site, runs one tool and prints one JSON object on STDOUT.
 * Started by Slingshot\Worker\Client, one process per tool call. Reads the request from STDIN.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Slingshot\Tools\ToolError;
use Slingshot\Worker\ActingUser;
use Slingshot\Worker\Boot;
use Slingshot\Worker\Response;
use Slingshot\Worker\Tools;

register_shutdown_function(static function (): void {
	$error = error_get_last();
	if (!Response::sent() && $error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
		Response::fail("PHP fatal error: {$error['message']} in {$error['file']}:{$error['line']}", 4);
	}
});

$request = json_decode((string) stream_get_contents(STDIN), true);
if (!is_array($request) || !isset($request['web_root'], $request['tool'])) {
	Response::fail('Invalid worker request.');
}

try {
	Boot::boot((string) $request['web_root']);
	$actingAs = ActingUser::apply($request['as_user'] ?? null, $request['as_groups'] ?? null);
	Response::ok((new Tools($actingAs))->call((string) $request['tool'], (array) ($request['arguments'] ?? [])));
} catch (ToolError | Slingshot\SiteException $e) {
	Response::fail($e->getMessage());
} catch (PDOException $e) {
	Response::fail('The site could not reach its database: ' . $e->getMessage() . '. Is the database server running?');
} catch (Throwable $e) {
	Response::fail($e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
}
while (ob_get_level() > 0) {
	ob_end_flush();
}
exit(0);
