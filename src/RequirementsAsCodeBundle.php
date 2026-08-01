<?php

namespace RequirementsAsCode;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

/**
 * The config tree is the "RequirementStyle" seam: every key corresponds to a
 * behaviour that was hardcoded in the original in-app implementation
 * (tag prefix, id format, scan roots, gate policy, dashboard).
 *
 * Phase 1 (scaffold): the tree is defined and exported as container parameters;
 * services move in from the consuming app in phase 2.
 */
class RequirementsAsCodeBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('tag_prefix')->defaultValue('REQ-')->end()
                ->scalarNode('id_format')->defaultValue('REQ-%03d')->end()
                ->arrayNode('requirements')->addDefaultsIfNotSet()->children()
                    ->scalarNode('dir')->defaultValue('src/Requirements')->end()
                    ->scalarNode('namespace')->defaultValue('App\\Requirements')->end()
                ->end()->end()
                ->arrayNode('scan')->addDefaultsIfNotSet()->children()
                    ->arrayNode('source')->addDefaultsIfNotSet()->children()
                        ->scalarNode('dir')->defaultValue('src')->end()
                        ->scalarNode('namespace')->defaultValue('App\\')->end()
                    ->end()->end()
                    ->arrayNode('tests')->addDefaultsIfNotSet()->children()
                        ->scalarNode('dir')->defaultValue('tests')->end()
                        ->scalarNode('namespace')->defaultValue('App\\Tests\\')->end()
                    ->end()->end()
                ->end()->end()
                ->scalarNode('features_dir')->defaultValue('features')->end()
                ->scalarNode('output_dir')->defaultValue('var/requirements')->end()
                ->arrayNode('gate')->addDefaultsIfNotSet()->children()
                    ->enumNode('phpunit_only')->values(['warning', 'error'])->defaultValue('warning')
                        ->info('Requirement covered only by #[Verifies] tests, no Gherkin')->end()
                    ->enumNode('uncovered')->values(['error', 'warning'])->defaultValue('error')
                        ->info('Automated requirement with no coverage at all; greenfield projects may soften this')->end()
                ->end()->end()
                ->arrayNode('dashboard')->addDefaultsIfNotSet()->children()
                    ->booleanNode('enabled')->defaultTrue()->end()
                    ->scalarNode('route')->defaultValue('/requirements')->end()
                    ->scalarNode('title')->defaultValue('Requirements Compliance')->end()
                    ->booleanNode('public')->defaultFalse()->end()
                ->end()->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach ($this->flatten('requirements_as_code', $config) as $name => $value) {
            $container->parameters()->set($name, $value);
        }

        $services = $container->services()->defaults()->autowire()->autoconfigure();

        $services->set(Scanner\RequirementScanner::class)
            ->arg('$projectDir', param('kernel.project_dir'))
            ->arg('$sourceDir', $config['scan']['source']['dir'])
            ->arg('$sourceNamespace', $config['scan']['source']['namespace'])
            ->arg('$testsDir', $config['scan']['tests']['dir'])
            ->arg('$testsNamespace', $config['scan']['tests']['namespace']);

        $services->set(Scanner\FeatureScanner::class)
            ->arg('$projectDir', param('kernel.project_dir'))
            ->arg('$featuresDir', $config['features_dir'])
            ->arg('$tagPrefix', $config['tag_prefix']);

        $services->set(Scanner\JUnitResults::class);

        $services->set(Command\ComplianceCommand::class)
            ->arg('$projectDir', param('kernel.project_dir'))
            ->arg('$outputDir', $config['output_dir'])
            ->arg('$phpunitOnlyPolicy', $config['gate']['phpunit_only'])
            ->arg('$uncoveredPolicy', $config['gate']['uncovered']);

        $services->set(Command\NewCommand::class)
            ->arg('$projectDir', param('kernel.project_dir'))
            ->arg('$idFormat', $config['id_format'])
            ->arg('$requirementsDir', $config['requirements']['dir'])
            ->arg('$requirementsNamespace', $config['requirements']['namespace'])
            ->arg('$featuresDir', $config['features_dir']);

        $services->set(Command\ShowCommand::class)
            ->arg('$idFormat', $config['id_format']);

        if ($config['dashboard']['enabled'] && class_exists(\Twig\Environment::class)) {
            $services->set(Controller\DashboardController::class)
                ->arg('$projectDir', param('kernel.project_dir'))
                ->arg('$outputDir', $config['output_dir'])
                ->arg('$title', $config['dashboard']['title'])
                ->tag('controller.service_arguments');
        }
    }

    /**
     * @return array<string, scalar>
     */
    private function flatten(string $prefix, array $config): array
    {
        $parameters = [];
        foreach ($config as $key => $value) {
            if (\is_array($value)) {
                $parameters += $this->flatten($prefix.'.'.$key, $value);
            } else {
                $parameters[$prefix.'.'.$key] = $value;
            }
        }

        return $parameters;
    }
}
