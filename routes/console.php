<?php

use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
use App\Domains\Ledger\Models\Hold;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('ledger:release-expired-holds', function () {
    $released = 0;
    $failed = 0;
    Hold::where('status', 'active')->where('expires_at', '<=', now())
        ->chunkById(100, function ($holds) use (&$released, &$failed) {
            foreach ($holds as $hold) {
                try {
                    app(VoidHoldAction::class)->execute($hold, 'Automatic expiry release');
                    $released++;
                } catch (InvalidHoldStateException) {
                    // Another worker settled the hold after it was selected.
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }
        });
    $this->info("Released {$released} expired holds; {$failed} failed.");

    return $failed > 0 ? 1 : 0;
})->purpose('Release expired reservations using balanced refund journals');

Schedule::command('ledger:release-expired-holds')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
