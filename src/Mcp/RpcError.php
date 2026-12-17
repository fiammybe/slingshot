<?php
declare(strict_types=1);

namespace Slingshot\Mcp;

/** A JSON-RPC protocol error (bad method or parameters), as opposed to a failed tool. */
final class RpcError extends \RuntimeException
{
	public function __construct(int $code, string $message)
	{
		parent::__construct($message, $code);
	}
}
