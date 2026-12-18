<?php

declare(strict_types=1);

namespace ChangeGuard;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class ChangeGuardBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // A compiler pass runs once every extension is loaded, so it sees the router whichever bundle defines it.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if (!$container->has('router')) {
                    throw new \LogicException('ChangeGuardBundle requires the "router" service: enable FrameworkBundle with routing (framework.router), or register a "router" service implementing Symfony\Component\Routing\RouterInterface.');
                }
            }
        });
    }

    /**
     * @param array<mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
    }
}
