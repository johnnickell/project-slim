<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Slim\App;

/** @var App $app */
/** @var ContainerInterface $container */
require sprintf('%s/routes/01-account.php', __DIR__);
require sprintf('%s/routes/02-web.php', __DIR__);
require sprintf('%s/routes/03-catalog.php', __DIR__);
require sprintf('%s/routes/04-invitations.php', __DIR__);
