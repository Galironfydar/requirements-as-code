<?php

namespace RequirementsAsCode\Tests\Command;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Command\NewCommand;
use RequirementsAsCode\Tests\FixtureFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[Verifies('RAC-003')]
final class NewCommandTest extends TestCase
{
    use FixtureFactory;

    private string $tempRoot;

    protected function setUp(): void
    {
        $this->tempRoot = sys_get_temp_dir().'/rac-new-'.uniqid();
        mkdir($this->tempRoot.'/src/Requirements', 0777, true);
        mkdir($this->tempRoot.'/features', 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->tempRoot));
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new NewCommand(
            self::projectRequirementScanner(),   // fixture ids REQ-001..004 drive allocation
            $this->tempRoot,
            'REQ-%03d',
            'src/Requirements',
            'Temp\\Requirements',
            'features',
        ));
    }

    public function testAllocatesNextIdAndWritesClassAndStub(): void
    {
        $tester = $this->tester();
        $exit = $tester->execute([
            '--title' => 'Nightly report',
            '--section' => '5.2',
            '--criterion' => ['Report is generated nightly'],
            '--feature' => true,
        ], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());
        self::assertStringContainsString('REQ-005', $tester->getDisplay());

        $class = file_get_contents($this->tempRoot.'/src/Requirements/NightlyReport.php');
        self::assertStringContainsString('namespace Temp\Requirements;', $class);
        self::assertStringContainsString("#[Requirement('REQ-005', title: 'Nightly report', section: '5.2')]", $class);
        self::assertStringContainsString("#[Criterion('Report is generated nightly')]", $class);
        self::assertStringContainsString('use RequirementsAsCode\Attribute\Requirement;', $class);

        $stub = file_get_contents($this->tempRoot.'/features/nightly_report.feature');
        self::assertStringContainsString('@REQ-005', $stub);
        self::assertStringNotContainsString('Scenario:', $stub);
    }

    public function testPlannedAndManualFlags(): void
    {
        $tester = $this->tester();
        $tester->execute([
            '--title' => 'Later thing',
            '--planned' => true,
            '--manual' => true,
            '--feature' => false,
        ], ['interactive' => false]);

        $class = file_get_contents($this->tempRoot.'/src/Requirements/LaterThing.php');
        self::assertStringContainsString("verification: 'manual'", $class);
        self::assertStringContainsString('planned: true', $class);
    }

    public function testDryRunWritesNothing(): void
    {
        $tester = $this->tester();
        $exit = $tester->execute([
            '--title' => 'Ghost',
            '--feature' => true,
            '--dry-run' => true,
        ], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $exit);
        self::assertFileDoesNotExist($this->tempRoot.'/src/Requirements/Ghost.php');
        self::assertStringContainsString('Ghost', $tester->getDisplay());
    }

    public function testRefusesExistingClass(): void
    {
        file_put_contents($this->tempRoot.'/src/Requirements/Existing.php', '<?php');

        $tester = $this->tester();
        $exit = $tester->execute([
            '--title' => 'Existing',
            '--feature' => false,
        ], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('already exists', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }
}
