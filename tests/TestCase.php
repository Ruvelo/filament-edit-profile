<?php

namespace Joaopaulolndev\FilamentEditProfile\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Joaopaulolndev\FilamentEditProfile\FilamentEditProfileServiceProvider;
use Joaopaulolndev\FilamentEditProfile\Tests\Fixtures\AdminPanelProvider;
use Joaopaulolndev\FilamentEditProfile\Tests\Fixtures\User;
use Laravel\Sanctum\SanctumServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Joaopaulolndev\\FilamentEditProfile\\Database\\Factories\\' . class_basename($modelName) . 'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return array_filter([
            ActionsServiceProvider::class,
            // Not installed with every Filament 5 release.
            class_exists(BladeCaptureDirectiveServiceProvider::class) ? BladeCaptureDirectiveServiceProvider::class : null,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            // After SupportServiceProvider: Filament before 5.9 rebinds Livewire's
            // DataStore there, which drops the instance Livewire registers.
            LivewireServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentEditProfileServiceProvider::class,
            SanctumServiceProvider::class,
            AdminPanelProvider::class,
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    protected function createUser(array $attributes = []): User
    {
        return User::create($attributes + [
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'password' => Hash::make('secret-password'),
        ]);
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('auth.providers.users.model', User::class);
        config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

        /*
        $migration = include __DIR__.'/../database/migrations/create_filament-edit-profile_table.php.stub';
        $migration->up();
        */
    }
}
