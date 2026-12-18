<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Middleware\LimitPublicAccountRequests;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Throwable;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $demoAvailable = Organization::where('demo_key', Organization::PUBLIC_DEMO)->exists();
        if (config('app.env') === 'production' && ! $demoAvailable) {
            throw ValidationException::withMessages(['email' => 'Public registration is temporarily unavailable.']);
        }
        Validator::make($input, [
            ...$this->profileRules(),
            'email' => [...$this->emailRules(), Rule::notIn(['sysadmin@example.test', 'admin01@example.test', 'manager01@example.test', 'customer01@example.test'])],
            'demo_role' => [$demoAvailable ? 'required' : 'prohibited', Rule::in(Organization::PUBLIC_ROLES)],
            'company_name' => ['exclude_unless:demo_role,Customer', 'required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        $user->pending_demo_enrollment = $demoAvailable;
        $user->demo_role = $input['demo_role'] ?? null;
        $user->company_name = $user->demo_role === 'Customer' ? $input['company_name'] : null;
        $device = request()->cookie(LimitPublicAccountRequests::DEVICE_COOKIE);
        $deviceKey = is_string($device) && Str::isUuid($device) ? 'registration-device:'.$device : null;
        if ($deviceKey === null && config('app.env') === 'production') {
            throw ValidationException::withMessages(['email' => 'Enable cookies and open the registration page again before signing up.']);
        }
        if ($deviceKey !== null && ! Cache::add($deviceKey, true, now()->addDay())) {
            throw ValidationException::withMessages(['email' => 'This browser has already registered an account in the past 24 hours.']);
        }
        try {
            DB::transaction(function () use ($user): void {
                $claimed = DB::table('registered_email_addresses')->insertOrIgnore([
                    'fingerprint' => hash('sha256', Str::lower($user->email)),
                ]);
                if ($claimed === 0) {
                    throw ValidationException::withMessages(['email' => 'This email address has already been used to register.']);
                }
                $user->save();
            });
        } catch (Throwable $exception) {
            if ($deviceKey !== null) {
                Cache::forget($deviceKey);
            }
            throw $exception;
        }

        return $user;
    }
}
