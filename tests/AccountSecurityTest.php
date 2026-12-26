<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Joaopaulolndev\FilamentEditProfile\Livewire\BrowserSessionsForm;
use Joaopaulolndev\FilamentEditProfile\Livewire\DeleteAccountForm;
use Joaopaulolndev\FilamentEditProfile\Livewire\EditPasswordForm;
use Joaopaulolndev\FilamentEditProfile\Livewire\SanctumTokens;
use Joaopaulolndev\FilamentEditProfile\Support\PasswordConfirmation;
use Joaopaulolndev\FilamentEditProfile\Tests\Fixtures\User;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->user = $this->createUser();

    // The panel guard ("admin") is not the app's default guard ("web").
    // actingAs() makes "admin" the default guard: switch it back, so code that
    // reads the default guard instead of the panel's is caught.
    $this->actingAs($this->user, 'admin');
    Auth::shouldUse('web');

    request()->setLaravelSession($this->app['session.store']);
    $this->app['session.store']->start();
});

afterEach(function () {
    Relation::morphMap([], merge: false);
    Relation::requireMorphMap(false);
});

function deleteAccountAction(): TestAction
{
    return TestAction::make('deleteAccount')->schemaComponent();
}

describe('Password change', function () {
    it('updates the password when the current one is right', function () {
        Livewire::test(EditPasswordForm::class)
            ->fillForm([
                'Current password' => 'secret-password',
                'password' => 'new-secret-password',
                'passwordConfirmation' => 'new-secret-password',
            ])
            ->call('updatePassword')
            ->assertHasNoFormErrors();

        expect(Hash::check('new-secret-password', $this->user->refresh()->password))->toBeTrue();
    });

    it('refuses a wrong current password', function () {
        Livewire::test(EditPasswordForm::class)
            ->fillForm([
                'Current password' => 'wrong-password',
                'password' => 'new-secret-password',
                'passwordConfirmation' => 'new-secret-password',
            ])
            ->call('updatePassword')
            ->assertHasFormErrors(['Current password']);

        expect(Hash::check('secret-password', $this->user->refresh()->password))->toBeTrue();
    });
});

describe('Account deletion', function () {
    it('deletes the user, logs out of the panel guard, invalidates the session and redirects', function () {
        session()->put('marker', 'kept-until-invalidated');
        $token = session()->token();

        Livewire::test(DeleteAccountForm::class)
            ->callAction(deleteAccountAction(), ['password' => 'secret-password'])
            ->assertHasNoFormErrors()
            ->assertRedirect(Filament::getLoginUrl());

        expect(User::find($this->user->id))->toBeNull()
            ->and(Auth::guard('admin')->check())->toBeFalse()
            ->and(session('marker'))->toBeNull()
            ->and(session()->token())->not->toBe($token);
    });

    it('keeps the account when the password is wrong', function () {
        Livewire::test(DeleteAccountForm::class)
            ->callAction(deleteAccountAction(), ['password' => 'wrong-password'])
            ->assertHasFormErrors(['password']);

        expect(User::find($this->user->id))->not->toBeNull()
            ->and(Auth::guard('admin')->check())->toBeTrue();
    });

    it('rate limits password attempts', function () {
        foreach (range(1, PasswordConfirmation::$maxAttempts) as $attempt) {
            Livewire::test(DeleteAccountForm::class)
                ->callAction(deleteAccountAction(), ['password' => 'wrong-password']);
        }

        $component = Livewire::test(DeleteAccountForm::class)
            ->callAction(deleteAccountAction(), ['password' => 'secret-password'])
            ->assertHasFormErrors(['password']);

        expect($component->errors()->first('mountedActions.0.data.password'))->toStartWith('Too many password attempts.')
            ->and(User::find($this->user->id))->not->toBeNull()
            ->and(PasswordConfirmation::tooManyAttempts())->toBeTrue();
    });
});

describe('Password confirmation', function () {
    it('checks the password through the panel guard', function () {
        expect(PasswordConfirmation::check('secret-password'))->toBeTrue()
            ->and(PasswordConfirmation::check('wrong-password'))->toBeFalse();
    });

    it('locks out after too many failures and clears on success', function () {
        foreach (range(1, PasswordConfirmation::$maxAttempts - 1) as $attempt) {
            PasswordConfirmation::check('wrong-password');
        }

        expect(PasswordConfirmation::check('secret-password'))->toBeTrue()
            ->and(PasswordConfirmation::tooManyAttempts())->toBeFalse();

        foreach (range(1, PasswordConfirmation::$maxAttempts) as $attempt) {
            PasswordConfirmation::check('wrong-password');
        }

        expect(PasswordConfirmation::tooManyAttempts())->toBeTrue()
            ->and(PasswordConfirmation::check('secret-password'))->toBeFalse();
    });
});

describe('Browser sessions logout', function () {
    beforeEach(function () {
        config()->set('session.driver', 'database');

        foreach ([request()->session()->getId(), 'other-session-1', 'other-session-2'] as $id) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $this->user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ]);
        }
    });

    it('lists the panel user\'s sessions', function () {
        expect(BrowserSessionsForm::getSessions())->toHaveCount(3);
    });

    it('logs out the other sessions of the panel guard\'s user', function () {
        $oldHash = $this->user->password;

        BrowserSessionsForm::logoutOtherBrowserSessions('secret-password');

        expect(DB::table('sessions')->pluck('id')->all())->toBe([request()->session()->getId()])
            ->and($this->user->refresh()->password)->not->toBe($oldHash)
            ->and(Hash::check('secret-password', $this->user->password))->toBeTrue()
            ->and(request()->session()->get('password_hash_admin'))->toBe($this->user->password);
    });

    it('keeps the sessions when the password is wrong', function () {
        BrowserSessionsForm::logoutOtherBrowserSessions('wrong-password');

        expect(DB::table('sessions')->count())->toBe(3);
    });
});

describe('Sanctum tokens', function () {
    it('lists the user\'s tokens', function () {
        $this->user->createToken('mine');
        $this->createUser(['email' => 'other@example.com'])->createToken('not-mine');

        Livewire::test(SanctumTokens::class)
            ->assertCanSeeTableRecords($this->user->tokens)
            ->assertCountTableRecords(1);
    });

    it('lists tokens when the app uses a morph map', function () {
        Relation::enforceMorphMap(['user' => User::class]);

        $this->user->createToken('mine');

        expect($this->user->tokens()->first()->tokenable_type)->toBe('user');

        Livewire::test(SanctumTokens::class)
            ->assertCountTableRecords(1);
    });
});

afterEach(function () {
    RateLimiter::clear('filament-edit-profile:password:admin:' . ($this->user->id ?? ''));
});
