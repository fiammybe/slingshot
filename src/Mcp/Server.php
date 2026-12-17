<?php
declare(strict_types=1);

namespace Slingshot\Mcp;

use Slingshot\Tools\Tool;
use Slingshot\Tools\ToolError;
use Slingshot\Version;

/**
 * A minimal MCP server over stdio: newline-delimited JSON-RPC 2.0 on STDIN/STDOUT.
 * Logging goes to STDERR, which MCP clients show in their logs.
 */
final class Server
{
	public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

	/** @var array<string, Tool> */
	private array $tools = [];

	/** @param iterable<Tool> $tools */
	public function __construct(iterable $tools, private readonly string $instructions = '')
	{
		foreach ($tools as $tool) {
			$this->tools[$tool->name()] = $tool;
		}
	}

	/**
	 * @param resource $in
	 * @param resource $out
	 */
	public function serve($in, $out): void
	{
		while (($line = fgets($in)) !== false) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			$response = $this->handleLine($line);
			if ($response !== null) {
				fwrite($out, $response . "\n");
				fflush($out);
			}
		}
	}

	/** Handles one JSON-RPC message and returns the encoded response, or null for a notification. */
	public function handleLine(string $line): ?string
	{
		try {
			$message = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return $this->encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
		}
		if (!is_array($message) || array_is_list($message)) {
			return $this->encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid Request']]);
		}
		$response = $this->handle($message);
		return $response === null ? null : $this->encode($response);
	}

	/**
	 * @param array<string, mixed> $message
	 * @return array<string, mixed>|null
	 */
	public function handle(array $message): ?array
	{
		$method = $message['method'] ?? null;
		$isRequest = array_key_exists('id', $message);
		if (!is_string($method)) {
			// A response from the client (we send no requests), or garbage.
			return $isRequest && !isset($message['result']) && !isset($message['error'])
				? $this->error($message['id'], -32600, 'Invalid Request')
				: null;
		}
		if (!$isRequest) {
			return null; // notifications/initialized, notifications/cancelled, ...
		}
		$id = $message['id'];
		$params = is_array($message['params'] ?? null) ? $message['params'] : [];

		try {
			$result = match ($method) {
				'initialize' => $this->initialize($params),
				'ping' => new \stdClass(),
				'tools/list' => ['tools' => array_values(array_map(static fn (Tool $t): array => $t->definition(), $this->tools))],
				'tools/call' => $this->callTool($params),
				'resources/list' => ['resources' => []],
				'prompts/list' => ['prompts' => []],
				default => throw new RpcError(-32601, "Method not found: {$method}"),
			};
		} catch (RpcError $e) {
			return $this->error($id, $e->getCode(), $e->getMessage());
		} catch (\Throwable $e) {
			fwrite(STDERR, '[slingshot] ' . $e::class . ': ' . $e->getMessage() . "\n");
			return $this->error($id, -32603, 'Internal error: ' . $e->getMessage());
		}
		return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	private function initialize(array $params): array
	{
		$requested = (string) ($params['protocolVersion'] ?? '');
		$result = [
			'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
			'capabilities' => ['tools' => ['listChanged' => false]],
			'serverInfo' => ['name' => Version::NAME, 'title' => 'ImpressCMS Slingshot', 'version' => Version::VERSION],
		];
		if ($this->instructions !== '') {
			$result['instructions'] = $this->instructions;
		}
		return $result;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	private function callTool(array $params): array
	{
		$name = $params['name'] ?? null;
		if (!is_string($name) || !isset($this->tools[$name])) {
			throw new RpcError(-32602, 'Unknown tool: ' . (is_string($name) ? $name : '(none)'));
		}
		$arguments = $params['arguments'] ?? [];
		if (!is_array($arguments)) {
			throw new RpcError(-32602, 'Tool arguments must be an object');
		}
		try {
			$data = $this->tools[$name]->call($arguments);
		} catch (ToolError $e) {
			return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
		}
		return [
			'content' => [['type' => 'text', 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]],
			'structuredContent' => $data,
		];
	}

	/** @return array<string, mixed> */
	private function error(mixed $id, int $code, string $message): array
	{
		return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
	}

	/** @param array<string, mixed> $data */
	private function encode(array $data): string
	{
		return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
	}
}
