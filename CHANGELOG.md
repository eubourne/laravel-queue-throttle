# Changelog

## v1.2.0

### Added
* Laravel 13 compatibility, verified with PHP 8.6. The minimum PHP version remains 8.3.
* Integration tests for shared rate limits, queue workers, and the throttle commands. Run them with `composer test`.

### Fixed
* Report the connection, queue, and retry delay in the `LimitExceeded` event.
* Apply Laravel worker scope resets for peak memory and optional sticky database connections.
* Declare nullable parameters explicitly for compatibility with newer PHP versions.

## v1.1.0

* **Added Laravel 12 Support**

## v1.0.2

### Fixed
* Rate limits are now respected when using queue workers without the --once option.

### Improved
* Added logging of queue names for test jobs created by the `queue:fill` command for better debugging.

### Changed
* Throttle group definitions in config.queue.throttle now support comma-separated queue names, aligning with Laravel's standard conventions.

---
## v1.0.1

### Fixed
* Correctly handle empty/absent `throttle` value in the `config/queue.php` configuration file.

---
## v1.0.0

Initial commit.
