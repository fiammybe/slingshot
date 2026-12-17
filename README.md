# ImpressCMS Slingshot

Slingshot gives AI coding agents (Claude Code and GitHub Copilot) a working knowledge of a **local ImpressCMS development site**: a local MCP server with read-only tools, and agent instructions that point to the core team's coding guidelines. It is the ImpressCMS counterpart of [Laravel Boost](https://github.com/laravel/boost).

Status: MVP, version 0.1.0-dev. Requires PHP 8.3 or newer. The ImpressCMS core itself still runs on PHP 7.4; Slingshot is only added to a development site.

## Tools

| Tool | What it does | Boots the site |
|---|---|---|
| `application_info` | ImpressCMS and PHP version, site URL and paths, debug mode, database server and table prefix, installed modules. With `as_user`/`as_groups`: per module whether that user may read and administer it. | yes |
| `database_schema` | Tables and columns; with `table`, column types, defaults and indexes. | yes |
| `database_query` | One read-only statement (`SELECT`, `SHOW`, `DESCRIBE`, `EXPLAIN`, `WITH … SELECT`) in a `READ ONLY` transaction. `{prefix}` stands for the table prefix. | yes |
| `get_absolute_url` | The full URL of a path or module page on the site. | no |
| `read_log_entries` | Newest entries of the PHP error log, dev-server log and event log, with stack traces kept together. | no |
| `last_error` | The most recent error in those logs. | no |

Every tool is read-only. Tools that need the site run in a fresh PHP process per call (about 40 ms), so caches and globals never leak between calls or users. The log tools work without booting, so they still answer when the site is broken.

**Acting user.** By default a tool acts without a user and applies no permission checks (the developer's view). `as_user` (uid or login name) or `as_groups` (group ids) make it act as that user or visitor. A default can be set in `slingshot.json` under `profile`.

**Local only.** Slingshot refuses sites whose `XOOPS_URL` host is not local (`localhost`, `127.0.0.1`, `::1`, `*.localhost`, `*.test`, `*.local`, `*.internal`, `*.ddev.site`, `*.lndo.site`). Add other development hosts to `allowed_hosts`.

## Install on a development site

On an installed site, `htdocs/composer.json` already sends Composer packages to the trust path. Because the core pins its platform to PHP 7.4, lift the pin locally and add Slingshot as a dev dependency. **Do not commit these changes** to `composer.json` or `composer.lock`.

```bash
cd htdocs
composer config platform.php 8.3.0
composer config repositories.slingshot vcs https://github.com/fiammybe/slingshot
composer require --dev --no-update impresscms/slingshot:dev-main
composer update impresscms/slingshot --with-dependencies
```

Then, from the project folder (the folder that contains `htdocs/`, or your module's repository):

```bash
php <trust path>/vendor/bin/slingshot install            # both agents
php <trust path>/vendor/bin/slingshot install --agents=claude
php <trust path>/vendor/bin/slingshot doctor
```

A plain clone works too: `git clone https://github.com/fiammybe/slingshot ~/slingshot` and run `php ~/slingshot/bin/slingshot install`. Slingshot has no runtime dependencies.

`install` writes:

| File | For |
|---|---|
| `slingshot.json` | Slingshot's settings (web root, log files, allowed hosts, default profile) |
| `.mcp.json` | Claude Code: the `impresscms` MCP server |
| `.vscode/mcp.json` | GitHub Copilot in VS Code: the `impresscms` MCP server |
| `CLAUDE.md`, `.github/copilot-instructions.md` | A block between `<!-- slingshot:start … -->` and `<!-- slingshot:end -->` with how to use the tools and an index of the coding guidelines |

Running `install` again only updates Slingshot's own entries and block; the rest of those files is kept. The first three files contain paths of your machine: keep them out of git.

## slingshot.json

```json
{
    "web_root": "htdocs",
    "php": "/usr/bin/php8.3",
    "log_files": ["/home/me/icms-local/site/php-server.log"],
    "allowed_hosts": ["mysite.dev.lan"],
    "profile": { "as_user": null, "as_groups": null },
    "timeout": 30
}
```

All fields are optional. Relative paths are relative to the file. Without `log_files`, Slingshot reads the core's event log (`ICMS_LOG_FILE`) and PHP's `error_log`, when set.

## Coding guidelines

The instruction block lists the topics in `docs/guidelines/` (format defined by the core's OpenSpec change `add-ai-guidelines`) whose status is `decided` or `legacy-allowed`, with their summary and scope. Topics with status `proposed` are drafts for people and are never given to agents.

## Commands

```
slingshot install [--agents=claude,copilot] [--web-root=DIR]
slingshot mcp [--config=FILE]       # started by the agent
slingshot doctor [--config=FILE]
slingshot tool NAME '{"arg": "value"}'
slingshot tools
```

## Development

```bash
php tests/run.php                                              # unit tests
SLINGSHOT_TEST_WEB_ROOT=/path/to/htdocs php tests/run.php      # plus integration tests against a local site
```

The core's headless boot (OpenSpec change `add-headless-boot` in the ImpressCMS repository) will replace the workarounds in `src/Worker/Boot.php`. Until a core has it, Slingshot redirects the core's output to STDERR itself, guards the exit status, aborts the session and sets the acting user's globals.

## Planned after the MVP

Docs search with SQLite FTS5, `guidelines:scan` (competing patterns and deprecations as a decision backlog), guideline snapshots for sites without a core checkout, a permission check tool, and more agents.
