<?php
declare(strict_types=1);

namespace Slingshot\Worker;

use Slingshot\Config;
use Slingshot\Tools\ToolError;

/**
 * Runs one tool call in a fresh PHP process that boots the site. A new process per call
 * keeps the core's static caches and globals from leaking between calls and users.
 */
final class Client
{
	/** @param (\Closure(): \Slingshot\Site)|null $site checks that the site is usable before each call */
	public function __construct(private readonly Config $config, private readonly ?\Closure $site = null)
	{
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	public function run(string $tool, array $arguments): array
	{
		if ($this->site !== null) {
			($this->site)();
		}
		$asUser = $arguments['as_user'] ?? $this->config->asUser;
		$asGroups = $arguments['as_groups'] ?? $this->config->asGroups;
		unset($arguments['as_user'], $arguments['as_groups']);

		$request = json_encode([
			'web_root' => $this->config->webRoot,
			'tool' => $tool,
			'arguments' => (object) $arguments,
			'as_user' => $asUser === null ? null : (string) $asUser,
			'as_groups' => is_array($asGroups) ? array_values(array_map('intval', $asGroups)) : null,
		], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

		$command = [$this->config->php, '-d', 'display_errors=stderr', '-d', 'opcache.enable_cli=0', dirname(__DIR__, 2) . '/worker/worker.php'];
		$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->config->webRoot ?? null);
		if (!is_resource($process)) {
			throw new ToolError('Could not start the PHP worker (' . $this->config->php . ').');
		}
		fwrite($pipes[0], $request);
		fclose($pipes[0]);

		[$stdout, $stderr, $timedOut] = $this->collect($pipes[1], $pipes[2], $this->config->timeout);
		if ($timedOut) {
			proc_terminate($process, 9);
		}
		$status = proc_close($process);

		if ($timedOut) {
			throw new ToolError("The tool did not finish within {$this->config->timeout} seconds.");
		}
		$response = json_decode($stdout, true);
		if (!is_array($response)) {
			throw new ToolError(trim("The worker failed (exit status {$status}).\n" . self::tail($stderr)));
		}
		if (isset($response['error'])) {
			$message = (string) $response['error'];
			$details = self::tail($stderr);
			throw new ToolError($details === '' ? $message : $message . "\n\nOutput of the site while booting:\n" . $details);
		}
		$result = (array) ($response['result'] ?? []);
		$warnings = self::tail($stderr);
		if ($warnings !== '') {
			$result['_site_output'] = $warnings;
		}
		return $result;
	}

	/**
	 * @param resource $out
	 * @param resource $err
	 * @return array{string, string, bool}
	 */
	private function collect($out, $err, int $timeout): array
	{
		stream_set_blocking($out, false);
		stream_set_blocking($err, false);
		$stdout = $stderr = '';
		$deadline = microtime(true) + $timeout;
		$open = [$out, $err];
		while ($open !== []) {
			$left = $deadline - microtime(true);
			if ($left <= 0) {
				return [$stdout, $stderr, true];
			}
			$read = $open;
			$write = $except = null;
			if (@stream_select($read, $write, $except, (int) $left, (int) (fmod($left, 1) * 1e6)) === false) {
				break;
			}
			foreach ($read as $stream) {
				$chunk = fread($stream, 65536);
				if ($chunk === '' || $chunk === false) {
					if (feof($stream)) {
						$open = array_values(array_filter($open, static fn ($s) => $s !== $stream));
					}
					continue;
				}
				if ($stream === $out) {
					$stdout .= $chunk;
				} else {
					$stderr .= $chunk;
				}
			}
		}
		return [$stdout, $stderr, false];
	}

	/** The last lines of the site's own output, without the known harmless notices. */
	private static function tail(string $stderr, int $lines = 20): string
	{
		$all = array_filter(
			explode("\n", trim($stderr)),
			static fn (string $l): bool => trim($l) !== '' && !str_contains($l, 'Undefined array key "QUERY_STRING"'),
		);
		return implode("\n", array_slice($all, -$lines));
	}
}
