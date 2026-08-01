<?php

namespace RequirementsAsCode\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Scanner\RequirementScanner;
use RequirementsAsCode\Tests\FixtureFactory;

#[Verifies('RAC-001')]
final class RequirementScannerTest extends TestCase
{
    use FixtureFactory;

    public function testCollectsRequirementsWithMetadata(): void
    {
        $scan = self::projectRequirementScanner()->scan();
        $requirements = $scan['requirements'];

        self::assertSame(['REQ-001', 'REQ-002', 'REQ-003', 'REQ-004'], array_keys($requirements));
        self::assertSame('1.1', $requirements['REQ-001']['section']);
        self::assertSame(['Valid login works'], $requirements['REQ-001']['criteria']);
        self::assertTrue($requirements['REQ-001']['isDefinition']);
        self::assertSame('automated', $requirements['REQ-001']['verification']);
        self::assertFalse($requirements['REQ-001']['planned']);
        self::assertTrue($requirements['REQ-003']['planned']);
        self::assertSame('manual', $requirements['REQ-004']['verification']);
    }

    public function testSowSectionAliasStillPopulatesSection(): void
    {
        $requirements = self::projectRequirementScanner()->scan()['requirements'];

        self::assertSame('2.2', $requirements['REQ-002']['section']);
    }

    public function testCollectsSatisfiesAndVerifiesMarkers(): void
    {
        $scan = self::projectRequirementScanner()->scan();

        self::assertSame(['RacFixtures\Service\AnnotatedService'], $scan['requirements']['REQ-001']['satisfiedBy']);
        self::assertSame(
            [['class' => 'RacFixtures\Tests\SomeTest', 'method' => null]],
            $scan['requirements']['REQ-002']['verifiedBy'],
        );
        self::assertArrayHasKey('REQ-998', $scan['danglingSatisfies']);
        self::assertSame(['RacFixtures\Service\AnnotatedService::danglingMarker'], $scan['danglingSatisfies']['REQ-998']);
        self::assertArrayHasKey('REQ-997', $scan['danglingVerifies']);
    }

    public function testDetectsDuplicateIds(): void
    {
        $scanner = new RequirementScanner(self::packageRoot().'/fixtures/dup', 'src', 'RacDup\\', 'missing-tests', 'RacDup\\Tests\\');
        $scan = $scanner->scan();

        self::assertCount(1, $scan['duplicates']);
        self::assertSame('REQ-201', $scan['duplicates'][0][0]);
    }

    public function testSkipsClasslessFilesAndMissingDirs(): void
    {
        // The fixture tests/ tree contains a classless bootstrap.php; the dup tree
        // has no tests dir at all. Neither may crash the scan.
        $scan = self::projectRequirementScanner()->scan();
        self::assertNotEmpty($scan['requirements']);
    }
}
