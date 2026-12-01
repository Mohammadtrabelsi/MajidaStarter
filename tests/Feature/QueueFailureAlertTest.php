<?php

namespace Tests\Feature;

use App\Notifications\QueueJobFailed;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class QueueFailureAlertTest extends TestCase
{
    private function failedEvent(): JobFailed
    {
        $job = $this->createMock(Job::class);
        $job->method('resolveName')->willReturn('App\\Jobs\\Example');
        $job->method('getQueue')->willReturn('default');
        $job->method('attempts')->willReturn(3);

        return new JobFailed('database', $job, new RuntimeException('boom'));
    }

    public function test_a_failed_job_is_logged_and_mailed_when_an_address_is_configured(): void
    {
        Notification::fake();
        Log::spy();
        config(['queue.failure_alert_email' => 'ops@example.test']);

        Event::dispatch($this->failedEvent());

        Log::shouldHaveReceived('error')->once()->with('Queue job failed', \Mockery::type('array'));
        Notification::assertSentOnDemand(QueueJobFailed::class);
    }

    public function test_no_mail_is_sent_without_an_address(): void
    {
        Notification::fake();
        Log::spy();
        config(['queue.failure_alert_email' => null]);

        Event::dispatch($this->failedEvent());

        Notification::assertNothingSent();
    }
}
