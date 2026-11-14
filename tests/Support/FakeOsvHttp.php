<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Поддельный OSV.dev для unit-тестов: считает запросы и отвечает на querybatch / vulns без сети.
 */
final class FakeOsvHttp
{
    /** @var list<array{method: string, path: string}> */
    public array $requests = [];

    /** @var list<int> число запросов в каждом вызове querybatch */
    public array $batchSizes = [];

    /**
     * @param array<string, list<string>> $vulnsByPackage имя пакета => id уязвимостей
     * @param array<string, string>       $severityById   id => значение database_specific.severity (нет ключа — поле отсутствует)
     * @param int|null                    $failStatus     если задано, любой запрос получает ответ с этим HTTP-кодом
     */
    public function __construct(
        private readonly array $vulnsByPackage = [],
        private readonly array $severityById = [],
        private readonly ?int $failStatus = null,
    ) {
    }

    public function client(): MockHttpClient
    {
        return new MockHttpClient($this->handle(...), 'https://api.osv.dev');
    }

    /**
     * @return list<string> id уязвимостей, детали которых запрашивались через GET /v1/vulns/{id}
     */
    public function fetchedVulnerabilityIds(): array
    {
        $ids = [];
        foreach ($this->requests as $request) {
            if ('GET' === $request['method'] && str_starts_with($request['path'], '/v1/vulns/')) {
                $ids[] = rawurldecode(substr($request['path'], \strlen('/v1/vulns/')));
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function handle(string $method, string $url, array $options): MockResponse
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $this->requests[] = ['method' => $method, 'path' => $path];

        if (null !== $this->failStatus) {
            return new MockResponse('{"code":13,"message":"internal error"}', ['http_code' => $this->failStatus]);
        }

        if ('POST' === $method && '/v1/querybatch' === $path) {
            return $this->json($this->queryBatch($options));
        }

        if ('GET' === $method && str_starts_with($path, '/v1/vulns/')) {
            return $this->json($this->vulnerability(rawurldecode(substr($path, \strlen('/v1/vulns/')))));
        }

        return new MockResponse('{"code":5,"message":"not found"}', ['http_code' => 404]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{results: list<array<string, mixed>|\stdClass>}
     */
    private function queryBatch(array $options): array
    {
        $body = $options['body'] ?? null;
        $decoded = \is_string($body) ? json_decode($body, true) : null;
        $queries = \is_array($decoded) && \is_array($decoded['queries'] ?? null) ? $decoded['queries'] : [];
        $this->batchSizes[] = \count($queries);

        $results = [];
        foreach ($queries as $query) {
            $name = '';
            if (\is_array($query) && \is_array($query['package'] ?? null) && \is_string($query['package']['name'] ?? null)) {
                $name = $query['package']['name'];
            }

            $vulns = [];
            foreach ($this->vulnsByPackage[$name] ?? [] as $id) {
                $vulns[] = ['id' => $id, 'modified' => '2023-01-01T00:00:00Z'];
            }
            $results[] = [] === $vulns ? new \stdClass() : ['vulns' => $vulns];
        }

        return ['results' => $results];
    }

    /**
     * @return array<string, mixed>
     */
    private function vulnerability(string $id): array
    {
        $package = 'unknown/package';
        foreach ($this->vulnsByPackage as $name => $ids) {
            if (\in_array($id, $ids, true)) {
                $package = (string) $name;
                break;
            }
        }

        $data = [
            'id' => $id,
            'summary' => 'Summary of '.$id,
            'details' => 'Details of '.$id,
            'aliases' => ['CVE-0000-'.substr(md5($id), 0, 4)],
            'published' => '2022-06-27T21:36:02Z',
            'modified' => '2023-11-08T04:09:55Z',
            'affected' => [[
                'package' => ['name' => $package, 'ecosystem' => 'Packagist'],
                'ranges' => [[
                    'type' => 'ECOSYSTEM',
                    'events' => [['introduced' => '0'], ['fixed' => '9.9.9']],
                ]],
            ]],
        ];
        if (isset($this->severityById[$id])) {
            $data['database_specific'] = ['severity' => $this->severityById[$id]];
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private function json(array $data): MockResponse
    {
        return new MockResponse(
            json_encode($data, \JSON_THROW_ON_ERROR),
            ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']],
        );
    }
}
