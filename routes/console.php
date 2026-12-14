    <?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('arvella:purge-expired')->daily()->withoutOverlapping(30)->onOneServer();
Schedule::call(function (): void {
    DB::table('duo_rooms')->where('expires_at', '<', now())->delete();
    DB::table('print_jobs')->where('status', 'printing')->where('claimed_at', '<', now()->subMinutes(10))->update(['status' => 'queued', 'claimed_by' => null, 'claimed_at' => null, 'updated_at' => now()]);
})->name('arvella-recover-stalled-print-jobs')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
