<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\PackageRef;
use App\Enum\Ecosystem;
use App\Exception\InvalidLockfileException;
use App\Service\LockfileParser;
use PHPUnit\Framework\TestCase;

final class LockfileParserTest extends TestCase
{
    private LockfileParser $parser;

    protected function setUp(): void
    {
        $this->parser = new LockfileParser();
    }

    public function testComposerParsesPackagesAndDevPackages(): void
    {
        $packages = $this->parser->parse($this->json([
            'packages' => [
                ['name' => 'guzzlehttp/guzzle', 'version' => '6.5.0'],
            ],
            'packages-dev' => [
                ['name' => 'phpunit/phpunit', 'version' => '9.5.0'],
            ],
        ]), Ecosystem::Packagist);

        self::assertSame(['guzzlehttp/guzzle@6.5.0' => false, 'phpunit/phpunit@9.5.0' => true], $this->map($packages));
    }

    public function testComposerStripsVersionPrefixV(): void
    {
        $packages = $this->parser->parse($this->json([
            'packages' => [
                ['name' => 'symfony/console', 'version' => 'v5.4.0'],
                ['name' => 'psr/log', 'version' => '1.1.4'],
            ],
        ]), Ecosystem::Packagist);

        self::assertSame(['symfony/console@5.4.0' => false, 'psr/log@1.1.4' => false], $this->map($packages));
    }

    public function testComposerSkipsBranchVersions(): void
    {
        $packages = $this->parser->parse($this->json([
            'packages' => [
                ['name' => 'acme/branch', 'version' => 'dev-main'],
                ['name' => 'acme/master', 'version' => 'dev-master'],
                ['name' => 'psr/log', 'version' => '1.1.4'],
            ],
        ]), Ecosystem::Packagist);

        self::assertSame(['psr/log@1.1.4' => false], $this->map($packages));
    }

    public function testComposerDeduplicatesAndProductionWinsOverDev(): void
    {
        $packages = $this->parser->parse($this->json([
            'packages' => [
                ['name' => 'psr/log', 'version' => '1.1.4'],
                ['name' => 'psr/log', 'version' => '1.1.4'],
            ],
            'packages-dev' => [
                ['name' => 'psr/log', 'version' => '1.1.4'],
                ['name' => 'psr/log', 'version' => '3.0.0'],
            ],
        ]), Ecosystem::Packagist);

        self::assertCount(2, $packages);
        self::assertSame(['psr/log@1.1.4' => false, 'psr/log@3.0.0' => true], $this->map($packages));
    }

    public function testComposerFixtureFile(): void
    {
        $content = (string) file_get_contents(__DIR__.'/../../Fixtures/lockfiles/composer.lock');

        $packages = $this->parser->parse($content, Ecosystem::Packagist);

        self::assertSame([
            'guzzlehttp/guzzle@6.5.0' => false,
            'symfony/console@5.4.0' => false,
            'psr/log@1.1.4' => false,
            'phpunit/phpunit@9.5.0' => true,
        ], $this->map($packages));
    }

    public function testNpmV3NestedModulesDevFlagAndRootIsSkipped(): void
    {
        $packages = $this->parser->parse($this->json([
            'name' => 'demo',
            'lockfileVersion' => 3,
            'packages' => [
                '' => ['name' => 'demo', 'version' => '1.0.0'],
                'node_modules/a' => ['version' => '1.0.0'],
                'node_modules/b' => ['version' => '2.0.0', 'dev' => true],
                'node_modules/a/node_modules/c' => ['version' => '3.0.0'],
                'node_modules/@scope/pkg' => ['version' => '4.0.0'],
            ],
        ]), Ecosystem::Npm);

        self::assertSame([
            'a@1.0.0' => false,
            'b@2.0.0' => true,
            'c@3.0.0' => false,
            '@scope/pkg@4.0.0' => false,
        ], $this->map($packages));
    }

    public function testNpmV2IsSupportedAndDeduplicatesWithProductionPriority(): void
    {
        $packages = $this->parser->parse($this->json([
            'lockfileVersion' => 2,
            'packages' => [
                '' => ['name' => 'demo'],
                'node_modules/x/node_modules/c' => ['version' => '3.0.0', 'dev' => true],
                'node_modules/y/node_modules/c' => ['version' => '3.0.0'],
                'node_modules/z/node_modules/c' => ['version' => '3.0.0', 'dev' => true],
            ],
            'dependencies' => [],
        ]), Ecosystem::Npm);

        self::assertSame(['c@3.0.0' => false], $this->map($packages));
    }

