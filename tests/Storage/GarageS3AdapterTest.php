<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\Storage;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\S3\S3ClientFactory;
use KioraTech\SuluS3Bundle\Storage\GarageS3Adapter;
use KioraTech\SuluS3Bundle\Storage\NoAclVisibilityConverter;
use League\Flysystem\Config;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GarageS3Adapter::class)]
final class GarageS3AdapterTest extends TestCase
{
    private MockHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new MockHandler();
    }

    #[Test]
    public function visibilityIsReportedWithoutCallingGetObjectAcl(): void
    {
        // No result queued: any HTTP call would make the test fail.
        $adapter = $this->createAdapter();

        $attributes = $adapter->visibility('photo.jpg');

        self::assertSame('photo.jpg', $attributes->path());
        self::assertSame(Visibility::PUBLIC, $attributes->visibility());
        self::assertCount(0, $this->handler);
    }

    #[Test]
    public function visibilityFollowsTheConfiguredDefault(): void
    {
        $adapter = $this->createAdapter(Visibility::PRIVATE);

        self::assertSame(Visibility::PRIVATE, $adapter->visibility('photo.jpg')->visibility());
        self::assertSame(Visibility::PRIVATE, $adapter->getDefaultVisibility());
    }

    #[Test]
    public function theInjectedConverterWinsOverTheDefaultVisibilityArgument(): void
    {
        $adapter = new GarageS3Adapter(
            $this->createClient(),
            'media',
            '',
            new NoAclVisibilityConverter(Visibility::PRIVATE),
            Visibility::PUBLIC,
        );

        self::assertSame(Visibility::PRIVATE, $adapter->getDefaultVisibility());
    }

    #[Test]
    public function setVisibilityDoesNotIssuePutObjectAcl(): void
    {
        // Garage answers 501 to PutObjectAcl, so the call must never happen.
        $adapter = $this->createAdapter();

        $adapter->setVisibility('photo.jpg', Visibility::PRIVATE);

        self::assertCount(0, $this->handler);
    }

    #[Test]
    public function writingAFileSendsNoAclHeader(): void
    {
        $this->handler->append(new Result([]));
        $adapter = $this->createAdapter();

        $adapter->write('photo.jpg', 'content', new Config(['visibility' => Visibility::PUBLIC]));

        $request = $this->handler->getLastRequest();
        self::assertNotNull($request);
        self::assertFalse($request->hasHeader('x-amz-acl'));
    }

    #[Test]
    public function aclOptionsAreNotForwardedToTheBackend(): void
    {
        $this->handler->append(new Result([]));
        $adapter = $this->createAdapter();

        $adapter->write('photo.jpg', 'content', new Config([
            'GrantRead' => 'uri="http://acs.amazonaws.com/groups/global/AllUsers"',
            'CacheControl' => 'max-age=3600',
        ]));

        $request = $this->handler->getLastRequest();
        self::assertNotNull($request);
        self::assertFalse($request->hasHeader('x-amz-grant-read'));
        self::assertSame('max-age=3600', $request->getHeaderLine('Cache-Control'));
    }

    private function createAdapter(string $defaultVisibility = Visibility::PUBLIC): GarageS3Adapter
    {
        return new GarageS3Adapter(
            $this->createClient(),
            'media',
            '',
            null,
            $defaultVisibility,
        );
    }

    private function createClient(): S3Client
    {
        $client = new S3Client([
            'version' => 'latest',
            'region' => 'garage',
            'endpoint' => 'https://s3.example.com',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'key', 'secret' => 'secret'],
            'handler' => $this->handler,
        ]);

        S3ClientFactory::appendAclStrippingMiddleware($client);

        return $client;
    }
}
