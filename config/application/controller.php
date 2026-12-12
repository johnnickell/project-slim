<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Action\Web\HomeAction;
use App\Adapter\Http\Responder\Web\HomeResponder;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;

return static function (Container $container): void {
    $container->set(HomeResponder::class, static fn (Container $container): HomeResponder => new HomeResponder(
        $container->get(TemplateEngine::class)
    ));
    $container->set(HomeAction::class, static fn (Container $container): HomeAction => new HomeAction(
        $container['app.public_dir'].'/build/.vite/manifest.json',
        $container->get(AccountTransport::class),
        $container->get(HomeResponder::class)
    ));
};
