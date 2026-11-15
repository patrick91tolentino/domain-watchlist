<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        // Fortify doesn't throttle registration (validation.md V12), so the limiter is applied here (T12).
        $limit = $this->registrationLimit();
        $key = $this->throttleKey($limit);

        if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            $wait = $minutes === 1 ? '1 minute' : "{$minutes} minutes";

            throw ValidationException::withMessages([
                'email' => "Too many accounts created from this address. Try again in {$wait}.",
            ]);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        RateLimiter::hit($key, $limit->decaySeconds);

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
    }

    private function registrationLimit(): Limit
    {
        $limit = RateLimiter::limiter('registration')?->__invoke(request());

        if (! $limit instanceof Limit) {
            throw new \LogicException('The registration limiter must return one Limit.');
        }

        return $limit;
    }

    private function throttleKey(Limit $limit): string
    {
        if (! is_string($limit->key)) {
            throw new \LogicException('The registration limiter must be keyed by a string.');
        }

        return 'registration:' . $limit->key;
    }
}
