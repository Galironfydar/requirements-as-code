<?php

namespace RequirementsAsCode;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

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
