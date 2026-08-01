<?php

namespace RequirementsAsCode\Tests;

use RequirementsAsCode\Scanner\FeatureScanner;
use RequirementsAsCode\Scanner\JUnitResults;
use RequirementsAsCode\Scanner\RequirementScanner;

trait FixtureFactory
{
    private static function packageRoot(): string
    {
        return \dirname(__DIR__);
    }

    private static function projectFixture(): string
    {
        return self::packageRoot().'/fixtures/project';
    }

    private static function projectRequirementScanner(): RequirementScanner
    {
        return new RequirementScanner(self::projectFixture(), 'src', 'RacFixtures\\', 'tests', 'RacFixtures\\Tests\\');
    }

    private static function projectFeatureScanner(string $featuresDir = 'features'): FeatureScanner
    {
        return new FeatureScanner(self::projectFixture(), $featuresDir, 'REQ-');
    }

    private static function junit(): JUnitResults
    {
        return new JUnitResults();
    }

    /**
     * @return list<string>
     */
    private static function junitPaths(): array
    {
        return [
            self::projectFixture().'/junit/behat.xml',
            self::projectFixture().'/junit/phpunit.xml',
        ];
    }
}
