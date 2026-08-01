<?php

namespace RequirementsAsCode\Tests;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Scanner\RequirementScanner;

/**
 * The package dogfoods its own attributes: every RAC-* requirement declared under
 * tests/Requirements must be verified by at least one #[Verifies]-annotated test
 * in this suite. Same discipline we ask of consumers.
 */
final class SelfAuditTest extends TestCase
{
    use FixtureFactory;

    public function testEveryPackageRequirementIsVerified(): void
    {
        $scanner = new RequirementScanner(
            self::packageRoot(),
            'tests/Requirements',
            'RequirementsAsCode\\Tests\\Requirements\\',
            'tests',
            'RequirementsAsCode\\Tests\\',
        );
        $scan = $scanner->scan();

        self::assertNotEmpty($scan['requirements']);
        foreach ($scan['requirements'] as $id => $requirement) {
            self::assertNotEmpty(
                $requirement['verifiedBy'],
                \sprintf('%s (%s) has no #[Verifies] test in the package suite', $id, $requirement['title']),
            );
        }
        self::assertSame([], $scan['duplicates']);
        self::assertSame([], $scan['danglingVerifies']);
    }
}
