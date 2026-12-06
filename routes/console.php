<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('arvella:purge-expired')->daily();
Schedule::call(function (): void {
    Illuminate\Support\Facades\DB::table('duo_rooms')->where('expires_at', '<', now())->delete();
    Illuminate\Support\Facades\DB::table('print_jobs')->where('status', 'printing')->where('claimed_at', '<', now()->subMinutes(10))->update(['status' => 'queued', 'claimed_by' => null, 'claimed_at' => null, 'updated_at' => now()]);
})->everyFiveMinutes();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
