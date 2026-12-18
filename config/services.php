<?php

declare(strict_types=1);

use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->private()
            ->autowire()
            ->autoconfigure();

    $services->set(RouteSnapshotFactory::class);
    $services->set(RouteSnapshotJsonEncoder::class);
    $services->set(RouteSnapshotCollector::class)
        ->args([service('router'), service(RouteSnapshotFactory::class)]);
    $services->set(RouteSnapshotJsonDecoder::class);
    $services->set(AliasResolver::class);
    $services->set(RouteSnapshotComparator::class)
        ->args([service(AliasResolver::class)]);
};
