<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mail alert sent when a queued job exhausts its attempts. */
class QueueJobFailed extends Notification
{
    /** @param array<string, mixed> $context */
    public function __construct(private readonly array $context) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('['.config('app.name').'] Queue job failed: '.$this->context['job'])
            ->line('A queued job failed after '.$this->context['attempts'].' attempt(s).')
            ->line($this->context['exception'].': '.$this->context['message']);
    }
}
