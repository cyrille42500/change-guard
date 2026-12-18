<?php

declare(strict_types=1);

use ChangeGuard\Command\CheckCommand;
use ChangeGuard\Command\SnapshotCommand;
use ChangeGuard\Console\RouteComparisonRenderer;
use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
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

    $services->set(AtomicFileWriter::class);
    $services->set(BaselineFileReader::class);
    $services->set(RouteComparisonRenderer::class);
    // Autoconfiguration tags the commands, so FrameworkBundle's console lists them.
    $services->set(SnapshotCommand::class)
        ->args([service(RouteSnapshotCollector::class), service(RouteSnapshotJsonEncoder::class), service(AtomicFileWriter::class)]);
    $services->set(CheckCommand::class)
        ->args([
            service(BaselineFileReader::class),
            service(RouteSnapshotJsonDecoder::class),
            service(RouteSnapshotCollector::class),
            service(RouteSnapshotComparator::class),
            service(RouteComparisonRenderer::class),
            param('kernel.environment'),
        ]);
};
