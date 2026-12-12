<?php

declare(strict_types=1);

use Fight\Common\Adapter\Templating\TwigEngine;
use Fight\Common\Application\Serialization\JsonSerializer;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Domain\Serialization\Serializer;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

return static function (Container $container): void {
    $container->set(Environment::class, static function (Container $container): Environment {
        return new Environment(new ChainLoader([
            new ArrayLoader(['profile' => 'Slim {{ value }}']),
            new FilesystemLoader($container['app.project_dir'].'/templates')
        ]));
    });
    $container->set(TemplateEngine::class, static function (Container $container): TemplateEngine {
        return new TwigEngine($container->get(Environment::class));
    });
    $container->set(Serializer::class, static function (): Serializer {
        return new JsonSerializer();
    });
};
