<?php
declare(strict_types=1);

namespace Slingshot\Worker;

use Slingshot\Tools\ToolError;

/**
 * A separate PDO connection with the site's credentials, used only for reading:
 * every statement runs inside a READ ONLY transaction that is rolled back.
 */
final class Database
{
	private ?\PDO $pdo = null;

	public function prefix(): string
	{
		return (string) XOOPS_DB_PREFIX;
	}

	public function name(): string
	{
		return (string) XOOPS_DB_NAME;
	}

	public function pdo(): \PDO
	{
		if ($this->pdo === null) {
			if (!extension_loaded('pdo_mysql')) {
				throw new ToolError('The PHP extension pdo_mysql is not loaded.');
			}
			$dsn = 'mysql:host=' . XOOPS_DB_HOST . ';dbname=' . XOOPS_DB_NAME . ';charset=utf8mb4';
			$this->pdo = new \PDO($dsn, (string) XOOPS_DB_USER, (string) XOOPS_DB_PASS, [
				\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
				\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
				\PDO::ATTR_EMULATE_PREPARES => false,
			]);
		}
		return $this->pdo;
	}

	/**
	 * Runs a callback inside a READ ONLY transaction and always rolls back.
	 *
	 * @template T
	 * @param callable(\PDO): T $callback
	 * @return T
	 */
	public function readOnly(callable $callback): mixed
	{
		$pdo = $this->pdo();
		$pdo->exec('SET SESSION TRANSACTION READ ONLY');
		$pdo->exec('START TRANSACTION READ ONLY');
		try {
			return $callback($pdo);
		} catch (\PDOException $e) {
			throw new ToolError('Database error: ' . $e->getMessage());
		} finally {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			} else {
				$pdo->exec('ROLLBACK');
			}
		}
	}

	public function serverVersion(): string
	{
		return (string) $this->pdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
	}
}
