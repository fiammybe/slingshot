<?php
declare(strict_types=1);

use Slingshot\Install\Guidelines;
use Slingshot\Install\Installer;

function guideline(string $dir, string $area, string $topic, string $status, array $appliesTo = []): void
{
	@mkdir("{$dir}/{$area}", 0777, true);
	$applies = $appliesTo === [] ? '' : "applies_to:\n" . implode('', array_map(fn ($p) => "  - \"{$p}\"\n", $appliesTo));
	file_put_contents("{$dir}/{$area}/{$topic}.md", "---\ntopic: {$topic}\nstatus: {$status}\nsince: 2.1.0\nsummary: Rule for {$topic}.\n{$applies}decisions:\n  - https://example.org/1\n---\n\n## Rule\n\nX.\n");
}

return [
	'frontmatter scalars and lists' => function (): void {
		$meta = Guidelines::frontmatter("---\ntopic: forms\nstatus: 'decided'\napplies_to:\n  - \"modules/*/admin/**\"\n  - '*.php'\nsummary: Use icms_form.\n---\nbody");
		same('forms', $meta['topic']);
		same('decided', $meta['status']);
		same(['modules/*/admin/**', '*.php'], $meta['applies_to']);
		same([], Guidelines::frontmatter('no frontmatter'));
	},
	'only decided and legacy-allowed topics reach agents' => function (): void {
		$dir = tmpdir();
		guideline($dir, 'data', 'database-access', 'decided', ['**/*.php']);
		guideline($dir, 'ui', 'forms', 'proposed');
		guideline($dir, 'data', 'object-model', 'legacy-allowed');
		same(['database-access', 'object-model'], array_column(Guidelines::forAgents($dir), 'topic'));
	},
	'install writes all agent files and is idempotent' => function (): void {
		$project = tmpdir();
		guideline("{$project}/docs/guidelines", 'data', 'database-access', 'decided', ['**/*.php']);
		$installer = fn () => new Installer($project, '/opt/slingshot/bin/slingshot', '/usr/bin/php');
		$written = $installer()->install(Installer::AGENTS, "{$project}/htdocs", "{$project}/docs/guidelines");
		same(['slingshot.json', '.mcp.json', 'CLAUDE.md', '.vscode/mcp.json', '.github/copilot-instructions.md'], $written);
		$mcp = json_decode(file_get_contents("{$project}/.mcp.json"), true);
		same('/usr/bin/php', $mcp['mcpServers']['impresscms']['command']);
		same(['/opt/slingshot/bin/slingshot', 'mcp', '--config', "{$project}/slingshot.json"], $mcp['mcpServers']['impresscms']['args']);
		same('stdio', json_decode(file_get_contents("{$project}/.vscode/mcp.json"), true)['servers']['impresscms']['type']);
		same('htdocs', json_decode(file_get_contents("{$project}/slingshot.json"), true)['web_root']);
		check(str_contains(file_get_contents("{$project}/CLAUDE.md"), '[database-access](docs/guidelines/data/database-access.md) (applies to `**/*.php`): Rule for database-access.'));
		same([], $installer()->install(Installer::AGENTS, "{$project}/htdocs", "{$project}/docs/guidelines"), 'second run');
	},
	'install keeps the rest of existing files' => function (): void {
		$project = tmpdir();
		file_put_contents("{$project}/CLAUDE.md", "# My project\n\nOwn notes.\n");
		file_put_contents("{$project}/.mcp.json", json_encode(['mcpServers' => ['other' => ['command' => 'x']]]));
		$installer = new Installer($project, '/bin/slingshot', 'php');
		$installer->install(['claude'], null, null);
		$claude = file_get_contents("{$project}/CLAUDE.md");
		check(str_starts_with($claude, "# My project\n\nOwn notes.\n\n<!-- slingshot:start"));
		check(str_contains($claude, 'No `docs/guidelines/` folder was found.'));
		same(['other', 'impresscms'], array_keys(json_decode(file_get_contents("{$project}/.mcp.json"), true)['mcpServers']));
		check(!is_file("{$project}/.vscode/mcp.json"), 'copilot files only when asked');

		// A changed block is replaced in place, text after it stays.
		file_put_contents("{$project}/CLAUDE.md", str_replace('Own notes.', 'Own notes, edited.', $claude) . "\n## After\n");
		$installer->writeBlock("{$project}/CLAUDE.md", $installer->block([], "{$project}/docs/guidelines"));
		$claude = file_get_contents("{$project}/CLAUDE.md");
		same(1, substr_count($claude, 'slingshot:start'));
		check(str_contains($claude, 'No guideline topic has been decided yet.') && str_ends_with($claude, "## After\n") && str_contains($claude, 'edited'));
	},
	'invalid JSON is not overwritten' => function (): void {
		$project = tmpdir();
		file_put_contents("{$project}/.mcp.json", '{broken');
		throws(RuntimeException::class, fn () => (new Installer($project, 'b', 'php'))->install(['claude'], null, null), 'not valid JSON');
		same('{broken', file_get_contents("{$project}/.mcp.json"));
	},
];
