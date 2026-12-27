<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccommodationOrderReceivedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly array $details) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = (string) ($this->details['reference'] ?? '');
        $name = trim((string) ($this->details['customer_name'] ?? ''));
        $mail = (new MailMessage)
            ->subject('We received your Umepata booking request ('.$reference.')')
            ->greeting($name !== '' ? 'Hello '.$name.',' : 'Hello,')
            ->line('Thank you for choosing Umepata. We have received your accommodation booking request.')
            ->line('Booking reference: '.$reference)
            ->line('Property: '.((string) ($this->details['property_name'] ?? 'Accommodation')));

        if (filled($this->details['room_name'] ?? null)) {
            $mail->line('Room: '.(string) $this->details['room_name']);
        }

        return $mail
            ->line('Stay: '.((string) ($this->details['checkin'] ?? '—')).' to '.((string) ($this->details['checkout'] ?? '—')))
            ->line('Guests: '.((string) ($this->details['guest_count'] ?? 0)))
            ->line('Rooms: '.((string) ($this->details['room_count'] ?? 1)))
            ->line('Quoted amount: '.((string) ($this->details['amount'] ?? '—')))
            ->line('Our team is checking availability with the property. We will email you once availability is confirmed, together with payment instructions.')
            ->line('No payment has been taken at this stage.')
            ->line('Please keep your booking reference for future communication.');
    }
}
