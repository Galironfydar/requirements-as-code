<?php

namespace RequirementsAsCode\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Scanner\FeatureScanner;
use RequirementsAsCode\Tests\FixtureFactory;

#[Verifies('RAC-001')]
final class FeatureScannerTest extends TestCase
{
    use FixtureFactory;

    public function testScenariosCarryMergedRequirementTags(): void
    {
        $scenarios = self::projectFeatureScanner()->scan();

        self::assertCount(2, $scenarios);
        self::assertSame('Valid login works', $scenarios[0]['scenario']);
        self::assertSame(['REQ-001'], $scenarios[0]['requirementIds']);
        self::assertSame('features/covered.feature', $scenarios[0]['featureFile']);
        self::assertGreaterThan(1, $scenarios[0]['line']);

        // Feature-level tag applies; the non-prefixed @extra tag is filtered out.
        self::assertSame(['REQ-001'], $scenarios[1]['requirementIds']);
    }

    public function testUntaggedAndDanglingFeatures(): void
    {
        $scenarios = self::projectFeatureScanner('features-bad')->scan();

        $byFeature = array_column($scenarios, 'requirementIds', 'scenario');
        self::assertSame(['REQ-999'], $byFeature['Points at a ghost requirement']);
        self::assertSame([], $byFeature['Nobody claimed this']);
    }

    public function testMissingFeaturesDirYieldsEmpty(): void
    {
        self::assertSame([], self::projectFeatureScanner('no-such-dir')->scan());
    }

    public function testTagPrefixIsConfigurable(): void
    {
        $scanner = new FeatureScanner(self::projectFixture(), 'features', 'PM-');
        foreach ($scanner->scan() as $scenario) {
            self::assertSame([], $scenario['requirementIds']);
        }
    }
}
