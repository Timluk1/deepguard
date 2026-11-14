<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\OsvVulnerability;
use App\Dto\PackageRef;
use App\Enum\Ecosystem;
use App\Enum\Severity;
use App\Exception\OsvApiException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin client for the OSV.dev API (https://google.github.io/osv.dev/api/).
 * Uses the scoped client "osv.client" (base_uri https://api.osv.dev).
 */
final class OsvClient
{
    public const BATCH_SIZE = 1000;
    private const MAX_PAGES = 50;
    private const SUMMARY_MAX_LENGTH = 1000;
    private const SUMMARY_FROM_DETAILS_LENGTH = 200;

    public function __construct(
        private readonly HttpClientInterface $osvClient,
        private readonly LoggerInterface $osvLogger,
    ) {
    }

    /**
     * @param list<PackageRef> $packages
     *
     * @return array<int, list<string>> vulnerability ids per input index
     *
     * @throws OsvApiException
     */
    public function queryBatch(array $packages, Ecosystem $ecosystem): array
    {
        /** @var array<int, array<string, true>> $found */
        $found = [];
        foreach (array_keys($packages) as $index) {
            $found[$index] = [];
        }

        foreach (array_chunk($packages, self::BATCH_SIZE, true) as $chunk) {
            /** @var array<int, string|null> $pending index => page token (null for the first page) */
            $pending = array_fill_keys(array_keys($chunk), null);

            for ($page = 0; [] !== $pending; ++$page) {
                if ($page >= self::MAX_PAGES) {
                    throw OsvApiException::invalidPayload('/v1/querybatch', 'слишком много страниц в ответе.');
                }

                $queries = [];
                $indexes = [];
                foreach ($pending as $index => $token) {
                    $package = $packages[$index];
                    $query = [
                        'package' => ['name' => $package->name, 'ecosystem' => $ecosystem->value],
                        'version' => $package->version,
                    ];
                    if (null !== $token) {
                        $query['page_token'] = $token;
                    }
                    $queries[] = $query;
                    $indexes[] = $index;
                }

                $results = $this->requestBatch($queries);

                $pending = [];
                foreach ($results as $position => $result) {
                    $index = $indexes[$position];
                    foreach ($result['ids'] as $id) {
                        $found[$index][$id] = true;
                    }
                    if (null !== $result['next_page_token']) {
                        $pending[$index] = $result['next_page_token'];
                    }
                }
            }
        }

        $ids = [];
        foreach ($found as $index => $set) {
            $ids[$index] = array_map('strval', array_keys($set));
        }

        return $ids;
    }

    /**
     * @throws OsvApiException
     */
    public function getVulnerability(string $id): OsvVulnerability
    {
        $endpoint = '/v1/vulns/'.rawurlencode($id);
        $data = $this->request('GET', $endpoint, [], 1);

        return $this->parseVulnerability($data, $endpoint);
    }

    /**
     * @param list<array<string, mixed>> $queries
     *
     * @return list<array{ids: list<string>, next_page_token: string|null}>
     */
    private function requestBatch(array $queries): array
    {
        $endpoint = '/v1/querybatch';
        $data = $this->request('POST', $endpoint, ['json' => ['queries' => $queries]], \count($queries));

        $results = $data['results'] ?? null;
        if (!\is_array($results) || !array_is_list($results) || \count($results) !== \count($queries)) {
            throw OsvApiException::invalidPayload($endpoint, 'число результатов не совпадает с числом запросов.');
        }

        $parsed = [];
        foreach ($results as $result) {
            if (!\is_array($result)) {
                throw OsvApiException::invalidPayload($endpoint, 'результат не является объектом.');
            }

            $ids = [];
            $vulns = $result['vulns'] ?? [];
            if (\is_array($vulns)) {
                foreach ($vulns as $vuln) {
                    if (\is_array($vuln) && isset($vuln['id']) && \is_string($vuln['id']) && '' !== $vuln['id']) {
                        $ids[] = $vuln['id'];
                    }
                }
            }

            $token = $result['next_page_token'] ?? null;
            $parsed[] = [
                'ids' => $ids,
                'next_page_token' => \is_string($token) && '' !== $token ? $token : null,
            ];
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function request(string $method, string $endpoint, array $options, int $packagesCount): array
    {
        $startedAt = hrtime(true);
        $context = ['method' => $method, 'endpoint' => $endpoint, 'packages' => $packagesCount];

        try {
            $response = $this->osvClient->request($method, $endpoint, $options);
            $status = $response->getStatusCode();
            $context['status'] = $status;
            $context['duration_ms'] = self::elapsedMs($startedAt);

            if ($status < 200 || $status >= 300) {
                $this->osvLogger->error('OSV request failed with HTTP status', $context);

                throw OsvApiException::badResponse($status, $endpoint);
            }

            $data = $response->toArray();
            $context['duration_ms'] = self::elapsedMs($startedAt);
            $this->osvLogger->info('OSV request completed', $context);

            return $data;
        } catch (HttpExceptionInterface $e) {
            $status = $e->getResponse()->getStatusCode();
            $this->osvLogger->error('OSV request failed with HTTP status', $context + [
                'status' => $status,
                'duration_ms' => self::elapsedMs($startedAt),
                'error' => $e->getMessage(),
            ]);

            throw OsvApiException::badResponse($status, $endpoint, $e);
        } catch (DecodingExceptionInterface $e) {
            $this->osvLogger->error('OSV response is not valid JSON', $context + [
                'duration_ms' => self::elapsedMs($startedAt),
                'error' => $e->getMessage(),
            ]);

            throw OsvApiException::invalidPayload($endpoint, 'ответ не является JSON.', $e);
        } catch (TransportExceptionInterface $e) {
            $this->osvLogger->error('OSV transport error', $context + [
                'duration_ms' => self::elapsedMs($startedAt),
                'error' => $e->getMessage(),
            ]);

            throw OsvApiException::fromTransport($endpoint, $e);
        }
    }

    /**
     * @param array<mixed> $data
     */
    private function parseVulnerability(array $data, string $endpoint): OsvVulnerability
    {
        $id = $data['id'] ?? null;
        if (!\is_string($id) || '' === $id) {
            throw OsvApiException::invalidPayload($endpoint, 'отсутствует поле "id".');
        }

        $aliases = [];
        if (isset($data['aliases']) && \is_array($data['aliases'])) {
            foreach ($data['aliases'] as $alias) {
                if (\is_string($alias) && '' !== $alias) {
                    $aliases[] = $alias;
                }
            }
        }

        $details = isset($data['details']) && \is_string($data['details']) && '' !== trim($data['details'])
            ? $data['details']
            : null;

        $summary = isset($data['summary']) && \is_string($data['summary']) ? trim($data['summary']) : '';
        if ('' === $summary) {
            $summary = null !== $details
                ? trim(mb_substr(trim($details), 0, self::SUMMARY_FROM_DETAILS_LENGTH))
                : $id;
        }
        $summary = mb_substr($summary, 0, self::SUMMARY_MAX_LENGTH);

        $severity = null;
        if (isset($data['database_specific']) && \is_array($data['database_specific'])
            && isset($data['database_specific']['severity']) && \is_string($data['database_specific']['severity'])
        ) {
            $severity = $data['database_specific']['severity'];
        }

        return new OsvVulnerability(
            id: $id,
            aliases: $aliases,
            summary: $summary,
            details: $details,
            severity: Severity::fromOsv($severity),
            fixedVersions: $this->extractFixedVersions($data['affected'] ?? null),
            publishedAt: self::parseDate($data['published'] ?? null),
            modifiedAt: self::parseDate($data['modified'] ?? null),
        );
    }

    /**
     * For each affected package: all "fixed" events of its SEMVER/ECOSYSTEM ranges, in order.
     *
     * @return array<string, list<string>>
     */
    private function extractFixedVersions(mixed $affected): array
    {
        if (!\is_array($affected)) {
            return [];
        }

        $fixed = [];
        foreach ($affected as $entry) {
            if (!\is_array($entry) || !isset($entry['package']) || !\is_array($entry['package'])) {
                continue;
            }
            $name = $entry['package']['name'] ?? null;
            if (!\is_string($name) || '' === $name) {
                continue;
            }
            if (!isset($entry['ranges']) || !\is_array($entry['ranges'])) {
                continue;
            }

            foreach ($entry['ranges'] as $range) {
                if (!\is_array($range) || !\in_array($range['type'] ?? null, ['SEMVER', 'ECOSYSTEM'], true)) {
                    continue;
                }
                if (!isset($range['events']) || !\is_array($range['events'])) {
                    continue;
                }
                foreach ($range['events'] as $event) {
                    if (\is_array($event) && isset($event['fixed']) && \is_string($event['fixed']) && '' !== $event['fixed']
                        && !\in_array($event['fixed'], $fixed[$name] ?? [], true)
                    ) {
                        $fixed[$name][] = $event['fixed'];
                    }
                }
            }
        }

        return $fixed;
    }

    private static function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private static function elapsedMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
