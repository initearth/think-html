# Changelog

## 1.0.0 - 2026-12-16

- Rebuilt the package against the ThinkPHP 8.1 third-party package standard.
- Added `makeIndex()`, `makeList()`, `makeDetail()` and `makeCustom()` APIs.
- Moved package defaults to `src/config.php` with `extra.think.config` publishing.
- Added `contract`, `exception`, `facade` layers and PSR-3 debug logging.
- Replaced the standalone verification script with PHPUnit core and integration suites.
