<?php

declare(strict_types=1);

use Deptrac\Deptrac\Contract\Config\AnalyserConfig;
use Deptrac\Deptrac\Contract\Config\Collector\BoolConfig;
use Deptrac\Deptrac\Contract\Config\Collector\ClassLikeConfig;
use Deptrac\Deptrac\Contract\Config\Collector\DirectoryConfig;
use Deptrac\Deptrac\Contract\Config\Collector\FunctionNameConfig;
use Deptrac\Deptrac\Contract\Config\Collector\PhpInteralConfig;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\EmitterType;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;

return static function (DeptracConfig $config): void {
    // External types are classified by name; PSR-6 and PSR-16 also publish exception interfaces without the suffix.
    $psrInterfaces = ClassLikeConfig::create(
        '^Psr\\(?:.*Interface|(?:Cache|SimpleCache)\\(?:CacheException|InvalidArgumentException))$'
    );

    $config
        ->paths(__DIR__.'/src', __DIR__.'/config', __DIR__.'/bootstrap', __DIR__.'/public')
        ->analyser(AnalyserConfig::create([
            EmitterType::CLASS_TOKEN,
            EmitterType::FUNCTION_TOKEN,
            EmitterType::FILE_TOKEN
        ]))
        ->layers(
            $domain = Layer::withName('Domain')->collectors(DirectoryConfig::create('/src/Domain/')),
            $application = Layer::withName('Application')->collectors(DirectoryConfig::create('/src/Application/')),
            $adapter = Layer::withName('Adapter')->collectors(DirectoryConfig::create('/src/Adapter/')),
            $composition = Layer::withName('Composition')->collectors(
                DirectoryConfig::create('(?:^|/)(?:config|bootstrap|public)/')
            ),
            $packageDomain = Layer::withName('Package Domain')->collectors(
                ClassLikeConfig::create('^Fight\\(?:Common|AccessControl)\\Domain\\'),
                FunctionNameConfig::create('^Fight\\(?:Common|AccessControl)\\Domain\\')
            ),
            $common = Layer::withName('Fight Common')->collectors(
                ClassLikeConfig::create('^Fight\\Common\\(?!Domain\\)'),
                FunctionNameConfig::create('^Fight\\Common\\(?!Domain\\)')
            ),
            $accessControlApplication = Layer::withName('AccessControl Application')->collectors(
                ClassLikeConfig::create('^Fight\\AccessControl\\Application\\'),
                FunctionNameConfig::create('^Fight\\AccessControl\\Application\\')
            ),
            $accessControlAdapter = Layer::withName('AccessControl Adapter')->collectors(
                ClassLikeConfig::create('^Fight\\AccessControl\\Adapter\\'),
                FunctionNameConfig::create('^Fight\\AccessControl\\Adapter\\')
            ),
            $psr = Layer::withName('PSR Interfaces')->collectors($psrInterfaces),
            $infrastructure = Layer::withName('Infrastructure')->collectors(
                ClassLikeConfig::create('^(?:Doctrine|GuzzleHttp|Lcobucci|League|Monolog|Slim|Symfony|Twig)\\'),
                BoolConfig::create([ClassLikeConfig::create('^Psr\\')], [$psrInterfaces])
            ),
            $internals = Layer::withName('PHP internals')->collectors(PhpInteralConfig::create('.*'))
        )
        ->rulesets(
            Ruleset::forLayer($domain)->accesses($domain, $packageDomain, $common, $internals),
            Ruleset::forLayer($application)->accesses(
                $application,
                $domain,
                $packageDomain,
                $common,
                $accessControlApplication,
                $psr,
                $internals
            ),
            Ruleset::forLayer($adapter)->accesses(
                $adapter,
                $application,
                $domain,
                $packageDomain,
                $common,
                $accessControlApplication,
                $accessControlAdapter,
                $psr,
                $infrastructure,
                $internals
            ),
            Ruleset::forLayer($composition)->accesses(
                $composition,
                $domain,
                $application,
                $adapter,
                $packageDomain,
                $common,
                $accessControlApplication,
                $accessControlAdapter,
                $psr,
                $infrastructure,
                $internals
            )
        )
        ->cacheFile(__DIR__.'/var/cache/deptrac.cache');
};
