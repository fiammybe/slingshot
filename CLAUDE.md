# Slingshot repository

- PHP 8.3+, `declare(strict_types=1)`, tabs for indentation, no runtime dependencies (the package is installed into an ImpressCMS site's vendor folder next to the core's own packages).
- `src/` is loaded by `src/bootstrap.php` (PSR-4, `Slingshot\`). `worker/worker.php` runs inside a booted ImpressCMS site, one process per tool call: keep everything it prints off STDOUT except the single JSON response.
- Every MCP tool is read-only. A tool that could change data needs a design decision first.
- Run `php tests/run.php` before committing; with `SLINGSHOT_TEST_WEB_ROOT=<htdocs of a local site>` it also runs the integration tests.
