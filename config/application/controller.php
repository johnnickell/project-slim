<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\IndexAction;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(IndexAction::class, static function (Container $container): IndexAction {
        return new IndexAction($container['app.public_dir'].'/build/index.html', $container->get(AccountTransport::class));
    });
};
