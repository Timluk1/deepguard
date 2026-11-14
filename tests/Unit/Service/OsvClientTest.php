<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\PackageRef;
use App\Enum\Ecosystem;
use App\Enum\Severity;
use App\Exception\OsvApiException;
use App\Service\OsvClient;
use App\Tests\Support\FakeOsvHttp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OsvClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/osv/';

    public function testQueryBatchMapsIdsToInputIndexes(): void
    {
        /** @var list<array{method: string, url: string, body: string}> $requests */
        $requests = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'body' => \is_string($options['body'] ?? null) ? $options['body'] : ''];

            return $this->fixtureResponse('querybatch_response.json');
        }, 'https://api.osv.dev');

        $ids = $this->client($http)->queryBatch([
            new PackageRef('guzzlehttp/guzzle', '6.5.0', false),
            new PackageRef('psr/log', '1.1.4', false),
        ], Ecosystem::Packagist);

        self::assertSame([
            0 => ['GHSA-cwmx-hcrq-mhc3', 'GHSA-25mq-v84q-4j7r'],
            1 => [],
        ], $ids);

        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('https://api.osv.dev/v1/querybatch', $requests[0]['url']);
        self::assertSame([
            'queries' => [
                ['package' => ['name' => 'guzzlehttp/guzzle', 'ecosystem' => 'Packagist'], 'version' => '6.5.0'],
                ['package' => ['name' => 'psr/log', 'ecosystem' => 'Packagist'], 'version' => '1.1.4'],
            ],
        ], json_decode($requests[0]['body'], true));
    }

    public function testQueryBatchWithNoPackagesDoesNotCallTheApi(): void
    {
        $fake = new FakeOsvHttp();

        self::assertSame([], $this->client($fake->client())->queryBatch([], Ecosystem::Npm));
        self::assertSame([], $fake->requests);
    }

    public function testQueryBatchSplitsInto1000PackageChunks(): void
    {
        $packages = [];
        for ($i = 0; $i < 1001; ++$i) {
            $packages[] = new PackageRef('vendor/pkg-'.$i, '1.0.0', false);
        }

        // уязвимость у первого пакета, у последнего (он в втором чанке) и у пакета на границе чанков
        $fake = new FakeOsvHttp([
            'vendor/pkg-0' => ['GHSA-first'],
            'vendor/pkg-999' => ['GHSA-edge'],
            'vendor/pkg-1000' => ['GHSA-last'],
        ]);

        $ids = $this->client($fake->client())->queryBatch($packages, Ecosystem::Packagist);

        self::assertSame([1000, 1], $fake->batchSizes);
        self::assertCount(1001, $ids);
        self::assertSame(['GHSA-first'], $ids[0]);
        self::assertSame(['GHSA-edge'], $ids[999]);
        self::assertSame(['GHSA-last'], $ids[1000]);
        self::assertSame([], $ids[500]);
    }

    public function testQueryBatchWithExactly1000PackagesIsOneRequest(): void
    {
        $packages = [];
        for ($i = 0; $i < 1000; ++$i) {
            $packages[] = new PackageRef('vendor/pkg-'.$i, '1.0.0', false);
        }
        $fake = new FakeOsvHttp();

        $this->client($fake->client())->queryBatch($packages, Ecosystem::Packagist);

        self::assertSame([1000], $fake->batchSizes);
    }

    public function testQueryBatchFollowsNextPageToken(): void
    {
        /** @var list<array<mixed>> $bodies */
        $bodies = [];
        $responses = ['querybatch_page1.json', 'querybatch_page2.json'];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$bodies, &$responses): MockResponse {
            $decoded = json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true);
            $bodies[] = \is_array($decoded) ? $decoded : [];
            $file = array_shift($responses);
            self::assertNotNull($file, 'Лишний запрос к OSV.');

            return $this->fixtureResponse($file);
        }, 'https://api.osv.dev');

        $ids = $this->client($http)->queryBatch([new PackageRef('vendor/pkg', '1.0.0', false)], Ecosystem::Packagist);

        self::assertSame([0 => ['GHSA-aaaa-aaaa-aaaa', 'GHSA-bbbb-bbbb-bbbb']], $ids);
        self::assertCount(2, $bodies);
        self::assertArrayNotHasKey('page_token', $bodies[0]['queries'][0] ?? []);
        self::assertSame('token-page-2', $bodies[1]['queries'][0]['page_token'] ?? null);
    }

    public function testServerErrorThrowsOsvApiException(): void
    {
        $fake = new FakeOsvHttp(failStatus: 500);

        try {
            $this->client($fake->client())->queryBatch([new PackageRef('a/b', '1.0.0', false)], Ecosystem::Packagist);
        } catch (OsvApiException $e) {
            self::assertStringContainsString('500', $e->getMessage());

            return;
        }

        self::fail('Ожидалось OsvApiException.');
    }

    public function testServerErrorOnVulnerabilityDetailsThrowsOsvApiException(): void
    {
        $fake = new FakeOsvHttp(failStatus: 503);

        $this->expectException(OsvApiException::class);
        $this->client($fake->client())->getVulnerability('GHSA-cwmx-hcrq-mhc3');
    }

    public function testInvalidJsonThrowsOsvApiException(): void
    {
        $http = new MockHttpClient(new MockResponse('<html>не JSON</html>', ['http_code' => 200]), 'https://api.osv.dev');

        $this->expectException(OsvApiException::class);
        $this->client($http)->queryBatch([new PackageRef('a/b', '1.0.0', false)], Ecosystem::Packagist);
    }

    public function testMismatchedResultsCountThrowsOsvApiException(): void
    {
        $http = new MockHttpClient(new MockResponse('{"results": []}', ['http_code' => 200]), 'https://api.osv.dev');

        $this->expectException(OsvApiException::class);
        $this->client($http)->queryBatch([new PackageRef('a/b', '1.0.0', false)], Ecosystem::Packagist);
    }

    public function testTransportErrorThrowsOsvApiException(): void
    {
        $http = new MockHttpClient(new MockResponse('', ['error' => 'Connection timed out']), 'https://api.osv.dev');

        $this->expectException(OsvApiException::class);
        $this->client($http)->getVulnerability('GHSA-cwmx-hcrq-mhc3');
    }

    public function testGetVulnerabilityParsesRealisticGuzzleAdvisory(): void
    {
        $requested = null;
        $http = new MockHttpClient(function (string $method, string $url) use (&$requested): MockResponse {
            $requested = $method.' '.$url;

            return $this->fixtureResponse('vuln_GHSA-cwmx-hcrq-mhc3.json');
        }, 'https://api.osv.dev');

        $vulnerability = $this->client($http)->getVulnerability('GHSA-cwmx-hcrq-mhc3');

        self::assertSame('GET https://api.osv.dev/v1/vulns/GHSA-cwmx-hcrq-mhc3', $requested);
        self::assertSame('GHSA-cwmx-hcrq-mhc3', $vulnerability->id);
        self::assertSame(['CVE-2022-31042'], $vulnerability->aliases);
        self::assertSame('Failure to strip the Cookie header on change in host or HTTP downgrade', $vulnerability->summary);
        self::assertNotNull($vulnerability->details);
        self::assertStringContainsString('Guzzle 7.4.5', $vulnerability->details);
        self::assertSame(Severity::Medium, $vulnerability->severity);
        self::assertNotNull($vulnerability->publishedAt);
        self::assertSame('2022-06-27', $vulnerability->publishedAt->format('Y-m-d'));
        self::assertNotNull($vulnerability->modifiedAt);
        self::assertSame('2023-11-08', $vulnerability->modifiedAt->format('Y-m-d'));
    }

    public function testFixedVersionFor(): void
    {
        $vulnerability = $this->client(new MockHttpClient($this->fixtureResponse('vuln_GHSA-cwmx-hcrq-mhc3.json'), 'https://api.osv.dev'))
            ->getVulnerability('GHSA-cwmx-hcrq-mhc3');

        // В диапазоне два "fixed": 6.5.8 для ветки 6.x и 7.4.5 для 7.x.
        self::assertSame(['guzzlehttp/guzzle' => ['6.5.8', '7.4.5']], $vulnerability->fixedVersions);
        // Без версии — первое исправление; с версией — минимальное исправление выше установленной.
        self::assertSame('6.5.8', $vulnerability->fixedVersionFor('guzzlehttp/guzzle'));
        self::assertSame('6.5.8', $vulnerability->fixedVersionFor('guzzlehttp/guzzle', '6.5.0'));
        self::assertSame('7.4.5', $vulnerability->fixedVersionFor('guzzlehttp/guzzle', '7.4.0'));
        // имена пакетов Packagist регистронезависимы
        self::assertSame('7.4.5', $vulnerability->fixedVersionFor('GuzzleHttp/Guzzle', '7.0.0'));
        self::assertNull($vulnerability->fixedVersionFor('psr/log'));
    }

    /**
     * @return iterable<string, array{string|null, Severity}>
     */
    public static function severityProvider(): iterable
    {
        yield 'MODERATE -> MEDIUM' => ['MODERATE', Severity::Medium];
        yield 'MEDIUM' => ['MEDIUM', Severity::Medium];
        yield 'LOW' => ['LOW', Severity::Low];
        yield 'HIGH' => ['HIGH', Severity::High];
        yield 'CRITICAL' => ['CRITICAL', Severity::Critical];
        yield 'регистр не важен' => ['high', Severity::High];
        yield 'неизвестное значение' => ['SOMETHING', Severity::Unknown];
        yield 'поле отсутствует' => [null, Severity::Unknown];
    }

    #[DataProvider('severityProvider')]
    public function testSeverityMapping(?string $osvSeverity, Severity $expected): void
    {
        $fake = new FakeOsvHttp(
            ['vendor/pkg' => ['GHSA-test-test-test']],
            null === $osvSeverity ? [] : ['GHSA-test-test-test' => $osvSeverity],
        );

        $vulnerability = $this->client($fake->client())->getVulnerability('GHSA-test-test-test');

        self::assertSame($expected, $vulnerability->severity);
        self::assertSame('9.9.9', $vulnerability->fixedVersionFor('vendor/pkg'));
    }

    public function testSummaryFallsBackToDetailsAndThenToId(): void
    {
        $withDetails = new MockHttpClient(new MockResponse(
            json_encode(['id' => 'GHSA-x', 'details' => "  Длинное описание без summary.\nВторая строка."], \JSON_THROW_ON_ERROR),
            ['http_code' => 200],
        ), 'https://api.osv.dev');
        $vulnerability = $this->client($withDetails)->getVulnerability('GHSA-x');
        self::assertStringStartsWith('Длинное описание без summary.', $vulnerability->summary);

        $bare = new MockHttpClient(new MockResponse('{"id": "GHSA-y"}', ['http_code' => 200]), 'https://api.osv.dev');
        $vulnerability = $this->client($bare)->getVulnerability('GHSA-y');
        self::assertSame('GHSA-y', $vulnerability->summary);
        self::assertNull($vulnerability->details);
        self::assertSame(Severity::Unknown, $vulnerability->severity);
        self::assertSame([], $vulnerability->fixedVersions);
        self::assertNull($vulnerability->publishedAt);
    }

    public function testPayloadWithoutIdThrowsOsvApiException(): void
    {
        $http = new MockHttpClient(new MockResponse('{"summary": "нет id"}', ['http_code' => 200]), 'https://api.osv.dev');

        $this->expectException(OsvApiException::class);
        $this->client($http)->getVulnerability('GHSA-z');
    }

    private function client(MockHttpClient $http): OsvClient
    {
        return new OsvClient($http, new NullLogger());
    }

    private function fixtureResponse(string $file): MockResponse
    {
        return new MockResponse(
            (string) file_get_contents(self::FIXTURES.$file),
            ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']],
        );
    }
}
