<?php

namespace RequirementsAsCode\Tests\Scanner;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Tests\FixtureFactory;

#[Verifies('RAC-001')]
final class JUnitResultsTest extends TestCase
{
    use FixtureFactory;

    public function testBehatResultsKeyByScenarioTitle(): void
    {
        $results = self::junit()->read([self::projectFixture().'/junit/behat.xml']);

        self::assertSame('passed', $results['byScenario']['Valid login works']);
        self::assertSame([], $results['byTest']);
    }

    public function testPhpunitResultsKeyByFqcnAndMethod(): void
    {
        $results = self::junit()->read([self::projectFixture().'/junit/phpunit.xml']);

        self::assertSame([], $results['byScenario']);
        self::assertContains('passed', $results['byTest']['RacFixtures\Tests\SomeTest']);
        self::assertContains('failed', $results['byTest']['RacFixtures\Tests\SomeTest']);
        self::assertSame(['passed'], $results['byTest']['RacFixtures\Tests\SomeTest::testRuns']);
        // Data-provider suffix is stripped onto the method key.
        self::assertSame(['passed'], $results['byTest']['RacFixtures\Tests\SomeTest::testWithProvider']);
        self::assertSame(['failed'], $results['byTest']['RacFixtures\Tests\SomeTest::testFails']);
    }

    public function testDirectoryAndMultiplePathsMerge(): void
    {
        $results = self::junit()->read([self::projectFixture().'/junit']);

        self::assertNotEmpty($results['byScenario']);
        self::assertNotEmpty($results['byTest']);
    }

    public function testMissingPathIsIgnored(): void
    {
        $results = self::junit()->read(['/nonexistent/junit.xml']);

        self::assertSame(['byScenario' => [], 'byTest' => []], $results);
    }
}
