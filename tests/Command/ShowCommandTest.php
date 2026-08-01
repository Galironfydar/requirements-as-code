<?php

namespace RequirementsAsCode\Tests\Command;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Command\ShowCommand;
use RequirementsAsCode\Tests\FixtureFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Verifies('RAC-003')]
final class ShowCommandTest extends TestCase
{
    use FixtureFactory;

    private function tester(): CommandTester
    {
        return new CommandTester(new ShowCommand(
            self::projectRequirementScanner(),
            self::projectFeatureScanner(),
            self::junit(),
            'REQ-%03d',
        ));
    }

    public function testShowsFullChainWithResults(): void
    {
        $tester = $this->tester();
        $exit = $tester->execute(['id' => 'REQ-001', '--junit' => self::junitPaths()]);

        self::assertSame(Command::SUCCESS, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('Covered login', $display);
        self::assertStringContainsString('1.1', $display);
        self::assertStringContainsString('Valid login works', $display);
        self::assertStringContainsString('passed', $display);
        self::assertStringContainsString('AnnotatedService', $display);
    }

    public function testBareNumberIsNormalised(): void
    {
        $tester = $this->tester();
        self::assertSame(Command::SUCCESS, $tester->execute(['id' => '2']));
        self::assertStringContainsString('Background job', $tester->getDisplay());
    }

    public function testUnknownIdFails(): void
    {
        $tester = $this->tester();
        self::assertSame(Command::FAILURE, $tester->execute(['id' => 'REQ-042']));
        self::assertStringContainsString('not declared', $tester->getDisplay());
    }
}
