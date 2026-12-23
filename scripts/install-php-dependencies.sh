#!/usr/bin/env sh
set -eu

if composer install --no-interaction --prefer-dist --no-progress; then
    if [ -f vendor/autoload.php ]; then
        exit 0
    fi
    echo 'Composer finished but vendor/autoload.php is missing. Check the checkout mount and Composer vendor directory, then run up again.' >&2
    exit 1
else
    status=$?
    echo 'Composer install failed. Fix the error above (check dependency access and checkout write permissions), then run up again.' >&2
    exit "$status"
fi
