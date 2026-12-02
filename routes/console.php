<?php

use App\Models\Message;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete emails older than their inbox's retention period. On shared hosting, add one cron job:
// * * * * * cd /path/to/inbox-lab && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('model:prune', ['--model' => [Message::class]])->hourly();
