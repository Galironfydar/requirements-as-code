<?php

namespace RequirementsAsCode\Command;

use RequirementsAsCode\Scanner\FeatureScanner;
use RequirementsAsCode\Scanner\JUnitResults;
use RequirementsAsCode\Scanner\RequirementScanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows one requirement's full chain: SOW section → definition class → criteria →
 * tagged scenarios (+ results) → #[Verifies] tests → #[Satisfies] implementation.
 */
#[AsCommand(name: 'requirements:show', description: 'Show a requirement\'s full traceability chain')]
final class ShowCommand extends Command
{
    public function __construct(
        private readonly RequirementScanner $requirementScanner,
        private readonly FeatureScanner $featureScanner,
        private readonly JUnitResults $junitResults,
        private readonly string $idFormat,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::REQUIRED, 'Requirement id (bare numbers accepted)')
            ->addOption('junit', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'JUnit XML file or directory; repeatable');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $id = strtoupper($input->getArgument('id'));
        if (preg_match('/^\d+$/', $id)) {
            $id = \sprintf($this->idFormat, (int) $id);
        }

        $scan = $this->requirementScanner->scan();
        $requirement = $scan['requirements'][$id] ?? null;
        if (null === $requirement) {
            $io->error(\sprintf('%s is not declared. Known: %s', $id, implode(', ', array_keys($scan['requirements'])) ?: '(none)'));

            return Command::FAILURE;
        }

        $results = $this->junitResults->read($input->getOption('junit'));

        $io->title(\sprintf('%s — %s', $id, $requirement['title']));
        $io->definitionList(
            ['Section' => $requirement['section'] ?? '(unmapped)'],
            ['Defined by' => $requirement['class']],
            ['Verification' => $requirement['verification']],
        );

        if ([] !== $requirement['criteria']) {
            $io->section('Criteria');
            $io->listing($requirement['criteria']);
        }

        $scenarios = array_filter(
            $this->featureScanner->scan(),
            static fn (array $s) => \in_array($id, $s['requirementIds'], true),
        );
        $io->section('Acceptance scenarios');
        if ([] === $scenarios) {
            $io->text('(none — tag scenarios with @'.$id.')');
        } else {
            $io->table(['Scenario', 'Location', 'Result'], array_map(
                static fn (array $s) => [
                    $s['scenario'],
                    \sprintf('%s:%d', $s['featureFile'], $s['line']),
                    $results['byScenario'][$s['scenario']] ?? 'not run',
                ],
                array_values($scenarios),
            ));
        }

        if ([] !== $requirement['verifiedBy']) {
            $io->section('Verified by (PHPUnit)');
            $io->table(['Test', 'Result'], array_map(
                static function (array $site) use ($results) {
                    $key = $site['class'].(null !== $site['method'] ? '::'.$site['method'] : '');
                    $statuses = array_unique($results['byTest'][$key] ?? []);

                    return [$key, [] === $statuses ? 'not run' : implode(',', $statuses)];
                },
                $requirement['verifiedBy'],
            ));
        }

        if ([] !== $requirement['satisfiedBy']) {
            $io->section('Satisfied by (implementation)');
            $io->listing($requirement['satisfiedBy']);
        }

        return Command::SUCCESS;
    }
}
