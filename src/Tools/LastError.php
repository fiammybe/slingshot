<?php
declare(strict_types=1);

namespace Slingshot\Tools;

final class LastError extends LogTool
{
	public function name(): string
	{
		return 'last_error';
	}

	public function definition(): array
	{
		return [
			'name' => $this->name(),
			'title' => 'Last error',
			'description' => 'Returns the most recent error in the site\'s logs (PHP fatal errors, uncaught exceptions, error-level events), with its stack trace. Use it right after a page fails. Works even when the site does not boot.',
			'inputSchema' => $this->schema([
				'include_warnings' => ['type' => 'boolean', 'description' => 'Also count PHP warnings as errors. Default false.'],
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
		$min = Logs::rank(!empty($arguments['include_warnings']) ? 'warning' : 'error');
		$found = [];
		foreach ($sources as $file) {
			foreach (array_reverse($this->logs->entries($file)) as $entry) {
				if (Logs::rank($entry['level']) >= $min) {
					$found[] = ['source' => $file, 'modified' => filemtime($file)] + $entry;
					break;
				}
			}
		}
		if ($found === []) {
			return ['error' => null, 'sources' => $sources, 'note' => 'No error found in the logs.'];
		}
		usort($found, static fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);
		$error = $found[0];
		unset($error['modified']);
		return ['error' => $error, 'sources' => $sources];
	}
}
