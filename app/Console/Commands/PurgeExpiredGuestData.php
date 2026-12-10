<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PurgeExpiredGuestData extends Command
{
    protected $signature = 'arvella:purge-expired';

    protected $description = 'Delete expired anonymous guest sessions and photo files.';

    public function handle(): int
    {
        DB::table('duo_rooms')->where('expires_at', '<', now())->delete();
        $sessions = DB::table('guest_sessions')->whereNotNull('expires_at')->where('expires_at', '<', now())->get();
        foreach ($sessions as $guest) {
            if ($guest->photo_url) {
                Storage::disk(config('filesystems.default', 'local'))->delete($guest->photo_url);
            }
            DB::table('guest_sessions')->where('id', $guest->id)->delete();
        }
        $this->info("Purged {$sessions->count()} expired guest sessions.");

        return self::SUCCESS;
    }
}
