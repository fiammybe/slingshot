<?php
declare(strict_types=1);

namespace Slingshot\Worker;

/**
 * Boots an installed ImpressCMS site inside the worker process.
 *
 * STDOUT belongs to the worker's JSON response, so everything the core prints is moved to
 * STDERR. Cores with headless support (OpenSpec change add-headless-boot) do most of this
 * themselves when ICMS_HEADLESS is defined; for older cores the same effect is reached here.
 */
final class Boot
{
	private static bool $booted = false;

	public static function boot(string $webRoot): void
	{
		$mainfile = rtrim($webRoot, '/\\') . '/mainfile.php';
		$site = \Slingshot\Site::fromWebRoot($webRoot);
		$url = parse_url($site->url);
		$base = rtrim($url['path'] ?? '', '/');

		ini_set('display_errors', 'stderr');
		ini_set('log_errors', '0');
		if (!defined('ICMS_HEADLESS')) {
			define('ICMS_HEADLESS', true);
		}

		// A local GET request. GET also makes the legacy database layer refuse unforced writes.
		$_SERVER += [
			'HTTP_HOST' => $url['host'] . (isset($url['port']) ? ':' . $url['port'] : ''),
			'SERVER_NAME' => $url['host'],
			'SERVER_PORT' => (string) ($url['port'] ?? (($url['scheme'] ?? 'http') === 'https' ? 443 : 80)),
			'REQUEST_METHOD' => 'GET',
			'QUERY_STRING' => '',
			'REQUEST_URI' => $base . '/slingshot',
			'SCRIPT_NAME' => $base . '/slingshot',
			'PHP_SELF' => $base . '/slingshot',
			'REMOTE_ADDR' => '127.0.0.1',
			'HTTPS' => ($url['scheme'] ?? 'http') === 'https' ? 'on' : '',
		];
		$_GET = $_POST = $_COOKIE = $_REQUEST = [];

		register_shutdown_function(static function (): void {
			if (!self::$booted) {
				while (ob_get_level() > 0) {
					ob_end_flush();
				}
				Response::fail('The site did not boot. Its output is below; check the database and the trust path.', 3);
			}
		});
		ob_start(self::toStderr(...));

		$cwd = getcwd();
		chdir(dirname($mainfile));
		require $mainfile;
		if ($cwd !== false) {
			chdir($cwd);
		}
		while (ob_get_level() > 0) {
			ob_end_flush(); // the core's own buffers first, then ours: all of it ends up on STDERR
		}
		self::$booted = true;

		// No session for a headless process: drop it without writing a session row.
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_abort();
		}
		$_SESSION = [];
		self::setUser(null);

		// Anything printed while a tool runs goes to STDERR as well.
		ob_start(self::toStderr(...));
	}

	/** Sets the acting user everywhere the core and legacy code look for it. */
	public static function setUser(?object $user): void
	{
		if (method_exists('icms', 'setUser')) {
			\icms::setUser($user);
			return;
		}
		\icms::$user = $user;
		$GLOBALS['icmsUser'] = $GLOBALS['xoopsUser'] = $user ?: '';
		// User::isAdmin() caches per module, not per user, on older cores: never trust it here.
		$GLOBALS['icmsUserIsAdmin'] = $GLOBALS['xoopsUserIsAdmin'] = false;
	}

	private static function toStderr(string $buffer): string
	{
		$text = trim(html_entity_decode(strip_tags(str_replace(['<br />', '<br/>', '<br>'], "\n", $buffer))));
		if ($text !== '') {
			fwrite(STDERR, $text . "\n");
		}
		return '';
	}
}
