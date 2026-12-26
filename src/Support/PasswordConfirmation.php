<?php

namespace Joaopaulolndev\FilamentEditProfile\Support;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks the current user's password against the Filament panel's guard,
 * with a per-user rate limit, for actions that ask for it (log out other
 * sessions, delete account).
 */
class PasswordConfirmation
{
    public static int $maxAttempts = 5;

    public static int $decaySeconds = 60;

    /**
     * A validation rule for the password field of a confirmation modal.
     */
    public static function rule(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if (PasswordConfirmation::tooManyAttempts()) {
                    $fail(__('filament-edit-profile::default.too_many_password_attempts', [
                        'seconds' => PasswordConfirmation::availableIn(),
                    ]));

                    return;
                }

                if (! PasswordConfirmation::check((string) $value)) {
                    $fail(__('filament-edit-profile::default.incorrect_password'));
                }
            }
        };
    }

    /**
     * Whether the password matches the current user's. Failed attempts count
     * towards the rate limit; a correct password clears it.
     */
    public static function check(string $password): bool
    {
        $user = Filament::auth()->user();

        if (! $user instanceof Authenticatable || static::tooManyAttempts()) {
            return false;
        }

        if (! static::matches($user, $password)) {
            RateLimiter::hit(static::throttleKey(), static::$decaySeconds);

            return false;
        }

        RateLimiter::clear(static::throttleKey());

        return true;
    }

    public static function tooManyAttempts(): bool
    {
        return RateLimiter::tooManyAttempts(static::throttleKey(), static::$maxAttempts);
    }

    public static function availableIn(): int
    {
        return RateLimiter::availableIn(static::throttleKey());
    }

    protected static function matches(Authenticatable $user, string $password): bool
    {
        $guard = Filament::auth();

        if (method_exists($guard, 'getProvider')) {
            return $guard->getProvider()->validateCredentials($user, ['password' => $password]);
        }

        return Hash::check($password, $user->getAuthPassword());
    }

    protected static function throttleKey(): string
    {
        return 'filament-edit-profile:password:' . Filament::getAuthGuard() . ':' . Filament::auth()->id();
    }
}
