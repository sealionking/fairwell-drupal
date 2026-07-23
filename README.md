# Drupal Site Toolkit

Small, focused utility modules for running a Drupal site in production,
extracted from a production Drupal 11 stack.

Developed by DiVo Gen²AI, extracted from a production Drupal 11 AI stack
(2026), MIT.

## Modules

All modules live under `modules/`.

| Module | Description |
|---|---|
| `slow_query_monitor` | Logs SQL queries slower than 200 ms to Watchdog via a database query event subscriber — a lightweight canary for performance regressions. |
| `divo_module_guard` | Prevents accidental uninstallation of critical modules (JSON:API, Simple OAuth, Key, AI, …) by adding an uninstall validator and a warning on the uninstall form. The protected list can be overridden with the `DIVO_PROTECTED_MODULES` environment variable (comma-separated). |
| `book_nav` | Provides a "Book Navigation" block listing sibling pages of the current Book node, with path-alias-aware links. |

## Requirements

- Drupal ^10 or ^11 (see each module's `.info.yml`)
- `book_nav` additionally requires the core `book` module

## Installation

```bash
cp -r modules/slow_query_monitor /path/to/drupal/web/modules/custom/
drush en slow_query_monitor
```

## Naming

The `divo_` machine-name prefix comes from the internal platform where these
modules were developed; it is kept for configuration compatibility.

## License

MIT (see `LICENSE`).

---

## 中文说明

三个生产环境实用小模块：慢查询监控（>200ms 记录到 Watchdog）、
模块卸载保护（防止误卸关键模块，可用环境变量自定义保护清单）、
以及 Book 章节导航块。
