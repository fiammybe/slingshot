<?php
declare(strict_types=1);

namespace Slingshot\Tools;

/** A tool failure that is reported to the agent as a tool result with isError. */
final class ToolError extends \RuntimeException
{
}
