<?php

namespace RequirementsAsCode\Tests;

use PHPUnit\Framework\TestCase;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\Command\ComplianceCommand;
use RequirementsAsCode\Scanner\FeatureScanner;
use Symfony\Component\Console\Tester\CommandTester;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[Verifies('RAC-002')]
final class DashboardTemplateTest extends TestCase
{
    use FixtureFactory;

    public function testTemplateRendersGeneratedMatrix(): void
    {
        $outputDir = sys_get_temp_dir().'/rac-dash-'.uniqid();
        $tester = new CommandTester(new ComplianceCommand(
            self::projectRequirementScanner(),
            self::projectFeatureScanner(),
            self::junit(),
            self::projectFixture(),
            'unused',
            'warning',
            'error',
        ));
        $tester->execute(['--junit' => self::junitPaths(), '--output-dir' => $outputDir]);

        $matrix = json_decode(file_get_contents($outputDir.'/matrix.json'), true);
        // Mirror the controller's per-requirement status derivation minimally.
        foreach ($matrix['requirements'] as &$requirement) {
            $requirement['status'] = match (true) {
                $requirement['planned'] && [] === $requirement['scenarios'] && [] === $requirement['verifiedBy'] => 'planned',
                'manual' === $requirement['verification'] && [] === $requirement['scenarios'] => 'manual evidence',
                default => 'passed',
            };
        }
        unset($requirement);

        $loader = new FilesystemLoader();
        $loader->addPath(self::packageRoot().'/templates', 'RequirementsAsCode');
        $html = (new Environment($loader))->render('@RequirementsAsCode/dashboard.html.twig', [
            'matrix' => $matrix,
            'title' => 'Fixture Project',
            'totals' => [
                'requirements' => 4, 'scenarios' => 2, 'tests' => 1,
                'passed' => 3, 'runnable' => 3, 'planned' => 1,
                'errors' => 0, 'warnings' => 3,
            ],
        ]);

        self::assertStringContainsString('Fixture Project', $html);
        self::assertStringContainsString('REQ-001', $html);
        self::assertStringContainsString('○ planned', $html);
        self::assertStringContainsString('GATE PASSING', $html);

        array_map('unlink', glob($outputDir.'/*'));
        rmdir($outputDir);
    }
}
