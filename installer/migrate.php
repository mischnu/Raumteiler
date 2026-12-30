<?php

/*
 * Brings the database up to this version. Called by the Updater of the version before, so keep the way it is
 * called: the file returns a function that throws if something goes wrong.
 */

use Illuminate\Contracts\Console\Kernel;

return function (): void {
    require_once __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    if ($kernel->call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException(trim($kernel->output()));
    }
    // May contain data in the format of the old version
    $kernel->call('cache:clear');
};
