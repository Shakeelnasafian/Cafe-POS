<?php

use App\Models\User;
use App\Services\BackupService;
use App\Services\OrderAlerts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

use function Laravel\Prompts\password;

Artisan::command('backup:run {--keep=30 : Days to keep}', function (BackupService $backups) {
    $this->info('Created '.$backups->create('daily'));
    $this->info('Removed '.$backups->prune((int) $this->option('keep')).' old backups');
})->purpose('Back up the database and menu pictures');

Artisan::command('app:admin {username} {--name=Owner}', function () {
    $secret = password('Password (8 characters or more)', required: true, validate: fn ($v) => strlen($v) < 8 ? 'Use at least 8 characters.' : null);
    User::updateOrCreate(['username' => $this->argument('username')], ['name' => $this->option('name'), 'password' => $secret, 'role' => 'admin', 'is_active' => true]);
    $this->info('Admin saved. You can sign in now.');
})->purpose('Create an admin, or reset one who is locked out');

Schedule::call(fn () => app(OrderAlerts::class)->sendWaiting())->name('order-alerts')->everyMinute()->withoutOverlapping(10);
Schedule::command('backup:run')->dailyAt('05:30');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
