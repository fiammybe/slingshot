<?php
declare(strict_types=1);

namespace Slingshot\Tools;

final class ReadLogEntries extends LogTool
{
	public function name(): string
	{
		return 'read_log_entries';
	}

	public function definition(): array
	{
		return [
			'name' => $this->name(),
			'title' => 'Read log entries',
			'description' => 'Returns the newest entries from the site\'s PHP error log, dev-server log and event log. Multi-line entries (stack traces) are kept together. Works even when the site does not boot.',
			'inputSchema' => $this->schema([
				'entries' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Number of entries, newest first. Default 20.'],
				'min_level' => ['type' => 'string', 'enum' => ['info', 'notice', 'warning', 'error'], 'description' => 'Lowest level to include. Default notice.'],
			]),
			'annotations' => self::annotations(),
		];
	}

	public function call(array $arguments): array
	{
		$sources = $this->logs->sources();
		if ($sources === []) {
			throw $this->noSources();
		}
		$limit = min(200, max(1, (int) ($arguments['entries'] ?? 20)));
		$min = Logs::rank((string) ($arguments['min_level'] ?? 'notice'));
		$all = [];
		foreach ($sources as $file) {
			foreach ($this->logs->entries($file) as $i => $entry) {
				if (Logs::rank($entry['level']) >= $min) {
					$all[] = ['source' => $file, 'order' => $i] + $entry;
				}
			}
		}
		// Per file the order is reliable; across files, take the newest of each file in turn.
		usort($all, static fn (array $a, array $b): int => $b['order'] <=> $a['order']);
		$entries = array_map(static function (array $e): array {
			unset($e['order']);
			return $e;
		}, array_slice($all, 0, $limit));

		return ['sources' => $sources, 'entries' => $entries];
	}
}
