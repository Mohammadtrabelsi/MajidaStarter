<?php

namespace App\Listeners;

use App\Notifications\QueueJobFailed;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Surfaces queue failures instead of leaving them silently in failed_jobs:
 * a structured error log line (picked up by Sentry or any log shipper) and,
 * when QUEUE_FAILURE_ALERT_EMAIL is set, a mail to that address.
 */
class ReportFailedJob
{
    public function handle(JobFailed $event): void
    {
        $context = [
            'job' => $event->job->resolveName(),
            'queue' => $event->job->getQueue(),
            'connection' => $event->connectionName,
            'attempts' => $event->job->attempts(),
            'exception' => $event->exception::class,
            'message' => $event->exception->getMessage(),
        ];

        Log::error('Queue job failed', $context);

        $to = config('queue.failure_alert_email');

        if (! $to) {
            return;
        }

        try {
            Notification::route('mail', $to)->notify(new QueueJobFailed($context));
        } catch (Throwable $e) {
            // Alerting must never turn a failed job into a second failure.
            Log::warning('Could not send the failed-job alert', ['message' => $e->getMessage()]);
        }
    }
}
