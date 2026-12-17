<?php
declare(strict_types=1);

use Slingshot\Mcp\Server;
use Slingshot\Tools\Tool;
use Slingshot\Tools\ToolError;

$echo = new class implements Tool {
	public function name(): string { return 'echo'; }
	public function definition(): array { return ['name' => 'echo', 'description' => 'Echo', 'inputSchema' => ['type' => 'object']]; }
	public function call(array $arguments): array
	{
		if (($arguments['fail'] ?? false) === true) {
			throw new ToolError('it failed');
		}
		return ['said' => $arguments['text'] ?? null];
	}
};
$server = new Server([$echo], 'Use the tools.');
$rpc = fn (string $line) => json_decode((string) $server->handleLine($line), true);

return [
	'initialize negotiates the protocol version' => function () use ($rpc): void {
		$r = $rpc('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}');
		same('2025-06-18', $r['result']['protocolVersion']);
		same('Use the tools.', $r['result']['instructions']);
		check(isset($r['result']['capabilities']['tools']));
		$r = $rpc('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"1999-01-01"}}');
		same(Server::PROTOCOL_VERSIONS[0], $r['result']['protocolVersion']);
	},
	'notifications get no response' => fn () => same(null, $server->handleLine('{"jsonrpc":"2.0","method":"notifications/initialized"}')),
	'ping answers an empty object' => fn () => same('{"jsonrpc":"2.0","id":7,"result":{}}', $server->handleLine('{"jsonrpc":"2.0","id":7,"method":"ping"}')),
	'tools/list lists the tools' => fn () => same('echo', $rpc('{"jsonrpc":"2.0","id":2,"method":"tools/list"}')['result']['tools'][0]['name']),
	'tools/call returns text and structured content' => function () use ($rpc): void {
		$r = $rpc('{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"echo","arguments":{"text":"hi"}}}');
		same(['said' => 'hi'], $r['result']['structuredContent']);
		same('text', $r['result']['content'][0]['type']);
		check(!isset($r['result']['isError']));
	},
	'a failing tool is a tool result with isError' => function () use ($rpc): void {
		$r = $rpc('{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"echo","arguments":{"fail":true}}}');
		same(true, $r['result']['isError']);
		same('it failed', $r['result']['content'][0]['text']);
	},
	'protocol errors' => function () use ($rpc): void {
		same(-32602, $rpc('{"jsonrpc":"2.0","id":5,"method":"tools/call","params":{"name":"nope"}}')['error']['code']);
		same(-32601, $rpc('{"jsonrpc":"2.0","id":6,"method":"foo/bar"}')['error']['code']);
		same(-32700, $rpc('not json')['error']['code']);
		same(-32600, $rpc('[1,2]')['error']['code']);
	},
	'string ids are echoed' => fn () => same('abc', $rpc('{"jsonrpc":"2.0","id":"abc","method":"ping"}')['id']),
];
