<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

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
        Validator::make($input, [
            ...$this->profileRules(),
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
        $user->save();

        return $user;
    }
}
