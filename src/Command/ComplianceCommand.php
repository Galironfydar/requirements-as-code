<?php

namespace RequirementsAsCode\Command;

use RequirementsAsCode\Scanner\FeatureScanner;
use RequirementsAsCode\Scanner\JUnitResults;
use RequirementsAsCode\Scanner\RequirementScanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Cross-references requirement definitions, Gherkin tags, #[Verifies] test markers
 * and (optionally) JUnit results into the compliance matrix. Exit code is the gate:
 * non-zero on any policy violation classed as an error. Policies (`gate.*` config):
 * uncovered automated requirement (error|warning; `planned: true` requirements are
 * always exempt and reported distinctly), PHPUnit-only coverage (warning|error).
 * Dangling tags and duplicate ids are always errors.
 */
#[AsCommand(name: 'requirements:compliance', description: 'Requirements-as-Code compliance matrix and document fragments')]
final class ComplianceCommand extends Command
{
    public function __construct(
        private readonly RequirementScanner $requirementScanner,
        private readonly FeatureScanner $featureScanner,
        private readonly JUnitResults $junitResults,
        private readonly string $projectDir,
        private readonly string $outputDir,
        private readonly string $phpunitOnlyPolicy,
        private readonly string $uncoveredPolicy,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('junit', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'JUnit XML file or directory; repeatable (Behat: `--format junit --out <dir>`; PHPUnit: `--log-junit <file>`)')
            ->addOption('output-dir', null, InputOption::VALUE_REQUIRED, 'Override the configured fragment output directory');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $scan = $this->requirementScanner->scan();
        $requirements = $scan['requirements'];
        $scenarios = $this->featureScanner->scan();
        $results = $this->junitResults->read($input->getOption('junit'));
        $haveResults = [] !== $results['byScenario'] || [] !== $results['byTest'];

        $errors = [];
        $warnings = [];
        $planned = [];

        foreach ($scan['duplicates'] as [$id, $class, $existing]) {
            $errors[] = \sprintf('Duplicate requirement id %s: %s (already declared by %s)', $id, $class, $existing);
        }
        foreach ($scan['danglingSatisfies'] as $id => $sites) {
            $warnings[] = \sprintf('#[Satisfies(%s)] on %s references an undeclared requirement', $id, implode(', ', $sites));
        }
        foreach ($scan['danglingVerifies'] as $id => $sites) {
            $sitesLabel = implode(', ', array_map(
                static fn (array $s) => $s['class'].(null !== $s['method'] ? '::'.$s['method'] : ''),
                $sites,
            ));
            $warnings[] = \sprintf('#[Verifies(%s)] on %s references an undeclared requirement', $id, $sitesLabel);
        }

        $byRequirement = [];
        foreach ($scenarios as $scenario) {
            if ([] === $scenario['requirementIds']) {
                $warnings[] = \sprintf('Untagged scenario: "%s" (%s:%d)', $scenario['scenario'], $scenario['featureFile'], $scenario['line']);
            }
            foreach ($scenario['requirementIds'] as $id) {
                if (!isset($requirements[$id])) {
                    $errors[] = \sprintf('Dangling tag @%s on scenario "%s" (%s:%d) — no such requirement', $id, $scenario['scenario'], $scenario['featureFile'], $scenario['line']);
                    continue;
                }
                $scenario['result'] = $results['byScenario'][$scenario['scenario']] ?? null;
                $byRequirement[$id][] = $scenario;
            }
        }

        foreach ($requirements as $id => $requirement) {
            $requirements[$id]['verifiedBy'] = array_map(function (array $site) use ($results) {
                $key = $site['class'].(null !== $site['method'] ? '::'.$site['method'] : '');
                $statuses = array_unique($results['byTest'][$key] ?? []);

                $site['site'] = $key;
                $site['result'] = match (true) {
                    [] === $statuses => null,
                    \in_array('failed', $statuses, true) || \in_array('errored', $statuses, true) => 'failed',
                    ['passed'] === array_values($statuses) => 'passed',
                    default => implode(',', $statuses),
                };

                return $site;
            }, $requirement['verifiedBy']);
        }

        foreach ($requirements as $id => $requirement) {
            if ('automated' !== $requirement['verification']) {
                continue;
            }
            $uncovered = empty($byRequirement[$id]) && [] === $requirement['verifiedBy'];

            if ($uncovered && $requirement['planned']) {
                $planned[] = \sprintf('%s (%s) is planned — not yet covered', $id, $requirement['title']);
            } elseif ($uncovered) {
                $message = \sprintf('%s (%s) has no tagged Gherkin scenario and no #[Verifies] test', $id, $requirement['title']);
                'error' === $this->uncoveredPolicy ? $errors[] = $message : $warnings[] = $message;
            } elseif (empty($byRequirement[$id])) {
                $message = \sprintf('%s (%s) has PHPUnit-only coverage — no client-readable Gherkin scenario', $id, $requirement['title']);
                'error' === $this->phpunitOnlyPolicy ? $errors[] = $message : $warnings[] = $message;
            }
        }

        $outputDir = $input->getOption('output-dir') ?? $this->outputDir;
        if (!str_starts_with($outputDir, '/')) {
            $outputDir = $this->projectDir.'/'.$outputDir;
        }
        (new Filesystem())->mkdir($outputDir);
        file_put_contents($outputDir.'/matrix.md', $this->renderMatrixMarkdown($requirements, $byRequirement, $haveResults));
        file_put_contents($outputDir.'/matrix.json', json_encode([
            'generatedAt' => date('c'),
            'requirements' => array_values(array_map(
                static fn (array $r) => $r + ['scenarios' => $byRequirement[$r['id']] ?? []],
                $requirements,
            )),
            'errors' => $errors,
            'warnings' => $warnings,
            'planned' => $planned,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        file_put_contents($outputDir.'/features-appendix.md', $this->renderFeaturesAppendix($requirements, $byRequirement));

        $io->section('Compliance matrix');
        $io->table(
            ['Requirement', '§', 'Verification', 'Scenarios', 'Tests', 'Result'],
            array_map(function (array $r) use ($byRequirement, $haveResults) {
                $attached = $byRequirement[$r['id']] ?? [];

                return [
                    $r['id'].' '.$r['title'],
                    $r['section'] ?? '—',
                    $r['verification'].($r['planned'] ? ' (planned)' : ''),
                    \count($attached),
                    \count($r['verifiedBy']),
                    $this->requirementResult($r, $attached, $haveResults),
                ];
            }, array_values($requirements)),
        );

        foreach ($planned as $notice) {
            $io->text('  ○ '.$notice);
        }
        foreach ($warnings as $warning) {
            $io->warning($warning);
        }
        foreach ($errors as $error) {
            $io->error($error);
        }

        $io->writeln(\sprintf('Wrote matrix.md, matrix.json, features-appendix.md to %s', $outputDir));

        return [] === $errors ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<array{result: ?string}> $attached
     */
    private function requirementResult(array $requirement, array $attached, bool $haveResults): string
    {
        if ([] === $attached && [] === $requirement['verifiedBy']) {
            return $requirement['planned'] ? '○ planned' : '—';
        }
        if (!$haveResults) {
            return 'not run';
        }

        $statuses = array_unique(array_map(
            static fn (array $s) => $s['result'] ?? 'unknown',
            array_merge($attached, $requirement['verifiedBy']),
        ));
        if (['passed'] === array_values($statuses)) {
            return '✅ passed';
        }
        if (\in_array('failed', $statuses, true) || \in_array('errored', $statuses, true)) {
            return '❌ failed';
        }

        return '⚠ '.implode(',', $statuses);
    }

    private function renderMatrixMarkdown(array $requirements, array $byRequirement, bool $haveResults): string
    {
        $lines = [
            '# Requirements Compliance Matrix',
            '',
            \sprintf('Generated %s by `requirements:compliance`. Do not edit by hand.', date('Y-m-d H:i')),
            '',
            '| Requirement | § | Verification | Scenario | Result |',
            '| :--- | :--- | :--- | :--- | :--- |',
        ];

        $formatResult = static function (?string $result) use ($haveResults): string {
            return match ($result) {
                'passed' => '✅ passed',
                'failed', 'errored' => '❌ '.$result,
                null => $haveResults ? '⚠ no result' : 'not run',
                default => '⚠ '.$result,
            };
        };

        foreach ($requirements as $requirement) {
            $attached = $byRequirement[$requirement['id']] ?? [];
            $label = \sprintf('**%s** %s', $requirement['id'], $requirement['title']);
            $lead = [$label, $requirement['section'] ?? '—', $requirement['verification']];
            $blank = ['', '', ''];

            if ([] === $attached && [] === $requirement['verifiedBy']) {
                $lines[] = \sprintf('| %s | %s | %s | — | %s |', ...[...$lead, match (true) {
                    $requirement['planned'] => '○ planned',
                    'manual' === $requirement['verification'] => 'manual evidence',
                    default => '❌ none',
                }]);
                continue;
            }

            $first = true;
            foreach ($attached as $scenario) {
                $lines[] = \sprintf('| %s | %s | %s | %s (`%s:%d`) | %s |', ...[...($first ? $lead : $blank),
                    $scenario['scenario'], $scenario['featureFile'], $scenario['line'],
                    $formatResult($scenario['result'] ?? null)]);
                $first = false;
            }

            foreach ($requirement['verifiedBy'] as $site) {
                $lines[] = \sprintf('| %s | %s | %s | verified by `%s` | %s |', ...[...($first ? $lead : $blank),
                    $site['site'], $formatResult($site['result'])]);
                $first = false;
            }

            foreach ($requirement['satisfiedBy'] as $site) {
                $lines[] = \sprintf('| | | | satisfied by `%s` | |', $site);
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function renderFeaturesAppendix(array $requirements, array $byRequirement): string
    {
        $lines = [
            '# Acceptance Criteria (generated)',
            '',
            'Feature files included verbatim, grouped by document section.',
            '',
        ];

        $bySection = [];
        foreach ($requirements as $requirement) {
            $bySection[$requirement['section'] ?? 'unmapped'][] = $requirement;
        }
        uksort($bySection, 'strnatcmp');

        foreach ($bySection as $section => $sectionRequirements) {
            $lines[] = \sprintf('## §%s', $section);
            $lines[] = '';

            foreach ($sectionRequirements as $requirement) {
                $lines[] = \sprintf('### %s — %s', $requirement['id'], $requirement['title']);
                $lines[] = '';
                foreach ($requirement['criteria'] as $criterion) {
                    $lines[] = '- '.$criterion;
                }
                if ([] !== $requirement['criteria']) {
                    $lines[] = '';
                }

                $files = array_unique(array_column($byRequirement[$requirement['id']] ?? [], 'featureFile'));
                foreach ($files as $file) {
                    $lines[] = '```gherkin';
                    $lines[] = rtrim(file_get_contents($this->projectDir.'/'.$file));
                    $lines[] = '```';
                    $lines[] = '';
                }

                if ([] === $files && [] !== $requirement['verifiedBy']) {
                    $lines[] = \sprintf('*Verified by automated tests: %s.*', implode(', ',
                        array_map(static fn (array $s) => '`'.$s['site'].'`', $requirement['verifiedBy'])));
                    $lines[] = '';
                }

                if ([] === $files && [] === $requirement['verifiedBy'] && $requirement['planned']) {
                    $lines[] = '*Planned — acceptance criteria to be defined.*';
                    $lines[] = '';
                }
            }
        }

        return implode("\n", $lines)."\n";
    }
}
