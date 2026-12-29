<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\S3;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;
use KioraTech\SuluS3Bundle\S3\S3ClientFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(S3ClientFactory::class)]
final class S3ClientFactoryTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function requiredOptionProvider(): array
    {
        return [
            'endpoint' => ['endpoint', 's3.endpoint'],
            'region' => ['region', 's3.region'],
            'access key' => ['access_key', 's3.access_key'],
            'secret key' => ['secret_key', 's3.secret_key'],
        ];
    }

    #[Test]
    public function itBuildsAClientFromTheConfiguration(): void
    {
        $client = S3ClientFactory::create($this->config());

        self::assertSame('garage', $client->getRegion());
        self::assertSame('https://s3.example.com', (string) $client->getEndpoint());
    }

    #[Test]
    #[DataProvider('requiredOptionProvider')]
    public function itRejectsAnEmptyRequiredOption(string $key, string $optionPath): void
    {
        $config = $this->config();
        $config[$key] = '  ';

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($optionPath);

        /* @phpstan-ignore argument.type (a blanked-out option is exactly what is under test) */
        S3ClientFactory::create($config);
    }

    #[Test]
    public function itRejectsAMissingRequiredOption(): void
    {
        $config = $this->config();
        unset($config['bucket'], $config['endpoint']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('s3.endpoint');

        /* @phpstan-ignore argument.type (deliberately incomplete configuration) */
        S3ClientFactory::create($config);
    }

    #[Test]
    public function theAclStrippingMiddlewareIsInstalledByDefault(): void
    {
        $client = S3ClientFactory::create($this->config());

        self::assertStringContainsString(
            S3ClientFactory::ACL_MIDDLEWARE_NAME,
            (string) $client->getHandlerList(),
        );
    }

    #[Test]
    public function theAclStrippingMiddlewareCanBeDisabled(): void
    {
        $config = $this->config();
        $config['strip_acl'] = false;

        $client = S3ClientFactory::create($config);

        self::assertStringNotContainsString(
            S3ClientFactory::ACL_MIDDLEWARE_NAME,
            (string) $client->getHandlerList(),
        );
    }

    #[Test]
    public function theAclParameterIsRemovedFromOutgoingCommands(): void
    {
        $mock = new MockHandler();
        $mock->append(new Result([]));
        $client = $this->mockedClient($mock);
        S3ClientFactory::appendAclStrippingMiddleware($client);

        $client->putObject([
            'Bucket' => 'media',
            'Key' => 'photo.jpg',
            'Body' => 'content',
            'ACL' => 'public-read',
        ]);

        $command = $mock->getLastCommand();
        self::assertNotNull($command);
        self::assertArrayNotHasKey('ACL', $command->toArray());
    }

    #[Test]
    public function noAclHeaderReachesTheBackend(): void
    {
        $mock = new MockHandler();
        $mock->append(new Result([]));
        $client = $this->mockedClient($mock);
        S3ClientFactory::appendAclStrippingMiddleware($client);

        // An empty ACL is exactly what a no-ACL visibility converter produces;
        // without the middleware the SDK turns it into an empty x-amz-acl header.
        $client->execute($client->getCommand('PutObject', [
            'Bucket' => 'media',
            'Key' => 'photo.jpg',
            'Body' => 'content',
            'ACL' => '',
        ]));

        $request = $mock->getLastRequest();
        self::assertNotNull($request);
        self::assertFalse($request->hasHeader('x-amz-acl'));
    }

    #[Test]
    public function grantParametersAreRemovedAsWell(): void
    {
        // The adapter also filters them out of its forwarded options, but that
        // constructor argument only exists from flysystem-aws-s3-v3 3.5 on.
        // The middleware is what makes the guarantee version-independent.
        $mock = new MockHandler();
        $mock->append(new Result([]));
        $client = $this->mockedClient($mock);
        S3ClientFactory::appendAclStrippingMiddleware($client);

        $client->putObject([
            'Bucket' => 'media',
            'Key' => 'photo.jpg',
            'Body' => 'content',
            'GrantRead' => 'uri="http://acs.amazonaws.com/groups/global/AllUsers"',
            'GrantFullControl' => 'id="owner"',
        ]);

        $request = $mock->getLastRequest();
        self::assertNotNull($request);
        self::assertFalse($request->hasHeader('x-amz-grant-read'));
        self::assertFalse($request->hasHeader('x-amz-grant-full-control'));
    }

    #[Test]
    public function withoutTheMiddlewareAnEmptyAclHeaderIsSent(): void
    {
        $mock = new MockHandler();
        $mock->append(new Result([]));
        $client = $this->mockedClient($mock);

        $client->execute($client->getCommand('PutObject', [
            'Bucket' => 'media',
            'Key' => 'photo.jpg',
            'Body' => 'content',
            'ACL' => '',
        ]));

        $request = $mock->getLastRequest();
        self::assertNotNull($request);
        self::assertTrue(
            $request->hasHeader('x-amz-acl'),
            'This documents the SDK behaviour the middleware works around.',
        );
    }

    /**
     * @return array{
     *     endpoint: string,
     *     region: string,
     *     access_key: string,
     *     secret_key: string,
     *     bucket: string,
     *     use_path_style_endpoint: bool,
     *     version: string,
     * }
     */
    private function config(): array
    {
        return [
            'endpoint' => 'https://s3.example.com',
            'region' => 'garage',
            'access_key' => 'key',
            'secret_key' => 'secret',
            'bucket' => 'media',
            'use_path_style_endpoint' => true,
            'version' => 'latest',
        ];
    }

    private function mockedClient(MockHandler $handler): S3Client
    {
        return new S3Client([
            'version' => 'latest',
            'region' => 'garage',
            'endpoint' => 'https://s3.example.com',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'key', 'secret' => 'secret'],
            'handler' => $handler,
        ]);
    }
}
