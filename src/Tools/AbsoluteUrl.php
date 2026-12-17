<?php
declare(strict_types=1);

namespace Slingshot\Tools;

use Slingshot\Site;

/** Turns a path on the site into a full URL, so agents never guess host or port. */
final class AbsoluteUrl implements Tool
{
	/** @param \Closure(): Site $site */
	public function __construct(private readonly \Closure $site)
	{
	}

	public function name(): string
	{
		return 'get_absolute_url';
	}

	public function definition(): array
	{
		return [
			'name' => 'get_absolute_url',
			'title' => 'Absolute URL',
			'description' => 'Returns the full URL of a page on the local site, for example to open it in a browser or with curl. Use it instead of guessing host and port.',
			'inputSchema' => [
				'type' => 'object',
				'properties' => [
					'path' => ['type' => 'string', 'description' => 'Path relative to the site root, such as "user.php" or "modules/system/admin.php?fct=preferences". Default: the home page.'],
					'module' => ['type' => 'string', 'description' => 'Module dirname; the path is then relative to modules/<module>/.'],
				],
				'additionalProperties' => false,
			],
			'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
		];
	}

	public function call(array $arguments): array
	{
		$site = ($this->site)();
		$path = ltrim((string) ($arguments['path'] ?? ''), '/');
		if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $path) === 1 || str_contains($path, '..')) {
			throw new ToolError('Give a path on the site, not a full URL, and without "..".');
		}
		$module = (string) ($arguments['module'] ?? '');
		if ($module !== '') {
			if (preg_match('/^[A-Za-z0-9_-]+$/', $module) !== 1) {
				throw new ToolError('Invalid module dirname.');
			}
			if (!is_dir($site->webRoot . '/modules/' . $module)) {
				throw new ToolError("There is no module folder modules/{$module}.");
			}
			$path = 'modules/' . $module . '/' . $path;
		}
		return ['url' => $site->url . '/' . $path];
	}
}
