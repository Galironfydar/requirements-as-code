<?php

namespace RequirementsAsCode\Scanner;

use Behat\Gherkin\Keywords\ArrayKeywords;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Parser;
use Symfony\Component\Finder\Finder;

/**
 * Parses features/ with the same Gherkin parser Behat uses and collects scenarios
 * with their requirement tags (feature-level tags apply to every scenario).
 */
final class FeatureScanner
{
    public function __construct(
        private readonly string $projectDir,
        private readonly string $featuresDir,
        private readonly string $tagPrefix,
    ) {
    }

    /**
     * @return list<array{feature: string, featureFile: string, scenario: string,
     *   line: int, requirementIds: list<string>}>
     */
    public function scan(): array
    {
        $parser = new Parser(new Lexer(new ArrayKeywords([
            'en' => [
                'feature' => 'Feature',
                'background' => 'Background',
                'scenario' => 'Scenario',
                'scenario_outline' => 'Scenario Outline|Scenario Template',
                'examples' => 'Examples|Scenarios',
                'given' => 'Given',
                'when' => 'When',
                'then' => 'Then',
                'and' => 'And',
                'but' => 'But',
            ],
        ])));

        $scenarios = [];
        $dir = $this->projectDir.'/'.$this->featuresDir;
        if (!is_dir($dir)) {
            return $scenarios;
        }
        $finder = (new Finder())->files()->in($dir)->name('*.feature')->sortByName();

        foreach ($finder as $file) {
            $feature = $parser->parse($file->getContents(), $file->getRealPath());
            if (!$feature instanceof FeatureNode) {
                continue;
            }

            foreach ($feature->getScenarios() as $scenario) {
                $tags = array_merge($feature->getTags(), $scenario->getTags());
                $scenarios[] = [
                    'feature' => $feature->getTitle() ?? $file->getRelativePathname(),
                    'featureFile' => $this->featuresDir.'/'.$file->getRelativePathname(),
                    'scenario' => $scenario->getTitle() ?? 'line '.$scenario->getLine(),
                    'line' => $scenario->getLine(),
                    'requirementIds' => array_values(array_filter($tags, fn (string $t) => str_starts_with($t, $this->tagPrefix))),
                ];
            }
        }

        return $scenarios;
    }
}
