<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Enum\Ecosystem;
use App\Service\LockfileParser;
use App\Validator\ValidLockfile;
use App\Validator\ValidLockfileValidator;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ValidLockfileValidator>
 */
final class ValidLockfileValidatorTest extends ConstraintValidatorTestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ValidLockfileValidator(new LockfileParser());
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function testNullAndEmptyStringAreIgnored(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Packagist);

        $this->validator->validate(null, $constraint);
        $this->validator->validate('', $constraint);

        $this->assertNoViolation();
    }

    public function testValidComposerFilePasses(): void
    {
        $file = new File(__DIR__.'/../../Fixtures/lockfiles/composer.lock');

        $this->validator->validate($file, new ValidLockfile(ecosystem: Ecosystem::Packagist));

        $this->assertNoViolation();
    }

    public function testValidNpmFilePasses(): void
    {
        $file = new File(__DIR__.'/../../Fixtures/lockfiles/package-lock.json');

        $this->validator->validate($file, new ValidLockfile(ecosystem: Ecosystem::Npm));

        $this->assertNoViolation();
    }

    public function testValidRawStringPasses(): void
    {
        $this->validator->validate(
            '{"packages":[{"name":"psr/log","version":"1.1.4"}]}',
            new ValidLockfile(ecosystem: Ecosystem::Packagist),
        );

        $this->assertNoViolation();
    }

    public function testTooLargeFileIsRejected(): void
    {
        $constraint = new ValidLockfile(maxSize: 50, ecosystem: Ecosystem::Packagist);
        $file = $this->tempFile(str_repeat('x', 200));

        $this->validator->validate($file, $constraint);

        $violation = $this->singleViolation();
        self::assertSame($constraint->tooLargeMessage, $violation->getMessageTemplate());
        self::assertSame('200 Б', $violation->getParameters()['{{ size }}'] ?? null);
        self::assertSame('50 Б', $violation->getParameters()['{{ limit }}'] ?? null);
    }

    public function testTooLargeStringIsRejected(): void
    {
        $constraint = new ValidLockfile(maxSize: 10, ecosystem: Ecosystem::Packagist);

        $this->validator->validate('{"packages":[{"name":"a","version":"1"}]}', $constraint);

        self::assertSame($constraint->tooLargeMessage, $this->singleViolation()->getMessageTemplate());
    }

    public function testBrokenJsonIsRejected(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Packagist);

        $this->validator->validate($this->tempFile('{"packages": ['), $constraint);

        self::assertSame($constraint->invalidJsonMessage, $this->singleViolation()->getMessageTemplate());
    }

    public function testWrongStructureIsRejected(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Packagist);

        $this->validator->validate($this->tempFile('{"foo": "bar"}'), $constraint);

        $violation = $this->singleViolation();
        self::assertSame($constraint->invalidStructureMessage, $violation->getMessageTemplate());
        self::assertSame(Ecosystem::Packagist->label(), $violation->getParameters()['{{ ecosystem }}'] ?? null);
    }

    public function testNpmLockfileVersion1IsRejectedWithDedicatedMessage(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Npm);

        $this->validator->validate($this->tempFile('{"lockfileVersion": 1, "dependencies": {}}'), $constraint);

        self::assertSame($constraint->unsupportedVersionMessage, $this->singleViolation()->getMessageTemplate());
    }

    public function testLockfileWithoutPackagesIsRejected(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Packagist);

        $this->validator->validate($this->tempFile('{"packages": [], "packages-dev": []}'), $constraint);

        self::assertSame($constraint->noPackagesMessage, $this->singleViolation()->getMessageTemplate());
    }

    public function testComposerFileValidatedAsNpmIsRejected(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Npm);

        $this->validator->validate(new File(__DIR__.'/../../Fixtures/lockfiles/composer.lock'), $constraint);

        $this->singleViolation();
    }

    public function testUnreadableFileIsRejected(): void
    {
        $constraint = new ValidLockfile(ecosystem: Ecosystem::Packagist);
        $file = $this->tempFile('{"packages": []}');
        $path = $file->getPathname();

        // Файл исчезает между созданием объекта File и проверкой.
        unlink($path);

        // File::getSize() на отсутствующем файле бросает RuntimeException — валидатор превращает его в нарушение.
        $this->validator->validate($file, $constraint);

        self::assertSame($constraint->unreadableMessage, $this->singleViolation()->getMessageTemplate());
    }

    public function testUnexpectedValueTypeThrows(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(123, new ValidLockfile(ecosystem: Ecosystem::Packagist));
    }

    private function tempFile(string $content): File
    {
        $path = tempnam(sys_get_temp_dir(), 'depguard-lock-');
        self::assertNotFalse($path);
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return new File($path);
    }

    private function singleViolation(): ConstraintViolationInterface
    {
        self::assertCount(1, $this->context->getViolations());

        return $this->context->getViolations()->get(0);
    }
}
