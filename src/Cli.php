<?php
declare(strict_types=1);

namespace Slingshot;

use Slingshot\Install\Installer;
use Slingshot\Mcp\Server;
use Slingshot\Tools\ToolError;

final class Cli
{
	private const HELP = <<<'TXT'
ImpressCMS Slingshot %s: a local MCP server and agent setup for ImpressCMS development.

Usage:
  slingshot install [--agents=claude,copilot] [--web-root=DIR]
      Writes slingshot.json, .mcp.json (Claude Code), .vscode/mcp.json (Copilot in VS Code)
      and a Slingshot block in CLAUDE.md and .github/copilot-instructions.md.
  slingshot mcp [--config=FILE]
      Runs the MCP server on stdio. Agents start this themselves.
  slingshot doctor [--config=FILE]
      Checks PHP, the configuration, the site, the database and the logs.
  slingshot tool NAME [JSON-ARGUMENTS] [--config=FILE]
      Runs one tool and prints its result, for trying tools out.
  slingshot tools
      Lists the tools.

Options can be written as --name=value or --name value.
TXT;

	/** @param list<string> $argv */
	public function run(array $argv): int
	{
		[$command, $positional, $options] = self::parse($argv);
		try {
			if (isset($options['config'])) {
				putenv('SLINGSHOT_CONFIG=' . $options['config']);
			}
			return match ($command) {
				'mcp' => $this->mcp(),
				'install' => $this->install($options),
				'doctor' => (new Doctor(Config::load()))->run(STDOUT),
				'tool' => $this->tool($positional),
				'tools' => $this->listTools(),
				'--version', 'version' => $this->out(Version::VERSION . "\n"),
				'', 'help', '--help', '-h' => $this->out(sprintf(self::HELP, Version::VERSION) . "\n"),
				default => $this->fail("Unknown command: {$command}. Run `slingshot help`."),
			};
		} catch (SiteException | \RuntimeException $e) {
			return $this->fail($e->getMessage());
		}
	}

	private function mcp(): int
	{
		$config = Config::load();
		$server = new Server(Catalog::tools($config), Catalog::instructions($config));
		$server->serve(STDIN, STDOUT);
		return 0;
	}

	/** @param array<string, string> $options */
	private function install(array $options): int
	{
		$projectDir = (string) getcwd();
		$config = Config::load($projectDir);
		$webRoot = isset($options['web-root']) ? (realpath($options['web-root']) ?: null) : $config->webRoot;
		if ($webRoot === null) {
			return $this->fail('No ImpressCMS web root found in this folder. Pass --web-root=<path to htdocs>.');
		}
		$site = Site::fromWebRoot($webRoot);
		$agents = array_values(array_filter(explode(',', $options['agents'] ?? implode(',', Installer::AGENTS))));
		$unknown = array_diff($agents, Installer::AGENTS);
		if ($unknown !== []) {
			return $this->fail('Unknown agent(s): ' . implode(', ', $unknown) . '. Supported: ' . implode(', ', Installer::AGENTS) . '.');
		}

		$binary = (string) realpath(dirname(__DIR__) . '/bin/slingshot');
		$installer = new Installer($config->file !== null ? dirname($config->file) : $projectDir, $binary, $config->php);
		$written = $installer->install($agents, $webRoot, $projectDir . '/docs/guidelines');

		$this->out("Slingshot is set up for {$site->url} (" . implode(', ', $agents) . ").\n");
		$this->out($written === [] ? "Everything was already up to date.\n" : 'Written: ' . implode(', ', $written) . "\n");
		if (!$site->isLocal($config->allowedHosts)) {
			$this->out("Warning: {$site->host()} is not a local host. The tools will refuse to run until you add it to \"allowed_hosts\" in slingshot.json.\n");
		}
		$this->out("These files contain paths of this machine: keep slingshot.json, .mcp.json and .vscode/mcp.json out of git.\nRun `slingshot doctor` to check the setup.\n");
		return 0;
	}

	/** @param list<string> $positional */
	private function tool(array $positional): int
	{
		$name = $positional[0] ?? '';
		$args = isset($positional[1]) ? json_decode($positional[1], true) : [];
		if (!is_array($args)) {
			return $this->fail('The tool arguments must be a JSON object.');
		}
		foreach (Catalog::tools(Config::load()) as $tool) {
			if ($tool->name() === $name) {
				try {
					$this->out(json_encode($tool->call($args), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
					return 0;
				} catch (ToolError $e) {
					return $this->fail($e->getMessage());
				}
			}
		}
		return $this->fail("Unknown tool: {$name}. Run `slingshot tools`.");
	}

	private function listTools(): int
	{
		foreach (Catalog::tools(Config::fromArray([], (string) getcwd())) as $tool) {
			$d = $tool->definition();
			$this->out(str_pad($d['name'], 20) . ' ' . strtok($d['description'], '.') . ".\n");
		}
		return 0;
	}

	/**
	 * @param list<string> $argv
	 * @return array{string, list<string>, array<string, string>}
	 */
	public static function parse(array $argv): array
	{
		$command = '';
		$positional = [];
		$options = [];
		for ($i = 0; $i < count($argv); $i++) {
			$arg = $argv[$i];
			if (str_starts_with($arg, '--') && $arg !== '--version' && $arg !== '--help') {
				$name = substr($arg, 2);
				if (str_contains($name, '=')) {
					[$name, $value] = explode('=', $name, 2);
				} else {
					$value = isset($argv[$i + 1]) && !str_starts_with($argv[$i + 1], '--') ? $argv[++$i] : '1';
				}
				$options[$name] = $value;
			} elseif ($command === '') {
				$command = $arg;
			} else {
				$positional[] = $arg;
			}
		}
		return [$command, $positional, $options];
	}

	private function out(string $text): int
	{
		fwrite(STDOUT, $text);
		return 0;
	}

	private function fail(string $message): int
	{
		fwrite(STDERR, $message . "\n");
		return 1;
	}
}
