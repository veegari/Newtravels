<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingLifecycleNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $module,
        private readonly string $reference,
        private readonly string $subjectLine,
        private readonly string $message,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subjectLine)
            ->greeting('Hello,')
            ->line($this->message)
            ->line('Booking reference: '.$this->reference)
            ->line('Service: '.ucfirst($this->module))
            ->action('View booking', url('/bookings/'.$this->module.'/'.$this->reference))
            ->line('Please keep this reference for your records.');
    }
}
