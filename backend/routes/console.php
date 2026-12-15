<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 期限切れゲストの削除（処理の中身は app/Console/Commands/DeleteExpiredGuestsCommand.php）
// アプリ全体の時刻は UTC のままにし、このスケジュールだけ日本時間の毎日 04:00 に動かす
Schedule::command('guests:delete-expired')
    ->dailyAt('04:00')
    ->timezone('Asia/Tokyo');
