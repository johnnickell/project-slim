<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

$app = require sprintf('%s/bootstrap/app.php', dirname(__DIR__));
$app->run();
