<?php
/**
 * A tiny test runner, so Slingshot keeps zero dependencies. Each tests/*Test.php file
 * returns an array of named closures; a closure fails by throwing.
 * Integration tests run when SLINGSHOT_TEST_WEB_ROOT points to an installed local site.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

function check(bool $condition, string $message = 'assertion failed'): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function same(mixed $expected, mixed $actual, string $message = ''): void
{
	if ($expected !== $actual) {
		throw new RuntimeException(trim($message . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
	}
}

function throws(string $class, callable $fn, string $contains = ''): void
{
	try {
		$fn();
	} catch (Throwable $e) {
		check($e instanceof $class, 'expected ' . $class . ', got ' . $e::class . ': ' . $e->getMessage());
		check($contains === '' || str_contains($e->getMessage(), $contains), "message '{$e->getMessage()}' does not contain '{$contains}'");
		return;
	}
	throw new RuntimeException("expected {$class}, nothing thrown");
}

function tmpdir(): string
{
	$dir = sys_get_temp_dir() . '/slingshot-test-' . bin2hex(random_bytes(4));
	mkdir($dir, 0777, true);
	return $dir;
}

$failed = $passed = $skipped = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
	$tests = require $file;
	foreach ($tests as $name => $test) {
		try {
			$result = $test();
			if ($result === 'skip') {
				$skipped++;
				echo "  skip  " . basename($file, '.php') . " › {$name}\n";
				continue;
			}
			$passed++;
			echo "  ok    " . basename($file, '.php') . " › {$name}\n";
		} catch (Throwable $e) {
			$failed++;
			echo "  FAIL  " . basename($file, '.php') . " › {$name}\n        " . $e->getMessage() . "\n";
		}
	}
}
echo "\n{$passed} passed, {$failed} failed, {$skipped} skipped\n";
exit($failed === 0 ? 0 : 1);
