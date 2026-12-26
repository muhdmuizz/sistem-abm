<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('abm:security-alerts {--status : Show durable counts without sending} {--outstanding : Show safe operational metadata} {--retry-blocked= : Requeue a confirmed pre-handoff block without sending}', function (\App\Services\SecurityAlertDelivery $delivery) {
    if ($this->option('retry-blocked') !== null) {
        $id = filter_var($this->option('retry-blocked'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        return $id !== false && $delivery->retryBlocked($id) ? 0 : 1;
    }
    $result = $this->option('outstanding') ? $delivery->outstanding()
        : ($this->option('status') ? $delivery->status() : $delivery->run());
    $this->line(json_encode($result, JSON_THROW_ON_ERROR));
})->purpose('Process security alert deliveries only when explicitly enabled');

\Illuminate\Support\Facades\Schedule::command('abm:security-alerts')
    ->everyMinute()->when(fn () => config('security-alerts.enabled'))->withoutOverlapping(5);
