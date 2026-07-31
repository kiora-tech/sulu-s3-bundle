# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- **ACL headers are no longer sent at all.** `NoAclVisibilityConverter` returned
  an empty ACL string, which the AWS SDK serialises into an empty `x-amz-acl`
  header instead of omitting it. A middleware now removes the ACL and grant
  parameters from every outgoing command, and `GarageS3Adapter` also filters
  them out of its forwarded options. The middleware sits on the client, so the
  guarantee holds whichever version of `flysystem-aws-s3-v3` is installed.
- **`setVisibility()` no longer issues `PutObjectAcl`.** The inherited
  implementation called an endpoint Garage answers with a 501, which could break
  media uploads.
- **Cache writes are now atomic.** Files are downloaded to a unique part file and
  renamed into place, so an interrupted or concurrent download can no longer
  leave a truncated file that would be served to visitors.
- **Removing or moving a media invalidates its cached copy.** A deleted file used
  to keep being served from the local cache until its TTL expired.
- Read failures from the remote storage are wrapped in `UnableToCacheFile`
  instead of surfacing as raw Flysystem exceptions, and no longer leave a
  partial file behind.
- The compiler pass now fails with an actionable message when the Flysystem
  adapter service it replaces does not exist, instead of silently registering an
  adapter nobody consumes -- which sent production media to the local disk.
- The adapter pass runs before Sulu's `FlysystemCompilerPass`, which inspects the
  adapter definition; the previous default priority made the ordering incidental.

### Added

- `sulu:s3:cleanup-cache` gained a `--ttl` option and now reports the reclaimed
  disk space. It no longer breaks the container when SuluMediaBundle is absent.
- Connection tuning: `s3.connect_timeout`, `s3.timeout` and `s3.max_retries`, so
  an unreachable endpoint cannot hang a web request indefinitely.
- `s3.default_visibility` and `s3.strip_acl` options.
- `adapter_service` option, for applications that changed
  `sulu_media.storage.flysystem_service`.
- `streaming.dir_permissions` and `streaming.file_permissions`, defaulting to
  `0o700`/`0o600` so cached copies of private media are not world-readable.
- PSR-3 logging on the storage, on its own `sulu_s3` Monolog channel.
- Dedicated exceptions (`SuluS3ExceptionInterface`, `InvalidConfigurationException`,
  `UnableToCacheFile`).
- `S3ClientFactory`, which validates the credentials and endpoint when the client
  is built rather than failing later with an opaque AWS SDK error.
- Configuration validation: required options can no longer be blanked out, and a
  configuration that would leave no storage at all is rejected.
- GitHub Actions CI (PHP 8.3/8.4/8.5, lowest and highest dependencies, PHPStan
  level 9 on `src` and `tests`, php-cs-fixer, `composer audit`), plus a Makefile.

### Changed

- **BC break** -- `StreamingFlysystemStorage::cleanupCache()` returns
  `array{files: int, bytes: int}` instead of an `int`. Use `['files']` for the
  previous value.
- **BC break** -- `GarageS3Adapter::__construct()` takes a `VisibilityConverter`
  instead of a `NoAclVisibilityConverter`, and accepts the mime type detector,
  default options and stream-reads flag of its parent.
- The local fallback adapter is only registered when no adapter is defined, so an
  application's own Flysystem configuration is no longer overwritten in
  development.
- The cache directory is created on first use instead of at service construction.
- Supported dependency ranges widened to Symfony 8, PHPUnit 12 and PHPStan 2.
- `psr/log`, `symfony/console`, `symfony/http-kernel` and `symfony/yaml` are now
  explicit dependencies; they were used but only pulled in transitively.
- `league/flysystem-aws-s3-v3` is required in `^3.5`: the adapter constructor
  argument used to filter the forwarded options does not exist before that.
- Documentation: the install command referenced a package name that does not
  exist (`kioroeya/sulu-s3-bundle`), and the cache cleanup section recommended a
  `find -delete` cron over the shipped command.

## [1.0.0]

Initial release.
