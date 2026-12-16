<?php

namespace App\Http\Controllers;

use App\Jobs\SendPortalMail;
use App\Models\User;
use App\Rules\BcryptPassword;
use App\Services\Audit;
use App\Services\PortalOptions;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AccessController
{
    public function session(Request $request): array
    {
        return ['csrf' => csrf_token(), 'user' => $request->user() ? $this->account($request->user()) : null];
    }

    public function me(Request $request): array
    {
        return ['user' => $this->account($request->user())];
    }

    public function login(Request $request): array
    {
        $data = $request->validate(['login' => 'required|string|max:190', 'password' => 'required|string|max:255']);
        $key = str_contains($data['login'], '@') ? 'email' : 'username';

        if (strlen($data['password']) > 72 || str_contains($data['password'], "\0") ||
            ! Auth::attempt([$key => strtolower($data['login']), 'password' => $data['password'], 'is_active' => true])) {
            Audit::record(null, 'login_failed');
            throw ValidationException::withMessages(['login' => __('portal.invalid_login')]);
        }

        $request->session()->regenerate();
        Audit::record($request->user()->id, 'login');

        return $this->session($request);
    }

    public function logout(Request $request)
    {
        Audit::record($request->user()->id, 'logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function locale(Request $request): array
    {
        $locale = $request->validate(['locale' => 'required|in:es,en'])['locale'];
        if (! $request->user()->isShared()) {
            $request->user()->update(['preferred_locale' => $locale]);
        }

        return $this->me($request);
    }

    public function recover(Request $request)
    {
        $email = strtolower($request->validate(['email' => 'required|email|max:190'])['email']);

        Password::sendResetLink(['email' => $email, 'is_active' => true], function (User $user, string $token) {
            SendPortalMail::dispatch($user->id, 'reset_password', actionPath: '/reset?'.http_build_query([
                'token' => $token, 'email' => $user->email,
            ]));
        });

        return response()->noContent();
    }

    public function reset(Request $request)
    {
        $data = $request->validate($this->passwordRules() + ['email' => 'required|email|max:190']);
        $data['email'] = strtolower($data['email']);
        $result = DB::transaction(function () use ($data) {
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data + ['is_active' => true], function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                Audit::record($user->id, 'password_reset');
                event(new PasswordReset($user));
            });
        });
        if ($result !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => __('portal.invalid_link')]);
        }

        return response()->noContent();
    }

    public function accept(Request $request)
    {
        $data = $request->validate($this->passwordRules());
        DB::transaction(function () use ($data) {
            $token = hash('sha256', $data['token']);
            $candidate = DB::table('user_invitations')->where('token', $token)->value('user_id');
            $user = User::lockForUpdate()->find($candidate);
            $invitation = DB::table('user_invitations')->where('token', $token)
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $invitation || ! $user || $user->is_active) {
                throw ValidationException::withMessages(['token' => __('portal.invalid_link')]);
            }
            $user->update(['password' => $data['password'], 'is_active' => true]);
            DB::table('user_invitations')->where('user_id', $user->id)->delete();
            Audit::record($user->id, 'invitation_accepted');
        });

        return response()->noContent();
    }

    private function passwordRules(): array
    {
        return [
            'token' => 'required|string|max:150',
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(12), new BcryptPassword],
        ];
    }

    private function account(User $user): array
    {
        return $user->only(['id', 'name', 'account_type', 'account_mode', 'internal_role', 'preferred_locale'])
            + ['uploads' => PortalOptions::uploads()];
    }
}
