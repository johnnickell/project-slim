<?php

declare(strict_types=1);

use Fight\Common\Adapter\Cache\Psr6\Psr6Cache;
use Fight\Common\Application\Service\Container;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

return static function (Container $container): void {
    $container->set(CacheItemPoolInterface::class, static function (): CacheItemPoolInterface {
        return new ArrayAdapter();
    });
    $container->set(CacheInterface::class, static function (Container $container): CacheInterface {
        return new Psr16Cache($container->get(CacheItemPoolInterface::class));
    });
    $container->set(Psr6Cache::class, static function (Container $container): Psr6Cache {
        return new Psr6Cache($container->get(CacheItemPoolInterface::class), $container->get(LoggerInterface::class));
    });
};
