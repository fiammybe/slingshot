<?php
declare(strict_types=1);

namespace Slingshot\Worker;

/** The worker's single JSON answer on STDOUT. */
final class Response
{
	private static bool $sent = false;

	/** @param array<string, mixed> $result */
	public static function ok(array $result): void
	{
		self::send(['result' => $result]);
	}

	public static function fail(string $message, int $status = 2): never
	{
		self::send(['error' => $message]);
		exit($status);
	}

	public static function sent(): bool
	{
		return self::$sent;
	}

	/** @param array<string, mixed> $data */
	private static function send(array $data): void
	{
		if (self::$sent) {
			return;
		}
		self::$sent = true;
		// fwrite to STDOUT is not caught by output buffers, so this is the only thing on STDOUT.
		fwrite(STDOUT, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n");
	}
}
