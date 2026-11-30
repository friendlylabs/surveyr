<?php

use App\Jobs\ExportResponses;
use App\Models\ApiRequest;
use App\Models\AuditLog;
use App\Models\Upload;
use App\Models\WebhookDelivery;
use App\Models\ZoneChange;
use App\Support\Connectors\Digests;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// uploads whose response was never sent (Upload::prunable), with their files; webhook deliveries and zones' saved
// change batches past their days; API calls past ApiRequest::KEEP_DAYS; audit entries past AuditLog::keepDays()
Schedule::command('model:prune', ['--model' => [Upload::class, WebhookDelivery::class, ZoneChange::class, ApiRequest::class, AuditLog::class]])->hourly();

// background exports (and their emailed links) last a day
Schedule::call(fn () => ExportResponses::prune())->hourly()->name('prune-exports');

// email digests whose hour has come (Connector::DIGEST)
Schedule::call(fn () => Digests::sendDue())->hourly()->name('send-digests')->withoutOverlapping();
