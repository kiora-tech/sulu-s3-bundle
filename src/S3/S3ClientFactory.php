<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\S3;

use Aws\CommandInterface;
use Aws\Middleware;
use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;

/**
 * Builds the S3 client used by the bundle.
 *
 * Centralising the construction here (instead of inlining it in a compiler
 * pass) buys three things:
 *
 * - configuration is validated when the client is built, with an actionable
 *   message, rather than failing later with an opaque AWS SDK error;
 * - connection timeouts and retries are applied, so a slow or unreachable
 *   endpoint cannot hang a web request indefinitely;
 * - the ACL parameter can be stripped from every outgoing command, which is
 *   what actually makes Garage-style backends work.
 */
final class S3ClientFactory
{
    /**
     * Name under which the ACL-stripping middleware is registered.
     */
    public const ACL_MIDDLEWARE_NAME = 'sulu_s3.strip_acl';

    /**
     * Command parameters a backend without ACL support rejects.
     */
    public const ACL_PARAMETERS = [
        'ACL',
        'GrantFullControl',
        'GrantRead',
        'GrantReadACP',
        'GrantWriteACP',
    ];

    /**
     * @param array{
     *     endpoint: string,
     *     region: string,
     *     access_key: string,
     *     secret_key: string,
     *     use_path_style_endpoint?: bool,
     *     version?: string,
     *     connect_timeout?: float|int,
     *     timeout?: float|int,
     *     max_retries?: int,
     *     strip_acl?: bool,
     * } $config
     */
    public static function create(array $config): S3Client
    {
        $endpoint = self::requireNonEmpty($config, 'endpoint', 's3.endpoint');
        $region = self::requireNonEmpty($config, 'region', 's3.region');
        $accessKey = self::requireNonEmpty($config, 'access_key', 's3.access_key');
        $secretKey = self::requireNonEmpty($config, 'secret_key', 's3.secret_key');

        $client = new S3Client([
            'version' => $config['version'] ?? 'latest',
            'region' => $region,
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => $config['use_path_style_endpoint'] ?? true,
            'credentials' => [
                'key' => $accessKey,
                'secret' => $secretKey,
            ],
            'retries' => max(0, (int) ($config['max_retries'] ?? 3)),
            'http' => [
                'connect_timeout' => (float) ($config['connect_timeout'] ?? 5.0),
                'timeout' => (float) ($config['timeout'] ?? 30.0),
            ],
        ]);

        if ($config['strip_acl'] ?? true) {
            self::appendAclStrippingMiddleware($client);
        }

        return $client;
    }

    /**
     * Remove every ACL parameter from the commands sent to the backend.
     *
     * Flysystem always forwards an ACL value derived from the visibility
     * converter. A no-ACL converter can only return an empty string, and the
     * AWS SDK serialises an empty string into an empty "x-amz-acl" header
     * rather than omitting it -- which S3 implementations without ACL support
     * reject. Dropping the parameters entirely is the only way to make sure the
     * headers are never sent.
     *
     * This is the authoritative filter: it sits on the client, so it applies
     * whichever adapter builds the command and whichever version of
     * flysystem-aws-s3-v3 is installed.
     */
    public static function appendAclStrippingMiddleware(S3Client $client): void
    {
        $client->getHandlerList()->appendInit(
            Middleware::mapCommand(static function (CommandInterface $command): CommandInterface {
                foreach (self::ACL_PARAMETERS as $parameter) {
                    unset($command[$parameter]);
                }

                return $command;
            }),
            self::ACL_MIDDLEWARE_NAME,
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function requireNonEmpty(array $config, string $key, string $optionPath): string
    {
        $value = $config[$key] ?? null;

        if (!\is_string($value) || trim($value) === '') {
            throw InvalidConfigurationException::missingValue($optionPath);
        }

        return $value;
    }
}
