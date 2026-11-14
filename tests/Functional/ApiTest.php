<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ScanStatus;
use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class ApiTest extends WebTestCase
{
    use TestDataTrait;

    public function testAnonymousGetsJson401(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/projects');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $data = $this->decodeJson((string) $client->getResponse()->getContent());
        self::assertArrayHasKey('error', $data);
    }

    public function testAnonymousPostGetsJson401NotCsrfError(): void
    {
        $client = static::createClient();

        $client->request('POST', '/api/projects/1/scan');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    public function testForeignProjectIsForbiddenAsJson(): void
    {
        $client = static::createClient();
        $project = $this->createProject($this->createUser());
        $client->loginUser($this->createUser());

        foreach (['/api/projects/%d', '/api/projects/%d/vulnerabilities', '/api/projects/%d/scan-status'] as $pattern) {
            $client->request('GET', sprintf($pattern, $project->getId()));

            self::assertResponseStatusCodeSame(403, $pattern);
            self::assertResponseHeaderSame('Content-Type', 'application/json');
            self::assertArrayHasKey('error', $this->decodeJson((string) $client->getResponse()->getContent()));
        }
    }

    public function testUnknownProjectIsNotFoundAsJson(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('GET', '/api/projects/999999');

        self::assertResponseStatusCodeSame(404);
        self::assertArrayHasKey('error', $this->decodeJson((string) $client->getResponse()->getContent()));
    }

    public function testProjectListHasExpectedStructureAndContainsOnlyOwnProjects(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user, 'Мой проект', ScanStatus::Done, 42);
        $this->createProject($this->createUser(), 'Чужой проект');
        $client->loginUser($user);

        $client->request('GET', '/api/projects');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $data = $this->decodeJson((string) $client->getResponse()->getContent());
        self::assertCount(1, $data);

        $item = $data[0];
        self::assertIsArray($item);
        foreach (['id', 'name', 'ecosystem', 'ecosystemLabel', 'scanStatus', 'scanStatusLabel', 'riskScore', 'grade', 'lastScannedAt', 'dependenciesCount', 'vulnerabilities'] as $key) {
            self::assertArrayHasKey($key, $item);
        }
        self::assertSame($project->getId(), $item['id']);
        self::assertSame('Мой проект', $item['name']);
        self::assertSame('Packagist', $item['ecosystem']);
        self::assertSame('done', $item['scanStatus']);
        self::assertSame(42, $item['riskScore']);
        self::assertSame('C', $item['grade']);
        self::assertSame(2, $item['dependenciesCount']);
        self::assertSame(
            ['CRITICAL' => 0, 'HIGH' => 0, 'MEDIUM' => 0, 'LOW' => 0, 'UNKNOWN' => 0],
            $item['vulnerabilities'],
        );
    }

    public function testProjectListIsEmptyArrayForNewUser(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('GET', '/api/projects');

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->decodeJson((string) $client->getResponse()->getContent()));
    }

    public function testOwnProjectDetailsAreAvailable(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user);
        $client->loginUser($user);

        $client->request('GET', '/api/projects/'.$project->getId());

        self::assertResponseIsSuccessful();
        $data = $this->decodeJson((string) $client->getResponse()->getContent());
        self::assertSame($project->getId(), $data['id'] ?? null);
    }

    public function testScanWithoutCsrfTokenIsForbidden(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user);
        $client->loginUser($user);

        $client->request('POST', '/api/projects/'.$project->getId().'/scan');

        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame([], $this->sentScanMessages());
    }

    public function testScanWithWrongCsrfTokenIsForbidden(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user);
        $client->loginUser($user);

        $client->request('POST', '/api/projects/'.$project->getId().'/scan', [], [], ['HTTP_X_CSRF_TOKEN' => 'not-a-valid-token']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->sentScanMessages());
    }

    public function testScanWithCsrfTokenFromPageIsAccepted(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user);
        $client->loginUser($user);

        $token = $this->csrfTokenFromDashboard($client);
        $client->request('POST', '/api/projects/'.$project->getId().'/scan', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);

        self::assertResponseStatusCodeSame(202);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame('pending', $this->decodeJson((string) $client->getResponse()->getContent())['status'] ?? null);

        $messages = $this->sentScanMessages();
        self::assertCount(1, $messages);
        self::assertSame($project->getId(), $messages[0]->projectId);
    }

    public function testScanOfRunningProjectIsConflict(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $project = $this->createProject($user, status: ScanStatus::Running);
        $client->loginUser($user);

        $token = $this->csrfTokenFromDashboard($client);
        $client->request('POST', '/api/projects/'.$project->getId().'/scan', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame([], $this->sentScanMessages());
    }

    public function testScanOfForeignProjectIsForbiddenEvenWithValidToken(): void
    {
        $client = static::createClient();
        $project = $this->createProject($this->createUser());
        $client->loginUser($this->createUser());

        $token = $this->csrfTokenFromDashboard($client);
        $client->request('POST', '/api/projects/'.$project->getId().'/scan', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->sentScanMessages());
    }

    /**
     * Токен, который Vue-остров берёт из data-csrf-token на странице дашборда.
     */
    private function csrfTokenFromDashboard(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();

        $token = $crawler->filter('#dashboard-app')->attr('data-csrf-token');
        self::assertIsString($token);
        self::assertNotSame('', $token);

        return $token;
    }
}
