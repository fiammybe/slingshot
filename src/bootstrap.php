<?php
declare(strict_types=1);

// Slingshot has no runtime dependencies, so it does not need Composer's autoloader.
// Loading its own classes directly also works when it runs from the site's trust path.
spl_autoload_register(static function (string $class): void {
	if (str_starts_with($class, 'Slingshot\\')) {
		$file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 10)) . '.php';
		if (is_file($file)) {
			require $file;
		}
	}
});
