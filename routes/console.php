<?php

use App\Enums\StaffRole;
use App\Models\User;
use App\Services\Audit;
use App\Services\OrderService;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/*
| First administrator bootstrap. There is no default account or password:
| the operator runs this once and types (or pipes) a password.
*/
Artisan::command('sendian:create-admin {email} {--name=Administrator} {--role=admin}', function (string $email) {
    $role = StaffRole::tryFrom((string) $this->option('role'));
    if (! $role) {
        $this->error('Unknown role. Use one of: '.implode(', ', array_column(StaffRole::cases(), 'value')));

        return 1;
    }
    $password = getenv('SENDIAN_ADMIN_PASSWORD') ?: $this->secret('Password (min 10 characters, letters and numbers)');
    $validator = Validator::make(['email' => mb_strtolower($email), 'password' => $password], [
        'email' => ['required', 'email', 'unique:users,email'],
        'password' => ['required', Password::defaults()],
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $user = User::create([
        'name' => $this->option('name'), 'email' => mb_strtolower($email), 'password' => $password,
        'type' => 'staff', 'staff_role' => $role, 'email_verified_at' => now(),
    ]);
    Audit::log('staff.bootstrap_created', $user, null, ['email' => $user->email, 'role' => $role->value]);
    $this->info("Staff account created: {$user->email} ({$role->value}). Sign in and set up two-factor authentication.");

    return 0;
})->purpose('Create a staff account (first administrator bootstrap)');

Artisan::command('sendian:seed-demo-if-empty', function () {
    if (app()->isProduction()) {
        $this->warn('Demo data is never seeded when APP_ENV=production.');

        return 0;
    }
    if (User::query()->exists()) {
        $this->info('The database already has accounts; demo data was not seeded.');

        return 0;
    }
    $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

    return 0;
})->purpose('Load the fictional demo data set once, into an empty non-production database');

Artisan::command('sendian:expire-reservations', function (OrderService $orders) {
    $result = $orders->expireReservations();
    $this->info("Cancelled {$result['cancelled']} unpaid order(s); flagged {$result['flagged']} for staff review.");
})->purpose('Release stock held by unpaid bank-transfer orders past the reservation window');

Schedule::command('sendian:expire-reservations')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn () => Cache::put('sendian:scheduler:heartbeat', now(), 3600))->everyMinute()->name('scheduler-heartbeat');
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('auth:clear-resets')->daily();
