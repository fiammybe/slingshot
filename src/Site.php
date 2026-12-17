<?php
declare(strict_types=1);

namespace Slingshot;

/**
 * What can be read about a site without booting it: the values in its mainfile.php.
 */
final class Site
{
	private const LOCAL_SUFFIXES = ['.localhost', '.test', '.local', '.internal', '.ddev.site', '.lndo.site'];
	private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

	private function __construct(
		public readonly string $webRoot,
		public readonly string $url,
		public readonly ?string $trustPath,
	) {
	}

	public static function fromWebRoot(?string $webRoot): self
	{
		if ($webRoot === null) {
			throw new SiteException('No ImpressCMS web root found. Run Slingshot from the project folder, or set "web_root" in slingshot.json.');
		}
		$mainfile = rtrim($webRoot, '/\\') . '/mainfile.php';
		if (!is_file($mainfile)) {
			throw new SiteException("No mainfile.php in {$webRoot}.");
		}
		$src = (string) file_get_contents($mainfile);
		$url = self::constant($src, 'XOOPS_URL');
		if (strpos($src, 'XOOPS_MAINFILE_INCLUDED') === false || $url === null || $url === '') {
			throw new SiteException("{$mainfile} is not from an installed site. Run the web installer first.");
		}
		return new self(realpath($webRoot) ?: $webRoot, rtrim($url, '/'), self::constant($src, 'XOOPS_TRUST_PATH'));
	}

	public function host(): string
	{
		return strtolower((string) parse_url($this->url, PHP_URL_HOST));
	}

	/** @param list<string> $extraHosts */
	public function isLocal(array $extraHosts = []): bool
	{
		$host = $this->host();
		if (in_array($host, self::LOCAL_HOSTS, true) || in_array($host, array_map('strtolower', $extraHosts), true)) {
			return true;
		}
		foreach (self::LOCAL_SUFFIXES as $suffix) {
			if (str_ends_with($host, $suffix)) {
				return true;
			}
		}
		return false;
	}

	/** @param list<string> $extraHosts */
	public function assertLocal(array $extraHosts = []): void
	{
		if (!$this->isLocal($extraHosts)) {
			throw new SiteException(sprintf(
				'The site URL %s is not a local development host. Slingshot only works against local sites; add the host to "allowed_hosts" in slingshot.json if it is one.',
				$this->url,
			));
		}
	}

	private static function constant(string $src, string $name): ?string
	{
		if (preg_match('/define\(\s*([\'"])' . preg_quote($name, '/') . '\1\s*,\s*([\'"])(.*?)\2\s*\)/', $src, $m) === 1) {
			return $m[3];
		}
		return null;
	}
}
