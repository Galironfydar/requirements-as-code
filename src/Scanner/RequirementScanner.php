<?php

namespace RequirementsAsCode\Scanner;

use RequirementsAsCode\Attribute\Criterion;
use RequirementsAsCode\Attribute\Requirement;
use RequirementsAsCode\Attribute\Satisfies;
use RequirementsAsCode\Attribute\Verifies;
use RequirementsAsCode\RequirementDefinition;
use Symfony\Component\Finder\Finder;

/**
 * Reflects over the configured source tree (and test tree, for #[Verifies]) to
 * collect requirement definitions and #[Satisfies]/#[Verifies] markers.
 */
final class RequirementScanner
{
    public function __construct(
        private readonly string $projectDir,
        private readonly string $sourceDir,
        private readonly string $sourceNamespace,
        private readonly string $testsDir,
        private readonly string $testsNamespace,
    ) {
    }

    /**
     * @return array{requirements: array<string, array<string, mixed>>,
     *   duplicates: list<array{string, string, string}>,
     *   danglingSatisfies: array<string, list<string>>,
     *   danglingVerifies: array<string, list<array{class: string, method: ?string}>>}
     */
    public function scan(): array
    {
        $requirements = [];
        $satisfies = [];
        $verifies = [];
        $duplicates = [];

        foreach ($this->classesUnder($this->projectDir.'/'.$this->sourceDir, $this->sourceNamespace) as $class) {
            $reflection = new \ReflectionClass($class);

            foreach ($reflection->getAttributes(Requirement::class) as $attribute) {
                /** @var Requirement $requirement */
                $requirement = $attribute->newInstance();

                if (isset($requirements[$requirement->id])) {
                    $duplicates[] = [$requirement->id, $class, $requirements[$requirement->id]['class']];
                    continue;
                }

                $requirements[$requirement->id] = [
                    'id' => $requirement->id,
                    'title' => $requirement->title,
                    'section' => $requirement->section,
                    'verification' => $requirement->verification,
                    'planned' => $requirement->planned,
                    'class' => $class,
                    'isDefinition' => $reflection->implementsInterface(RequirementDefinition::class),
                    'criteria' => array_map(
                        static fn (\ReflectionAttribute $a) => $a->newInstance()->summary,
                        $reflection->getAttributes(Criterion::class),
                    ),
                    'satisfiedBy' => [],
                    'verifiedBy' => [],
                ];
            }

            foreach ($reflection->getAttributes(Satisfies::class) as $attribute) {
                $satisfies[$attribute->newInstance()->requirementId][] = $class;
            }

            foreach ($reflection->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                foreach ($method->getAttributes(Satisfies::class) as $attribute) {
                    $satisfies[$attribute->newInstance()->requirementId][] = $class.'::'.$method->getName();
                }
            }
        }

        foreach ($this->classesUnder($this->projectDir.'/'.$this->testsDir, $this->testsNamespace) as $class) {
            $reflection = new \ReflectionClass($class);

            foreach ($reflection->getAttributes(Verifies::class) as $attribute) {
                $verifies[$attribute->newInstance()->requirementId][] = ['class' => $class, 'method' => null];
            }

            foreach ($reflection->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                foreach ($method->getAttributes(Verifies::class) as $attribute) {
                    $verifies[$attribute->newInstance()->requirementId][] = ['class' => $class, 'method' => $method->getName()];
                }
            }
        }

        $danglingSatisfies = [];
        foreach ($satisfies as $id => $sites) {
            if (isset($requirements[$id])) {
                $requirements[$id]['satisfiedBy'] = $sites;
            } else {
                $danglingSatisfies[$id] = $sites;
            }
        }

        $danglingVerifies = [];
        foreach ($verifies as $id => $sites) {
            if (isset($requirements[$id])) {
                $requirements[$id]['verifiedBy'] = $sites;
            } else {
                $danglingVerifies[$id] = $sites;
            }
        }

        ksort($requirements);

        return [
            'requirements' => $requirements,
            'duplicates' => $duplicates,
            'danglingSatisfies' => $danglingSatisfies,
            'danglingVerifies' => $danglingVerifies,
        ];
    }

    /**
     * @return iterable<class-string>
     */
    private function classesUnder(string $dir, string $namespacePrefix): iterable
    {
        if (!is_dir($dir)) {
            return;
        }

        $finder = (new Finder())->files()->in($dir)->name('*.php');

        foreach ($finder as $file) {
            $class = $namespacePrefix.str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));

            try {
                if (class_exists($class) || interface_exists($class)) {
                    yield $class;
                }
            } catch (\Throwable) {
                // Not a class file (e.g. a test bootstrap) — the debug autoloader
                // throws instead of returning false; skip it.
            }
        }
    }
}
