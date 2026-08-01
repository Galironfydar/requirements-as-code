<?php

namespace RequirementsAsCode\Tests\Command;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Command\ComplianceCommand;
use RequirementsAsCode\Scanner\FeatureScanner;
use RequirementsAsCode\Scanner\RequirementScanner;
use RequirementsAsCode\Tests\FixtureFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Verifies('RAC-002')]
final class ComplianceCommandTest extends TestCase
{
    use FixtureFactory;

    private string $outputDir;

    protected function setUp(): void
    {
        $this->outputDir = sys_get_temp_dir().'/rac-test-'.uniqid();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->outputDir)) {
            array_map('unlink', glob($this->outputDir.'/*'));
            rmdir($this->outputDir);
        }
    }

    private function flat(string $display): string
    {
        return preg_replace('/\s+/', ' ', $display);
    }

    private function tester(
        ?FeatureScanner $features = null,
        ?RequirementScanner $requirements = null,
        string $phpunitOnly = 'warning',
        string $uncovered = 'error',
    ): CommandTester {
        $command = new ComplianceCommand(
            $requirements ?? self::projectRequirementScanner(),
            $features ?? self::projectFeatureScanner(),
            self::junit(),
            self::projectFixture(),
            'ignored-default-output',
            $phpunitOnly,
            $uncovered,
        );

        return new CommandTester($command);
    }

    public function testGreenFixtureGateIsGreen(): void
    {
        $tester = $this->tester();
        $exit = $tester->execute(['--junit' => self::junitPaths(), '--output-dir' => $this->outputDir]);

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());
        $display = $tester->getDisplay();
        self::assertStringContainsString('✅ passed', $display);
        self::assertStringContainsString('○ planned', $display);
        self::assertStringContainsString('PHPUnit-only coverage', $display);

        $matrix = json_decode(file_get_contents($this->outputDir.'/matrix.json'), true);
        self::assertSame([], $matrix['errors']);
        self::assertCount(1, $matrix['planned']);
        self::assertFileExists($this->outputDir.'/matrix.md');
        $appendix = file_get_contents($this->outputDir.'/features-appendix.md');
        self::assertStringContainsString('```gherkin', $appendix);
        self::assertStringContainsString('§1.1', $appendix);
        self::assertStringContainsString('Planned — acceptance criteria to be defined', $appendix);
    }

    public function testDanglingTagAndUntaggedScenario(): void
    {
        $tester = $this->tester(features: self::projectFeatureScanner('features-bad'));
        $exit = $tester->execute(['--output-dir' => $this->outputDir]);

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('Dangling tag @REQ-999', $tester->getDisplay());
        self::assertStringContainsString('Untagged scenario', $tester->getDisplay());
    }

    public function testUncoveredPolicyErrorAndWarning(): void
    {
        $uncoveredScanner = new RequirementScanner(
            self::packageRoot().'/fixtures/uncovered', 'src', 'RacUncovered\\', 'no-tests', 'RacUncovered\\Tests\\',
        );
        $features = new FeatureScanner(self::packageRoot().'/fixtures/uncovered', 'no-features', 'REQ-');

        $strict = $this->tester(features: $features, requirements: $uncoveredScanner);
        self::assertSame(Command::FAILURE, $strict->execute(['--output-dir' => $this->outputDir]));
        self::assertStringContainsString('no tagged Gherkin scenario and no #[Verifies] test', $this->flat($strict->getDisplay()));

        $soft = $this->tester(features: $features, requirements: $uncoveredScanner, uncovered: 'warning');
        self::assertSame(Command::SUCCESS, $soft->execute(['--output-dir' => $this->outputDir]));
    }

    public function testPhpunitOnlyPolicyCanError(): void
    {
        $tester = $this->tester(phpunitOnly: 'error');
        $exit = $tester->execute(['--junit' => self::junitPaths(), '--output-dir' => $this->outputDir]);

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('PHPUnit-only coverage', $tester->getDisplay());
    }

    public function testDuplicateIdsFailTheGate(): void
    {
        $dupScanner = new RequirementScanner(
            self::packageRoot().'/fixtures/dup', 'src', 'RacDup\\', 'no-tests', 'RacDup\\Tests\\',
        );
        $features = new FeatureScanner(self::packageRoot().'/fixtures/dup', 'no-features', 'REQ-');

        $tester = $this->tester(features: $features, requirements: $dupScanner, uncovered: 'warning');
        self::assertSame(Command::FAILURE, $tester->execute(['--output-dir' => $this->outputDir]));
        self::assertStringContainsString('Duplicate requirement id REQ-201', $tester->getDisplay());
    }
}
