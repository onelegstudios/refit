<?php

declare(strict_types=1);

use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;
use Onelegstudios\Refit\Tasks\FlattenLayouts;
use Onelegstudios\Refit\Tasks\IconButtons;
use Onelegstudios\Refit\Tasks\IconSettings;
use Onelegstudios\Refit\Tasks\KeepOneLayout;
use Onelegstudios\Refit\Tasks\LoginLinks;
use Onelegstudios\Refit\Tasks\MoveAuthViewsOutOfPages;
use Onelegstudios\Refit\Tasks\MoveComponentsOutOfPages;
use Onelegstudios\Refit\Tasks\NamespaceComponents;
use Onelegstudios\Refit\Tasks\OpenLayoutsToGuests;
use Onelegstudios\Refit\Tasks\PositionToasts;
use Onelegstudios\Refit\Tasks\ProfileImage;
use Onelegstudios\Refit\Tasks\PromotePartialsToComponents;
use Onelegstudios\Refit\Tasks\RemoveFluxOverrides;
use Onelegstudios\Refit\Tasks\RemoveFluxProSource;

return [

    /*
    |--------------------------------------------------------------------------
    | Libraries
    |--------------------------------------------------------------------------
    |
    | The UI component libraries `php artisan refit` offers as a target. The
    | starter kit ships Flux, so Flux is always the source — a library here is
    | somewhere a project can end up, and listing Flux is what makes "keep what
    | I have" an answer rather than a special case.
    |
    | Resolved from the container, like tasks, so a library may type-hint its
    | own dependencies. Add your own here, or from a service provider with
    | `Refit::library(new YourLibrary)`.
    |
    */

    'libraries' => [
        FluxLibrary::class,
        SheafLibrary::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tasks
    |--------------------------------------------------------------------------
    |
    | The optional tasks `php artisan refit` offers once the icon set is chosen.
    | Each is resolved from the container, so a task may type-hint its own
    | dependencies. Add your own here, or register them from a service provider
    | with `Refit::task(new YourTask)`.
    |
    | Only tasks whose `appliesTo()` returns true for the detected starter kit
    | are shown, so listing one that does not fit is harmless.
    |
    | The order is the order they are offered in and the order they run in, and
    | a couple of them care: the button sweep sits after the tasks that write
    | buttons of their own, so a guest's way in is given an icon the same way
    | every other button is.
    |
    */

    'tasks' => [
        PromotePartialsToComponents::class,
        MoveAuthViewsOutOfPages::class,
        MoveComponentsOutOfPages::class,
        DarkModeSwitch::class,
        ProfileImage::class,
        NamespaceComponents::class,
        PositionToasts::class,
        IconSettings::class,
        KeepOneLayout::class,
        FlattenLayouts::class,
        OpenLayoutsToGuests::class,
        IconButtons::class,
        LoginLinks::class,
        RemoveFluxProSource::class,
        RemoveFluxOverrides::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notes file
    |--------------------------------------------------------------------------
    |
    | Where refit writes the run report when it has anything to flag — icons it
    | could not translate, files it declined to touch. Set to null to keep the
    | report on screen only.
    |
    */

    'notes' => 'REFIT-NOTES.md',

];