    public function testNpmSkipsWorkspaceLinksAndLocalFolders(): void
    {
        $packages = $this->parser->parse($this->json([
            'lockfileVersion' => 3,
            'packages' => [
                '' => ['name' => 'root'],
                'packages/local' => ['version' => '0.0.1'],
                'node_modules/local' => ['resolved' => 'packages/local', 'link' => true],
                'node_modules/left-pad' => ['version' => '1.3.0'],
            ],
        ]), Ecosystem::Npm);

        self::assertSame(['left-pad@1.3.0' => false], $this->map($packages));
    }

    public function testNpmFixtureFile(): void
    {
        $content = (string) file_get_contents(__DIR__.'/../../Fixtures/lockfiles/package-lock.json');

        $packages = $this->parser->parse($content, Ecosystem::Npm);

        // lodash@4.17.20 встречается как production и как вложенный dev — остаётся production.
        self::assertSame([
            'lodash@4.17.20' => false,
            '@scope/pkg@3.0.0' => false,
            'vite@5.0.0' => true,
            'esbuild@0.19.0' => true,
        ], $this->map($packages));
    }

    public function testNpmLockfileVersion1IsRejected(): void
    {
        $this->assertInvalid(
            $this->json(['lockfileVersion' => 1, 'dependencies' => ['a' => ['version' => '1.0.0']]]),
            Ecosystem::Npm,
            InvalidLockfileException::REASON_UNSUPPORTED_VERSION,
        );
    }

    public function testNpmWithoutLockfileVersionIsRejected(): void
    {
        $this->assertInvalid(
            $this->json(['packages' => ['node_modules/a' => ['version' => '1.0.0']]]),
            Ecosystem::Npm,
            InvalidLockfileException::REASON_INVALID_STRUCTURE,
        );
    }

    /**
     * @return iterable<string, array{string, Ecosystem}>
     */
    public static function brokenJsonProvider(): iterable
    {
        yield 'composer, обрезанный JSON' => ['{"packages": [', Ecosystem::Packagist];
        yield 'npm, не JSON' => ['это не json', Ecosystem::Npm];
        yield 'composer, пустая строка' => ['', Ecosystem::Packagist];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('brokenJsonProvider')]
    public function testBrokenJsonIsRejected(string $content, Ecosystem $ecosystem): void
    {
        $this->assertInvalid($content, $ecosystem, InvalidLockfileException::REASON_INVALID_JSON);
    }

    public function testJsonListIsRejectedAsInvalidStructure(): void
    {
        $this->assertInvalid('[1, 2, 3]', Ecosystem::Packagist, InvalidLockfileException::REASON_INVALID_STRUCTURE);
    }

    public function testComposerWithoutPackagesKeyIsInvalidStructure(): void
    {
        $this->assertInvalid($this->json(['foo' => 'bar']), Ecosystem::Packagist, InvalidLockfileException::REASON_INVALID_STRUCTURE);
    }

    public function testComposerPackageWithoutVersionIsInvalidStructure(): void
    {
        $this->assertInvalid(
            $this->json(['packages' => [['name' => 'psr/log']]]),
            Ecosystem::Packagist,
            InvalidLockfileException::REASON_INVALID_STRUCTURE,
        );
    }

    public function testComposerEmptyPackageListIsRejected(): void
    {
        $this->assertInvalid(
            $this->json(['packages' => [], 'packages-dev' => []]),
            Ecosystem::Packagist,
            InvalidLockfileException::REASON_NO_PACKAGES,
        );
    }

    public function testNpmOnlyRootPackageIsRejectedAsEmpty(): void
    {
        $this->assertInvalid(
            $this->json(['lockfileVersion' => 3, 'packages' => ['' => ['name' => 'demo']]]),
            Ecosystem::Npm,
            InvalidLockfileException::REASON_NO_PACKAGES,
        );
    }

    public function testComposerListWithOnlyBranchVersionsIsRejectedAsEmpty(): void
    {
        $this->assertInvalid(
            $this->json(['packages' => [['name' => 'acme/x', 'version' => 'dev-main']]]),
            Ecosystem::Packagist,
            InvalidLockfileException::REASON_NO_PACKAGES,
        );
    }

    private function assertInvalid(string $content, Ecosystem $ecosystem, string $expectedReason): void
    {
        try {
            $this->parser->parse($content, $ecosystem);
        } catch (InvalidLockfileException $e) {
            self::assertSame($expectedReason, $e->getReason());
            self::assertNotSame('', $e->getMessage());

            return;
        }

        self::fail('Ожидалось InvalidLockfileException с причиной '.$expectedReason);
    }

    /**
     * @param array<mixed> $data
     */
    private function json(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<PackageRef> $packages
     *
     * @return array<string, bool> "name@version" => isDev
     */
    private function map(array $packages): array
    {
        $result = [];
        foreach ($packages as $package) {
            $result[$package->key()] = $package->isDev;
        }

        return $result;
    }
}
