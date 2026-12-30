<?php

namespace Kunstmaan\AdminBundle\Tests\Helper\VersionCheck;

use Kunstmaan\AdminBundle\Helper\VersionCheck\Exception\ParseException;
use Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

class VersionCheckTest extends TestCase
{
    use ExpectDeprecationTrait;

    /** @var \PHPUnit\Framework\MockObject\MockObject|RequestStack */
    private $requestStack;
    /** @var \PHPUnit\Framework\MockObject\MockObject|TranslatorInterface */
    private $translator;
    /** @var ArrayAdapter */
    private $cache;

    public function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->translator = $this->createMock(TranslatorInterface::class);

        $requestStack = new RequestStack();
        $requestStack->push(new Request());
        $this->requestStack = $requestStack;
    }

    public function setUpVersionCheckerMock(?array $methods, ?string $projectDir = null): \PHPUnit\Framework\MockObject\MockObject|VersionChecker
    {
        $versionCheckerMock = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'url/%s', 300, true, $projectDir ?? 'project_dir', new MockHttpClient(new MockResponse('', ['http_code' => 500]))])
            ->onlyMethods($methods ?? [])
            ->getMock()
        ;

        return $versionCheckerMock;
    }

    public function testIsEnabled()
    {
        $versionChecker = new VersionChecker(new ArrayAdapter(), $this->translator, 'url', 300, true, 'project_dir', new MockHttpClient());

        $this->assertTrue($versionChecker->isEnabled());
    }

    /**
     * @group legacy
     */
    public function testConstructorWithoutHttpClient()
    {
        $this->expectDeprecation('Since kunstmaan/admin-bundle 7.4: Not passing a "Symfony\Contracts\HttpClient\HttpClientInterface" as the "$httpClient" argument of "Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker::__construct()" is deprecated and will be required in 8.0.');

        $versionChecker = new VersionChecker(new ArrayAdapter(), $this->translator, 'url', 300, true, 'project_dir');

        $this->assertTrue($versionChecker->isEnabled());
    }

    /**
     * @group legacy
     */
    public function testLegacyConstructorArguments()
    {
        $this->expectDeprecation('Since kunstmaan/admin-bundle 7.4: The "$requestStack" and "$websiteTitle" arguments of "Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker::__construct()" are deprecated and will be removed in 8.0.');

        $requestedUrls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$requestedUrls) {
            $requestedUrls[] = $url;

            return $this->createPackagistResponse('kunstmaan/admin-bundle', [
                ['version' => '7.3.2', 'version_normalized' => '7.3.2.0', 'time' => '2026-08-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa732']],
            ]);
        });

        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, $this->requestStack, 'https://repo.example.com/%s.json', 300, true, 'project_dir', 'website_title', $client])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.2', 'reference' => 'aaaa732']]);

        $this->assertSame([
            ['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.2', 'reference' => 'aaaa732', 'status' => 'UP_TO_DATE'],
        ], $versionChecker->check());
        $this->assertSame(['https://repo.example.com/kunstmaan/admin-bundle.json'], $requestedUrls);
    }

    /**
     * @group legacy
     */
    public function testLegacyConstructorArgumentsWithoutHttpClient()
    {
        $this->expectDeprecation('Since kunstmaan/admin-bundle 7.4: The "$requestStack" and "$websiteTitle" arguments of "Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker::__construct()" are deprecated and will be removed in 8.0.');
        $this->expectDeprecation('Since kunstmaan/admin-bundle 7.4: Not passing a "Symfony\Contracts\HttpClient\HttpClientInterface" as the "$httpClient" argument of "Kunstmaan\AdminBundle\Helper\VersionCheck\VersionChecker::__construct()" is deprecated and will be required in 8.0.');

        $versionChecker = new VersionChecker(new ArrayAdapter(), $this->translator, $this->requestStack, 'url', 300, true, 'project_dir', 'website_title');

        $this->assertTrue($versionChecker->isEnabled());
    }

    public function testPeriodicallyCheck()
    {
        $cacheItem = $this->cache->getItem(VersionChecker::CACHE_KEY);
        $cacheItem->set([]);

        $this->cache->save($cacheItem);

        $versionCheckerMock = $this->setUpVersionCheckerMock(['check']);
        $versionCheckerMock->expects($this->never())->method('check');
        $versionCheckerMock->periodicallyCheck();
    }

    public function testCheckWithInvalidResponse()
    {
        $versionCheckerMock = $this->setUpVersionCheckerMock(['parseComposer']);
        $versionCheckerMock
            ->expects($this->once())
            ->method('parseComposer')
            ->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => 'abc']])
        ;
        $this->assertFalse($versionCheckerMock->check());
        $this->assertFalse($this->cache->getItem(VersionChecker::CACHE_KEY)->get());

        $versionCheckerMock->periodicallyCheck();
    }

    public function testCheck()
    {
        $requestedUrls = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requestedUrls) {
            $requestedUrls[] = $method . ' ' . $url;
            $this->assertContains('User-Agent: KunstmaanBundlesCMS (+https://github.com/Kunstmaan/KunstmaanBundlesCMS)', $options['headers']);

            return match ($url) {
                'https://repo.example.com/p2/kunstmaan/admin-bundle.json' => $this->createPackagistResponse('kunstmaan/admin-bundle', [
                    ['version' => '7.4.0', 'version_normalized' => '7.4.0.0', 'time' => '2026-09-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa740']],
                    ['version' => '7.3.10', 'version_normalized' => '7.3.10.0', 'time' => '2026-08-15T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa7310']],
                    ['version' => '7.3.3-RC1', 'version_normalized' => '7.3.3.0-RC1', 'time' => '2026-08-10T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa733rc']],
                    ['version' => '7.3.2', 'version_normalized' => '7.3.2.0', 'time' => '2026-08-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa732']],
                ]),
                'https://repo.example.com/p2/kunstmaan/node-bundle.json' => $this->createPackagistResponse('kunstmaan/node-bundle', [
                    ['version' => '7.3.2', 'version_normalized' => '7.3.2.0', 'time' => '2026-08-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'bbbb732']],
                ]),
                'https://repo.example.com/p2/kunstmaan/media-bundle.json' => $this->createPackagistResponse('kunstmaan/media-bundle', [
                    ['version' => '7.3.2', 'version_normalized' => '7.3.2.0', 'time' => '2026-08-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'cccc732']],
                ]),
                default => new MockResponse('Not found', ['http_code' => 404]),
            };
        });

        $versionChecker = new VersionChecker($this->cache, $this->translator, 'https://repo.example.com/p2/%s.json', 300, true, __DIR__ . '/testdata/composer_tagged', $client);

        $expected = [
            ['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => '1111111111111111111111111111111111111111', 'status' => 'TO_UPDATE', 'new_version' => '7.4.0', 'new_reference' => 'aaaa740', 'new_date' => '2026-09-01T10:00:00+00:00'],
            ['name' => 'kunstmaan/node-bundle', 'version' => 'v7.3.2', 'reference' => '2222222222222222222222222222222222222222', 'status' => 'UP_TO_DATE'],
            ['name' => 'kunstmaan/media-bundle', 'version' => '7.3.x-dev', 'reference' => '3333333333333333333333333333333333333333', 'status' => 'UNKNOWN'],
            ['name' => 'kunstmaan/seo-bundle', 'version' => '7.3.0', 'reference' => '4444444444444444444444444444444444444444', 'status' => 'UNKNOWN'],
        ];

        $this->assertSame($expected, $versionChecker->check());
        $this->assertSame($expected, $this->cache->getItem(VersionChecker::CACHE_KEY)->get());
        $this->assertSame([
            'GET https://repo.example.com/p2/kunstmaan/admin-bundle.json',
            'GET https://repo.example.com/p2/kunstmaan/node-bundle.json',
            'GET https://repo.example.com/p2/kunstmaan/media-bundle.json',
            'GET https://repo.example.com/p2/kunstmaan/seo-bundle.json',
        ], $requestedUrls);
    }

    public function testCheckWithPartialFailure()
    {
        $client = new MockHttpClient([
            $this->createPackagistResponse('kunstmaan/admin-bundle', [
                ['version' => '7.3.1', 'version_normalized' => '7.3.1.0', 'time' => '2026-08-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa731']],
            ]),
            new MockResponse('', ['http_code' => 503]),
        ]);

        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'url/%s', 300, true, 'project_dir', $client])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([
            ['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => 'aaaa731'],
            ['name' => 'kunstmaan/node-bundle', 'version' => '7.3.1', 'reference' => 'bbbb731'],
        ]);

        $this->assertSame([
            ['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => 'aaaa731', 'status' => 'UP_TO_DATE'],
            ['name' => 'kunstmaan/node-bundle', 'version' => '7.3.1', 'reference' => 'bbbb731', 'status' => 'UNKNOWN'],
        ], $versionChecker->check());
    }

    /**
     * @dataProvider failureCacheProvider
     */
    public function testFailuresAreCachedForAShorterTime(int $statusCode, int $expectedLifetime)
    {
        $cache = new ArrayAdapter();
        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$cache, $this->translator, 'https://repo.example.com/%s.json', 86400, true, 'project_dir', new MockHttpClient(new MockResponse('', ['http_code' => $statusCode]))])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => 'abc']]);
        $versionChecker->check();

        $expiries = (new \ReflectionProperty(ArrayAdapter::class, 'expiries'))->getValue($cache);
        $this->assertEqualsWithDelta(microtime(true) + $expectedLifetime, $expiries[VersionChecker::CACHE_KEY], 5);
    }

    public function failureCacheProvider(): iterable
    {
        yield 'request failed' => [503, 300];
        yield 'package not found' => [404, 86400];
    }

    public function testConcurrentRequestsAreLimited()
    {
        $active = $maxActive = 0;
        $client = new MockHttpClient(function (string $method, string $url) use (&$active, &$maxActive) {
            $maxActive = max($maxActive, ++$active);
            $body = json_encode(['packages' => [basename(\dirname($url)) . '/' . basename($url, '.json') => [['version' => '7.3.1']]]]);

            return new MockResponse((static function () use ($body, &$active) {
                yield $body;
                --$active;
            })());
        });

        $result = $this->createVersionCheckerWithBundles(25, $client)->check();

        $this->assertSame(array_fill(0, 25, 'UP_TO_DATE'), array_column($result, 'status'));
        $this->assertSame(25, $client->getRequestsCount());
        $this->assertSame(10, $maxActive);
        $this->assertSame(0, $active);
    }

    public function testRemainingRequestsAreSkippedWhenTheRepositoryIsUnavailable()
    {
        $client = new MockHttpClient(static fn () => new MockResponse('', ['http_code' => 503]));

        $this->assertFalse($this->createVersionCheckerWithBundles(25, $client)->check());
        $this->assertSame(10, $client->getRequestsCount());
    }

    private function createVersionCheckerWithBundles(int $count, MockHttpClient $client): VersionChecker
    {
        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'https://repo.example.com/%s.json', 300, true, 'project_dir', $client])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn(array_map(
            static fn (int $i) => ['name' => 'kunstmaan/bundle-' . $i, 'version' => '7.3.1', 'reference' => 'abc'],
            range(1, $count)
        ));

        return $versionChecker;
    }

    /**
     * @dataProvider latestVersionProvider
     */
    public function testLatestVersion(string $installedVersion, array $releasedVersions, ?string $expectedVersion)
    {
        $response = $this->createPackagistResponse('kunstmaan/admin-bundle', array_map(static fn (string $version) => ['version' => $version], $releasedVersions));
        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'https://repo.example.com/%s.json', 300, true, 'project_dir', new MockHttpClient($response)])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => $installedVersion, 'reference' => 'abc']]);

        $result = $versionChecker->check()[0];

        $this->assertSame(null === $expectedVersion ? 'UP_TO_DATE' : 'TO_UPDATE', $result['status']);
        $this->assertSame($expectedVersion, $result['new_version'] ?? null);
    }

    public function latestVersionProvider(): iterable
    {
        yield 'newer patch' => ['7.3.2', ['7.3.10', '7.3.9', '7.3.2'], '7.3.10'];
        yield 'newer minor on the last patch' => ['7.2.1', ['7.3.3', '7.2.1'], '7.3.3'];
        yield 'newer major on the last minor' => ['6.4.5', ['7.3.3', '6.4.5'], '7.3.3'];
        yield 'older minor released last' => ['7.3.3', ['7.2.2', '7.3.3', '7.2.1'], null];
        yield 'newer pre-release only' => ['7.3.3', ['7.4.0-RC1', '7.3.3'], null];
    }

    /**
     * @dataProvider unexpectedMetadataProvider
     */
    public function testCheckWithUnexpectedMetadata(string $body, array|false $expected)
    {
        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'https://repo.example.com/%s.json', 300, true, 'project_dir', new MockHttpClient(new MockResponse($body))])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.1', 'reference' => 'abc']]);

        $result = $versionChecker->check();

        $this->assertSame($expected, \is_array($result) ? \array_slice($result[0], 3) : $result);
    }

    public function unexpectedMetadataProvider(): iterable
    {
        $body = static fn ($versions) => json_encode(['packages' => ['kunstmaan/admin-bundle' => $versions]]);
        $update = ['status' => 'TO_UPDATE', 'new_version' => '7.3.2', 'new_reference' => null, 'new_date' => null];

        yield 'empty body' => ['', false];
        yield 'no json' => ['<html></html>', false];
        yield 'json scalar' => ['"foo"', false];
        yield 'packages key missing' => ['{}', false];
        yield 'packages is a string' => ['{"packages": "foo"}', false];
        yield 'package is a string' => [$body('foo'), false];
        yield 'no versions' => [$body([]), ['status' => 'UNKNOWN']];
        yield 'versions are strings' => [$body(['7.3.2', '7.3.1']), false];
        yield 'version key missing' => [$body([['number' => '7.3.2']]), false];
        yield 'version is an array' => [$body([['version' => ['major' => 7]]]), false];
        yield 'version format changed' => [$body([['version' => 'release-7.3.2']]), ['status' => 'UNKNOWN']];
        yield 'only older versions listed' => [$body([['version' => '7.3.0'], ['version' => '7.2.9']]), ['status' => 'UNKNOWN']];
        yield 'invalid entries are skipped' => [$body([null, 'foo', ['version' => '7.3.2']]), $update];
        yield 'invalid time and source' => [$body([['version' => '7.3.2', 'time' => 'not a date', 'source' => 'foo']]), $update];
        yield 'time and reference are arrays' => [$body([['version' => '7.3.2', 'time' => ['foo'], 'source' => ['reference' => ['foo']]]]), $update];
    }

    public function testCheckWithMinifiedMetadata()
    {
        $client = new MockHttpClient($this->createPackagistResponse('kunstmaan/admin-bundle', [
            ['version' => '7.3.3', 'version_normalized' => '7.3.3.0', 'time' => '2026-09-01T10:00:00+00:00', 'source' => ['type' => 'git', 'reference' => 'aaaa733'], 'extra' => ['foo' => 'bar']],
            ['version' => '7.3.2', 'version_normalized' => '7.3.2.0', 'source' => ['type' => 'git', 'reference' => 'aaaa732'], 'extra' => '__unset'],
        ], true));

        $versionChecker = $this->getMockBuilder(VersionChecker::class)
            ->setConstructorArgs([$this->cache, $this->translator, 'url/%s', 300, true, 'project_dir', $client])
            ->onlyMethods(['parseComposer'])
            ->getMock()
        ;
        $versionChecker->method('parseComposer')->willReturn([['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.2', 'reference' => 'aaaa732']]);

        $this->assertSame([
            ['name' => 'kunstmaan/admin-bundle', 'version' => '7.3.2', 'reference' => 'aaaa732', 'status' => 'TO_UPDATE', 'new_version' => '7.3.3', 'new_reference' => 'aaaa733', 'new_date' => '2026-09-01T10:00:00+00:00'],
        ], $versionChecker->check());
    }

    /**
     * @dataProvider composerLockProvider
     */
    public function testCheckComposerLock(string $lockDir, string $expected)
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage($expected);

        $this->translator = $this->createMock(Translator::class);
        $this->translator
            ->expects($this->any())
            ->method('trans')
            ->willReturn('translated')
        ;

        $versionChecker = new VersionChecker($this->cache, $this->translator, 'https://www.example.com/%s', 300, true, $lockDir, new MockHttpClient());
        $versionChecker->check();
    }

    public function composerLockProvider()
    {
        $baseDir = __DIR__ . '/testdata';

        return [
            'composer.lock broken' => [$baseDir . '/composer_broken', 'translated (#4)'],
            'composer.lock bundleless' => [$baseDir . '/composer_bundleless', 'translated'],
            'composer.lock not found' => [$baseDir . '/composer_not_there', 'translated'],
        ];
    }

    private function createPackagistResponse(string $packageName, array $versions, bool $minified = false): MockResponse
    {
        $data = ['packages' => [$packageName => $versions]];
        if ($minified) {
            $data['minified'] = 'composer/2.0';
        }

        return new MockResponse(json_encode($data), ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
