<?php

namespace RequirementsAsCode\Scanner;

/**
 * Reads JUnit XML (a file or a directory of *.xml; multiple paths supported) from
 * both Behat (testcase name = scenario title) and PHPUnit (classname = FQCN,
 * name = test method) into lookup indexes.
 */
final class JUnitResults
{
    /**
     * @param list<string> $paths
     *
     * @return array{byScenario: array<string, string>, byTest: array<string, list<string>>}
     *   byScenario: scenario title => status; byTest: 'FQCN' and 'FQCN::method' => statuses
     */
    public function read(array $paths): array
    {
        $byScenario = [];
        $byTest = [];

        foreach ($paths as $path) {
            $files = is_dir($path) ? glob($path.'/*.xml') : [$path];

            foreach ($files as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $xml = simplexml_load_file($file);
                if (false === $xml) {
                    continue;
                }
                foreach ($xml->xpath('//testcase') as $testcase) {
                    $name = (string) $testcase['name'];
                    $classname = (string) $testcase['classname'];
                    // PHPUnit >= 10 carries the FQCN in `class` (and a dot-separated
                    // `classname`); Behat has neither backslashes nor a `class` attr.
                    $fqcn = (string) ($testcase['class'] ?? '');
                    if ('' === $fqcn && str_contains($classname, '\\')) {
                        $fqcn = $classname;
                    }

                    $status = (string) ($testcase['status'] ?? '');
                    if ('' === $status || 'success' === $status) {
                        $status = $testcase->failure ? 'failed' : ($testcase->error ? 'errored' : 'passed');
                    }

                    if ('' !== $fqcn) {
                        // Strip data-provider suffixes like "testX with data set #0"
                        $method = preg_replace('/ with data set .*$/', '', $name);
                        $byTest[$fqcn][] = $status;
                        $byTest[$fqcn.'::'.$method][] = $status;
                    } else {
                        $byScenario[$name] = $status;
                    }
                }
            }
        }

        return ['byScenario' => $byScenario, 'byTest' => $byTest];
    }
}
