<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Dependency;
use App\Entity\Project;
use App\Enum\Ecosystem;
use App\Enum\ScanStatus;
use App\Tests\Support\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;

final class ProjectCreateTest extends WebTestCase
{
    use TestDataTrait;

    private const COMPOSER_LOCK = __DIR__.'/../Fixtures/lockfiles/composer.lock';

    public function testProjectIsCreatedFromLockfileAndScanIsQueued(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/projects/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Создать и просканировать')->form([
            'project[name]' => 'Мой магазин',
            'project[description]' => 'Бэкенд интернет-магазина',
            'project[ecosystem]' => Ecosystem::Packagist->value,
        ]);
        $this->attachLockfile($form, self::COMPOSER_LOCK);
        $client->submit($form);

        self::assertResponseRedirects();
        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#/projects/\d+$#', $location);

        $project = $this->entityManager()->getRepository(Project::class)->findOneBy(['name' => 'Мой магазин']);
        self::assertInstanceOf(Project::class, $project);
        self::assertSame($user->getId(), $project->getOwner()?->getId());
        self::assertSame(Ecosystem::Packagist, $project->getEcosystem());
        self::assertSame(ScanStatus::Pending, $project->getScanStatus());
        self::assertSame('Бэкенд интернет-магазина', $project->getDescription());
        self::assertStringEndsWith('/projects/'.$project->getId(), $location);

        // guzzle, symfony/console, psr/log (prod) + phpunit (dev); dev-main пропущен, psr/log не дублируется
        $dependencies = $this->entityManager()->getRepository(Dependency::class)->findBy(['project' => $project]);
        $found = [];
        foreach ($dependencies as $dependency) {
            $found[$dependency->getName().'@'.$dependency->getVersion()] = $dependency->isDev();
        }
        ksort($found);
        self::assertSame([
            'guzzlehttp/guzzle@6.5.0' => false,
            'phpunit/phpunit@9.5.0' => true,
            'psr/log@1.1.4' => false,
            'symfony/console@5.4.0' => false,
        ], $found);

        $messages = $this->sentScanMessages();
        self::assertCount(1, $messages);
        self::assertSame($project->getId(), $messages[0]->projectId);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testInvalidLockfileShowsErrorAndCreatesNoProject(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $broken = tempnam(sys_get_temp_dir(), 'depguard-broken-');
        self::assertNotFalse($broken);
        file_put_contents($broken, '{"packages": [');

        try {
            $crawler = $client->request('GET', '/projects/new');
            $form = $crawler->selectButton('Создать и просканировать')->form([
                'project[name]' => 'Битый проект',
                'project[ecosystem]' => Ecosystem::Packagist->value,
            ]);
            $this->attachLockfile($form, $broken);
            $client->submit($form);
        } finally {
            unlink($broken);
        }

        self::assertFalse($client->getResponse()->isRedirect());
        self::assertSelectorTextContains('body', 'не является корректным JSON');
        self::assertNull($this->entityManager()->getRepository(Project::class)->findOneBy(['name' => 'Битый проект']));
        self::assertSame([], $this->sentScanMessages());
    }

    private function attachLockfile(Form $form, string $path): void
    {
        $field = $form['project[lockfile]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
    }

    public function testNewProjectPageRequiresLogin(): void
    {
        $client = static::createClient();

        $client->request('GET', '/projects/new');

        self::assertResponseRedirects('/login');
    }

    public function testForeignProjectPageIsForbidden(): void
    {
        $client = static::createClient();
        $project = $this->createProject($this->createUser());
        $client->loginUser($this->createUser());

        $client->request('GET', '/projects/'.$project->getId());

        self::assertResponseStatusCodeSame(403);
    }
}
