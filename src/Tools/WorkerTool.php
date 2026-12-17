<?php
declare(strict_types=1);

namespace Slingshot\Tools;

use Slingshot\Worker\Client;

/** A tool that runs in a worker process with the site booted. */
final class WorkerTool implements Tool
{
	/**
	 * @param array<string, mixed> $properties JSON Schema properties of the tool's own arguments
	 * @param list<string> $required
	 */
	public function __construct(
		private readonly Client $client,
		private readonly string $name,
		private readonly string $title,
		private readonly string $description,
		private readonly array $properties = [],
		private readonly array $required = [],
		private readonly bool $actsAsUser = false,
	) {
	}

	public function name(): string
	{
		return $this->name;
	}

	public function definition(): array
	{
		$properties = $this->properties;
		if ($this->actsAsUser) {
			$properties['as_user'] = ['type' => 'string', 'description' => 'Act as this existing user (uid or login name), so permission checks apply to them.'];
			$properties['as_groups'] = ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Act as a visitor in exactly these group ids (1 webmasters, 2 registered users, 3 anonymous). Ignored when as_user is given.'];
		}
		$schema = ['type' => 'object', 'properties' => (object) $properties, 'additionalProperties' => false];
		if ($this->required !== []) {
			$schema['required'] = $this->required;
		}
		return [
			'name' => $this->name,
			'title' => $this->title,
			'description' => $this->description,
			'inputSchema' => $schema,
			'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
		];
	}

	public function call(array $arguments): array
	{
		foreach ($this->required as $key) {
			if (!isset($arguments[$key]) || $arguments[$key] === '') {
				throw new ToolError("Missing argument: {$key}");
			}
		}
		$allowed = array_keys($this->properties);
		if ($this->actsAsUser) {
			$allowed = [...$allowed, 'as_user', 'as_groups'];
		}
		$unknown = array_diff(array_keys($arguments), $allowed);
		if ($unknown !== []) {
			throw new ToolError('Unknown argument(s): ' . implode(', ', $unknown));
		}
		return $this->client->run($this->name, $arguments);
	}
}
