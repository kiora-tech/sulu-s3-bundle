# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-07-31

First tagged release. Everything below describes the state of the bundle as
published, and how it differs from the untagged `dev-main` some applications
may already be running.

### Added

- S3 storage for Sulu media on backends that do not implement ACL operations,
  such as Garage or MinIO without ACL:
  - `GarageS3Adapter`, which never calls `GetObjectAcl` or `PutObjectAcl`;
  - `NoAclVisibilityConverter`, which reports a fixed visibility;
  - an ACL-stripping middleware on the S3 client, so no `x-amz-acl` or
    `x-amz-grant-*` header is ever sent.
- `StreamingFlysystemStorage`, serving media through PHP instead of redirecting
  to a public URL, with a local cache:
  - downloads go to a unique part file and are renamed into place, so an
    interrupted or concurrent download cannot serve a truncated file;
  - removing or moving a media drops its cached copy immediately, instead of
    serving a stale file until the TTL expires;
  - cache directory and files default to `0o700`/`0o600`, since the cache holds
    copies of possibly private media.
- `S3ClientFactory`, which validates the endpoint and credentials when the
  client is built rather than failing later with an opaque AWS SDK error, and
  applies connection timeouts and retries so an unreachable endpoint cannot hang
  a web request indefinitely.
- `sulu:s3:cleanup-cache`, with `--dry-run` and `--ttl` options, reporting the
  reclaimed disk space.
- Automatic switch between S3 and local storage based on the environment, with a
  local fallback that never overwrites an adapter the application defined
  itself.
- Configuration options: `enabled`, `environments`, `adapter_service`,
  `s3.*` (including `default_visibility`, `strip_acl`, `connect_timeout`,
  `timeout`, `max_retries`), `streaming.*` (including `dir_permissions` and
  `file_permissions`) and `fallback.*`. Required values are validated, and a
  configuration that would leave no storage at all is rejected.
- Dedicated exceptions (`SuluS3ExceptionInterface`,
  `InvalidConfigurationException`, `UnableToCacheFile`) and PSR-3 logging on its
  own `sulu_s3` Monolog channel.

### Fixed since `dev-main`

- ACL headers were still sent. `NoAclVisibilityConverter` returned an empty ACL
  string, which the AWS SDK serialises into an empty `x-amz-acl` header instead
  of omitting it -- exactly what an ACL-less backend rejects.
- `setVisibility()` still issued `PutObjectAcl`, the endpoint Garage answers with
  a 501, and Sulu calls it on upload.
- Cache writes were not atomic, so an interrupted or concurrent download could
  leave a truncated file that was then served to visitors.
- A media removed or moved through Sulu kept being served from the local cache
  until its TTL expired.
- The compiler pass overwrote the Flysystem adapter service without checking it
  existed. With a `sulu_media.storage.flysystem_service` other than the default,
  that silently sent production media to the local disk. It now fails with an
  actionable message, and runs before Sulu's `FlysystemCompilerPass`, which
  inspects the same definition -- the ordering used to be incidental.
- Read failures surfaced as raw Flysystem exceptions and left partial files
  behind.

### Changed since `dev-main`

- `StreamingFlysystemStorage::cleanupCache()` returns
  `array{files: int, bytes: int}` instead of an `int`. Use `['files']` for the
  previous value.
- `GarageS3Adapter::__construct()` takes a `VisibilityConverter` instead of a
  `NoAclVisibilityConverter`, and exposes its parent's mime type detector,
  default options and stream-reads flag.
- The local fallback adapter is only registered when no adapter is defined, so an
  application's own Flysystem configuration is no longer overwritten in
  development.
- The cache directory is created on first use instead of at service construction.
- `psr/log`, `symfony/console`, `symfony/http-kernel` and `symfony/yaml` became
  explicit dependencies; they were used but only pulled in transitively.
- `league/flysystem-aws-s3-v3` requires `^3.5`: the adapter constructor argument
  used to filter the forwarded options does not exist before that.
- Supported dependency ranges cover Symfony 7.1 to 8, PHPUnit 11 and 12, and
  PHPStan 2.

### Development

- 100 tests, including one that compiles a real container.
- GitHub Actions CI: PHP 8.3/8.4/8.5, lowest and highest dependencies, PHPStan
  level 9 on `src` and `tests`, php-cs-fixer and `composer audit`.

[1.0.0]: https://github.com/kiora-tech/sulu-s3-bundle/releases/tag/1.0.0
