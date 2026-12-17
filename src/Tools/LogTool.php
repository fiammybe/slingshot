<?php
declare(strict_types=1);

namespace Slingshot\Tools;

abstract class LogTool implements Tool
{
	public function __construct(protected readonly Logs $logs)
	{
	}

	protected function noSources(): ToolError
	{
		return new ToolError('No log file found. Add the paths of your PHP error log or dev-server log to "log_files" in slingshot.json.');
	}

	/** @param array<string, mixed> $props @return array<string, mixed> */
	protected function schema(array $props): array
	{
		return ['type' => 'object', 'properties' => (object) $props, 'additionalProperties' => false];
	}

	protected static function annotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}
}
