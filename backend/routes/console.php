<?php

use App\Models\User;
use App\Rules\BcryptPassword;
use App\Services\Audit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Schedule::command('queue:work database --queue=emails --stop-when-empty --max-time=50 --timeout=30 --tries=3')
    ->everyMinute()->withoutOverlapping(5);

Artisan::command('portal:admin {email} {username} {--name=Administrator}', function () {
    $password = $this->secret('Password (at least 12 characters)');
    $data = Validator::make([
        'email' => strtolower($this->argument('email')), 'username' => strtolower($this->argument('username')),
        'password' => $password, 'name' => $this->option('name'),
    ], [
        'email' => 'required|email|max:190|unique:users', 'username' => 'required|alpha_dash:ascii|max:80|unique:users',
        'password' => ['required', 'string', Password::min(12), new BcryptPassword], 'name' => 'required|string|max:120',
    ])->validate();

    $user = User::create($data + ['account_type' => 'internal', 'internal_role' => 'administrator', 'is_active' => true]);
    Audit::record($user->id, 'bootstrap_admin');

    $this->info('Administrator created.');
})->purpose('Create an initial portal administrator');

Artisan::command('portal:demo {--password=}', function () {
    abort_unless(app()->environment('local'), 403);
    (new App\Services\DemoData)->seed($this->option('password') ?: $this->secret('Choose a local demo password (12–72 characters)'));
    $this->info('Demo accounts created: ana.demo, equipo.demo, soporte.demo, dev.demo and admin.demo.');
})->purpose('Create optional sample accounts and tickets for local development');
