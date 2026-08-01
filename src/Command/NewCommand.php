<?php

namespace RequirementsAsCode\Command;

use RequirementsAsCode\Scanner\RequirementScanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Stamps out a new requirement: allocates the next free id (scanner-checked),
 * writes the definition class, and optionally a tagged header-only feature stub.
 * The stub deliberately contains no scenario, so `requirements:compliance` stays
 * red until a real acceptance scenario is written — the gate is the TODO list.
 */
#[AsCommand(name: 'requirements:new', description: 'Create a new Requirements-as-Code definition (and optional feature stub)')]
final class NewCommand extends Command
{
    public function __construct(
        private readonly RequirementScanner $requirementScanner,
        private readonly string $projectDir,
        private readonly string $idFormat,
        private readonly string $requirementsDir,
        private readonly string $requirementsNamespace,
        private readonly string $featuresDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Requirement title (prompted if omitted)')
            ->addOption('section', null, InputOption::VALUE_REQUIRED, 'Governing document section, e.g. 2.3.1 (prompted if omitted)')
            ->addOption('sow-section', null, InputOption::VALUE_REQUIRED, 'Deprecated alias of --section')
            ->addOption('criterion', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Criterion summary line; repeatable (prompted if omitted)')
            ->addOption('class', null, InputOption::VALUE_REQUIRED, 'Class name (derived from title if omitted)')
            ->addOption('manual', null, InputOption::VALUE_NONE, "verification: 'manual' (exempt from the needs-scenario gate)")
            ->addOption('planned', null, InputOption::VALUE_NONE, 'planned: true (declared but not yet built; exempt from the uncovered gate)')
            ->addOption('feature', null, InputOption::VALUE_NEGATABLE, 'Create a tagged header-only feature stub (prompted if omitted; --no-feature to skip)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print what would be written without writing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $id = $this->nextId();
        $io->text(\sprintf('Allocated id: <info>%s</info>', $id));

        $title = $input->getOption('title') ?? $io->ask('Title (client-readable, appears in the compliance matrix)');
        if (!$title) {
            $io->error('A title is required.');

            return Command::FAILURE;
        }

        $section = $input->getOption('section') ?? $input->getOption('sow-section')
            ?? $io->ask('Document section (e.g. 2.3.1; empty for unmapped)');

        $criteria = $input->getOption('criterion');
        if ([] === $criteria && $input->isInteractive()) {
            while ($criterion = $io->ask('Criterion summary (empty to finish)')) {
                $criteria[] = $criterion;
            }
        }

        $class = $input->getOption('class') ?? $this->classify($title);
        $classFile = \sprintf('%s/%s/%s.php', $this->projectDir, $this->requirementsDir, $class);
        if (file_exists($classFile)) {
            $io->error(\sprintf('%s already exists.', $classFile));

            return Command::FAILURE;
        }

        $manual = (bool) $input->getOption('manual');
        $planned = (bool) $input->getOption('planned');
        $wantFeature = $input->getOption('feature');
        if (null === $wantFeature) {
            $wantFeature = !$manual && $input->isInteractive() && $io->confirm('Create a tagged feature stub?', true);
        }
        $featureFile = \sprintf('%s/%s/%s.feature', $this->projectDir, $this->featuresDir, $this->snakeCase($class));

        $classSource = $this->renderClass($id, $class, $title, $section, $criteria, $manual, $planned);
        $featureSource = $this->renderFeatureStub($id, $title);

        if ($input->getOption('dry-run')) {
            $io->section($classFile);
            $io->writeln($classSource);
            if ($wantFeature) {
                $io->section($featureFile);
                $io->writeln($featureSource);
            }

            return Command::SUCCESS;
        }

        file_put_contents($classFile, $classSource);
        $io->success(\sprintf('Wrote %s', $classFile));

        if ($wantFeature) {
            if (file_exists($featureFile)) {
                $io->warning(\sprintf('%s already exists — tag it with @%s yourself.', $featureFile, $id));
            } else {
                file_put_contents($featureFile, $featureSource);
                $io->success(\sprintf('Wrote %s (header only — no scenario yet)', $featureFile));
            }
        }

        $io->listing([
            \sprintf('Write acceptance scenarios under the @%s tag%s', $id, $wantFeature ? '' : ' (or add #[Verifies] to a test)'),
            \sprintf('bin/console requirements:compliance — %s until %s has coverage', $planned ? 'reports it as planned' : 'stays red', $id),
        ]);

        return Command::SUCCESS;
    }

    private function nextId(): string
    {
        $prefix = preg_quote(strstr($this->idFormat, '%', true) ?: '', '/');
        $max = 0;
        foreach ($this->requirementScanner->scan()['requirements'] as $id => $_) {
            if (preg_match('/^'.$prefix.'0*(\d+)$/', $id, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return \sprintf($this->idFormat, $max + 1);
    }

    private function classify(string $title): string
    {
        return str_replace(' ', '', ucwords(preg_replace('/[^a-z0-9]+/i', ' ', $title)));
    }

    private function snakeCase(string $class): string
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $class));
    }

    private function renderClass(string $id, string $class, string $title, ?string $section, array $criteria, bool $manual, bool $planned): string
    {
        $args = [\sprintf("'%s'", $id), \sprintf("title: '%s'", str_replace("'", "\\'", $title))];
        if ($section) {
            $args[] = \sprintf("section: '%s'", $section);
        }
        if ($manual) {
            $args[] = "verification: 'manual'";
        }
        if ($planned) {
            $args[] = 'planned: true';
        }

        $attributes = [\sprintf('#[Requirement(%s)]', implode(', ', $args))];
        foreach ($criteria as $criterion) {
            $attributes[] = \sprintf("#[Criterion('%s')]", str_replace("'", "\\'", $criterion));
        }
        $attributeBlock = implode("\n", $attributes);

        return <<<PHP
            <?php

            namespace {$this->requirementsNamespace};

            use RequirementsAsCode\Attribute\Criterion;
            use RequirementsAsCode\Attribute\Requirement;
            use RequirementsAsCode\RequirementDefinition;

            {$attributeBlock}
            final class {$class} implements RequirementDefinition
            {
            }

            PHP;
    }

    private function renderFeatureStub(string $id, string $title): string
    {
        return <<<GHERKIN
            @{$id}
            Feature: {$title}
                # Write client-readable acceptance scenarios here. The compliance gate
                # counts this requirement as untested until at least one scenario exists.

            GHERKIN;
    }
}
