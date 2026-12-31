<?php

declare(strict_types=1);

namespace XoopsModules\DevOps\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Baseline smoke test.
 *
 * Proves the DevOps baseline passes its own quality gate on an empty module:
 * Composer autoload resolves and PHPUnit executes at least one test (so `composer qa`
 * exits 0 before any real code exists). Also exercises the RequiresXoops integration
 * helper. Adopters replace/extend this with real unit tests in tests/Unit/.
 */
final class BaselineTest extends TestCase
{
    use \RequiresXoops;

    public function testComposerAutoloadResolves(): void
    {
        self::assertTrue(class_exists(TestCase::class));
        foreach (['25x', '27x', '28x', '40x'] as $id) {
            $file = __DIR__ . '/../../profiles/' . $id . '/profile.json';
            /** @var array{php:string,matrix:list<string>} $profile */
            $profile = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($profile['php'], $profile['matrix'][0]);
            self::assertContains('8.6', $profile['matrix']);
        }
    }

    public function testRequiresXoopsSkipsWithoutRuntime(): void
    {
        // Self-skips in unit-only mode; only reached when a XOOPS runtime is booted.
        $this->requiresXoops();

        self::assertTrue(function_exists('xoops_load'));
    }
}
