<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     *
     * Day 46 (M-1, docs/security-review.md): keyed on the email
     * ALONE — never on the client IP. The app trusts every proxy
     * (bootstrap/app.php: trustProxies('*'), because Traefik /
     * Render proxy IPs vary), so Symfony takes the first entry
     * of X-Forwarded-For as the IP — including one the client
     * invented. The old email|IP key let an attacker rotate the
     * header for a fresh 5/min bucket on every guess. With the
     * email-only key, 5 failed attempts throttle the account no
     * matter what headers arrive — this is also the shape
     * Laravel's own rate-limiting docs use for login
     * (Limit::perMinute(5)->by($request->input('email'))).
     *
     * Trade-off, accepted deliberately: an attacker who knows
     * the victim's email can burn the victim's 5 attempts in a
     * minute (a brief login denial), but can no longer guess
     * passwords without limit. The window is one minute and
     * a successful login clears the bucket.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')));
    }
}
