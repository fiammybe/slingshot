<?php
declare(strict_types=1);

use Slingshot\Config;
use Slingshot\Site;
use Slingshot\SiteException;

function fakeSite(string $url, bool $installed = true): string
{
	$root = tmpdir();
	mkdir("{$root}/libraries");
	$body = $installed
		? "<?php\nif (!defined('XOOPS_MAINFILE_INCLUDED')) {\n define('XOOPS_MAINFILE_INCLUDED', 1);\n define( 'XOOPS_ROOT_PATH', '{$root}' );\n define( 'XOOPS_TRUST_PATH', '/srv/trust' );\n define( 'XOOPS_URL', '{$url}' );\n}\n"
		: "<?php\nif(! defined('XOOPS_INSTALL')){ header('Location: install/index.php'); exit(); }\n";
	file_put_contents("{$root}/mainfile.php", $body);
	return $root;
}

return [
	'reads url and trust path from mainfile.php' => function (): void {
		$site = Site::fromWebRoot(fakeSite('http://127.0.0.1:8080/'));
		same('http://127.0.0.1:8080', $site->url);
		same('/srv/trust', $site->trustPath);
	},
	'refuses a site that is not installed' => fn () => throws(SiteException::class, fn () => Site::fromWebRoot(fakeSite('', false)), 'not from an installed site'),
	'refuses a missing web root' => fn () => throws(SiteException::class, fn () => Site::fromWebRoot(null), 'No ImpressCMS web root'),
	'local hosts' => function (): void {
		foreach (['http://localhost', 'http://127.0.0.1:8080', 'http://[::1]:8000', 'https://mysite.test', 'http://shop.ddev.site', 'http://a.localhost'] as $url) {
			check(Site::fromWebRoot(fakeSite($url))->isLocal(), $url);
		}
		$remote = Site::fromWebRoot(fakeSite('https://www.impresscms.org'));
		check(!$remote->isLocal());
		check($remote->isLocal(['www.impresscms.org']));
		throws(SiteException::class, fn () => $remote->assertLocal(), 'not a local development host');
	},
	'config detects htdocs and resolves relative paths' => function (): void {
		$project = tmpdir();
		$root = fakeSite('http://localhost');
		rename($root, "{$project}/htdocs");
		$config = Config::fromArray([], $project);
		same(realpath("{$project}/htdocs"), $config->webRoot);
		$config = Config::fromArray(['web_root' => 'htdocs', 'log_files' => ['logs/php.log', '/var/log/x.log'], 'profile' => ['as_groups' => ['2']]], $project);
		same("{$project}/htdocs", $config->webRoot);
		same(["{$project}/logs/php.log", '/var/log/x.log'], $config->logFiles);
		same([2], $config->asGroups);
	},
	'config is found in a parent folder' => function (): void {
		$project = tmpdir();
		file_put_contents("{$project}/slingshot.json", '{"web_root":"htdocs"}');
		mkdir("{$project}/modules/foo", 0777, true);
		same(realpath($project) . '/slingshot.json', Config::find("{$project}/modules/foo"));
	},
];
