<?php
declare(strict_types=1);

namespace Slingshot\Tools;

interface Tool
{
	public function name(): string;

	/** The MCP tool definition: name, title, description, inputSchema, annotations. */
	public function definition(): array;

	/**
	 * Runs the tool. Returns a JSON object (an associative array), which the server sends
	 * as structured content and as text. Throws ToolError for a failure the agent should see.
	 *
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	public function call(array $arguments): array;
}
