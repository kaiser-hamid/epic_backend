<?php

/*
 * The modular monolith's boundaries (CLAUDE.md): a business module never reaches into another business module, only
 * into Shared, and Shared never depends on a business module; it learns about them through its contracts (test type
 * handlers, cancellation checks, morph aliases).
 */

arch('Shared depends on no business module')
    ->expect('Modules\Shared')
    ->not->toUse(['Modules\BloodBank', 'Modules\Lab']);

arch('Blood Bank does not reach into Lab')
    ->expect('Modules\BloodBank')
    ->not->toUse('Modules\Lab');

arch('Lab does not reach into Blood Bank')
    ->expect('Modules\Lab')
    ->not->toUse('Modules\BloodBank');

arch('business code stays out of app/')
    ->expect('App')
    ->not->toUse(['Modules\BloodBank', 'Modules\Lab']);

arch('actions are final')
    ->expect(array_map(
        fn (string $directory): string => 'Modules\\'.str_replace('/', '\\', substr($directory, strlen(dirname(__DIR__, 2).'/modules/'))),
        [...glob(dirname(__DIR__, 2).'/modules/*/Actions'), ...glob(dirname(__DIR__, 2).'/modules/Shared/*/Actions')],
    ))
    ->toBeFinal();
