<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Dependency;
use App\Entity\Vulnerability;
use App\Enum\Severity;
use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicAdvisoryTest extends WebTestCase
{
    use TestDataTrait;

    public function testGuestCanSearchByAliasAndSeeFirstObservedOrder(): void
    {
        $client = static::createClient();
        $older = (new Vulnerability(new \DateTimeImmutable('2026-10-01')))
            ->setOsvId('GHSA-older-advisory')
            ->setSummary('Older advisory')
            ->setAliases(['CVE-2026-1234'])
            ->setFetchedAt(new \DateTimeImmutable('2026-12-01'));
        $newer = (new Vulnerability(new \DateTimeImmutable('2026-11-01')))
            ->setOsvId('GHSA-newer-advisory')
            ->setSummary('Newer advisory');

        $entityManager = $this->entityManager();
        $entityManager->persist($older);
        $entityManager->persist($newer);
        $entityManager->flush();

        $page = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame([
            '/vulnerabilities/GHSA-newer-advisory',
            '/vulnerabilities/GHSA-older-advisory',
        ], $page->filter('.advisory-entry__link')->extract(['href']));

        $client->request('GET', '/?q=cve-2026-1234');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.advisory-list', 'GHSA-older-advisory');
        self::assertSelectorTextNotContains('.advisory-list', 'GHSA-newer-advisory');

        $client->request('GET', '/?q=%25');
        self::assertSelectorExists('.advisory-empty');
    }

    public function testGuestReportRendersDefensiveMarkdownAndKeepsProjectDataPrivate(): void
    {
        $client = static::createClient();
        $advisory = (new Vulnerability(new \DateTimeImmutable('2026-10-05')))
            ->setOsvId('GHSA-public-advisory')
            ->setSummary('Public advisory summary')
            ->setSeverity(Severity::High)
            ->setDetails(<<<'MARKDOWN'
                A dependency issue affects users with **optional features** enabled.

                ## Impact

                Untrusted input can interrupt a build.

                1. REPRODUCTION_LIST_MARKER
                2. SECOND_LIST_MARKER

                ## Affected versions

                - `example/package` versions before 2.3.4.

                ## Proof of concept

                Unpublished reproduction text.

                ## Patches

                Upgrade to **2.3.4**.

                - Apply the vendor update for `example/package`.
                - Restart your build.

                ![External image](https://example.invalid/image)

                <script>INERT_HTML_MARKER</script>

                ```text
                CODE_BLOCK_MARKER
                ```
                MARKDOWN);

        $owner = $this->createUser('private-account@example.com');
        $project = $this->createProject($owner, 'Private project marker');
        $dependency = (new Dependency())->setName('private-package/marker')->setVersion('1.0.0');
        $project->addDependency($dependency);
        $dependency->addVulnerability($advisory);

        $entityManager = $this->entityManager();
        $entityManager->persist($advisory);
        $entityManager->flush();

        $client->request('GET', '/vulnerabilities/GHSA-public-advisory');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Public advisory summary');
        self::assertSelectorTextContains('[aria-labelledby="advisory-impact"] strong', 'optional features');
        self::assertSelectorTextContains('[aria-labelledby="advisory-impact"]', 'Untrusted input can interrupt a build.');
        self::assertSelectorTextContains('[aria-labelledby="advisory-affected"] li code', 'example/package');
        self::assertSelectorTextContains('[aria-labelledby="advisory-remediation"] strong', '2.3.4');
        self::assertSelectorTextContains('[aria-labelledby="advisory-remediation"] li code', 'example/package');
        self::assertSelectorNotExists('.advisory-markdown img, .advisory-markdown script, .advisory-markdown pre');
        foreach (['private-account@example.com', 'Private project marker', 'private-package/marker', 'Unpublished reproduction text', 'REPRODUCTION_LIST_MARKER', 'SECOND_LIST_MARKER', 'INERT_HTML_MARKER', 'CODE_BLOCK_MARKER'] as $hidden) {
            self::assertSelectorTextNotContains('main', $hidden);
        }

        $client->request('GET', '/projects/'.$project->getId());
        self::assertResponseRedirects('/login');
        $client->request('GET', '/vulnerabilities/GHSA-missing');
        self::assertResponseStatusCodeSame(404);
    }
}
