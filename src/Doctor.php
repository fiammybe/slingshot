<?php
declare(strict_types=1);

namespace Slingshot;

use Slingshot\Tools\Logs;
use Slingshot\Tools\ToolError;
use Slingshot\Worker\Client;

/** `slingshot doctor`: checks the setup step by step and says how to fix what fails. */
final class Doctor
{
	private int $failures = 0;

	public function __construct(private readonly Config $config)
	{
	}

	/** @param resource $out */
	public function run($out): int
	{
		$this->check($out, 'PHP ' . PHP_VERSION, PHP_VERSION_ID >= 80300, 'Slingshot needs PHP 8.3 or newer.');
		$this->check($out, 'Config: ' . ($this->config->file ?? 'none, using defaults'), true, '');
		$this->check($out, 'Web root: ' . ($this->config->webRoot ?? 'not found'), $this->config->webRoot !== null, 'Run from the project folder or set "web_root" in slingshot.json.');

		$site = null;
		if ($this->config->webRoot !== null) {
			try {
				$site = Site::fromWebRoot($this->config->webRoot);
				$this->check($out, "Installed site at {$site->url}", true, '');
				$this->check($out, "Local host: {$site->host()}", $site->isLocal($this->config->allowedHosts), 'Slingshot only works against local sites. Add the host to "allowed_hosts" if it is a local one.');
			} catch (SiteException $e) {
				$this->check($out, 'Installed site', false, $e->getMessage());
			}
		}
		$this->check($out, 'Extension pdo_mysql', extension_loaded('pdo_mysql'), 'Install or enable pdo_mysql for ' . $this->config->php . '.');

		if ($site !== null && $site->isLocal($this->config->allowedHosts)) {
			try {
				$started = microtime(true);
				$info = (new Client($this->config))->run('application_info', []);
				$ms = (int) round((microtime(true) - $started) * 1000);
				$this->check($out, sprintf('Boot and database: %s, %d modules, %d ms', $info['impresscms']['version'] ?? '?', count($info['modules'] ?? []), $ms), true, '');
				if (empty($info['impresscms']['headless_support'])) {
					fwrite($out, "  note  The core has no headless mode yet (OpenSpec change add-headless-boot); Slingshot uses its own workarounds.\n");
				}
			} catch (ToolError $e) {
				$this->check($out, 'Boot and database', false, $e->getMessage());
			}
		}

		$sources = (new Logs($this->config->logFiles))->sources();
		$this->check($out, 'Log files: ' . ($sources === [] ? 'none' : implode(', ', $sources)), true, '');
		if ($sources === []) {
			fwrite($out, "  note  Add your PHP error log or dev-server log to \"log_files\" in slingshot.json, so last_error can find errors.\n");
		}

		fwrite($out, $this->failures === 0 ? "\nAll checks passed.\n" : "\n{$this->failures} check(s) failed.\n");
		return $this->failures === 0 ? 0 : 1;
	}

	/** @param resource $out */
	private function check($out, string $label, bool $ok, string $fix): void
	{
		fwrite($out, ($ok ? '  ok    ' : '  FAIL  ') . $label . "\n");
		if (!$ok) {
			$this->failures++;
			fwrite($out, '        ' . $fix . "\n");
		}
	}
}
