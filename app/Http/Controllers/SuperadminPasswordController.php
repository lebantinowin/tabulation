<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SuperadminPasswordController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['bail', 'required', 'string'],
            'password' => [
                'bail', 'required', 'string', 'min:16', 'different:current_password',
                function (string $attribute, string $value, Closure $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Use at most 72 bytes and no null characters.');
                    }
                },
            ],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ], [
            'password.different' => 'Choose a password different from your current one.',
            'password_confirmation.same' => 'The new passwords do not match.',
        ], ['password' => 'new password']);

        DB::transaction(function () use ($request, $data) {
            // Check against the latest hash even if two changes arrive together.
            $user = User::where('role', 'superadmin')->lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }

            $user->password = Hash::make($data['password']);
            $user->password_changed = true;
            $user->setRememberToken(Str::random(60));
            $user->save();
            Password::broker()->deleteToken($user);

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }

            AuditLog::log('password_changed', 'Superadmin changed their password');
        });

        $request->session()->regenerate(true);

        return to_route('superadmin.site-admin')->with('success', 'Password changed successfully.');
    }
}
