<?php

namespace Joaopaulolndev\FilamentEditProfile\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Joaopaulolndev\FilamentEditProfile\FilamentEditProfilePlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // A guard other than the app's default one, so code that uses the
        // default guard instead of the panel's is caught by the tests.
        return $panel
            ->id('admin')
            ->path('admin')
            ->default()
            ->login()
            ->authGuard('admin')
            ->plugin(FilamentEditProfilePlugin::make());
    }
}
