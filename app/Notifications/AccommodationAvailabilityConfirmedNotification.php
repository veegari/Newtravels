<?php

namespace App\\Notifications;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Notifications\\Messages\\MailMessage;
use Illuminate\\Notifications\\Notification;

class AccommodationAvailabilityConfirmedNotification extends Notification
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
            ->subject('Availability confirmed — payment required ('.$reference.')')
            ->greeting($name !== '' ? 'Hello '.$name.',' : 'Hello,')
            ->line('Good news! Availability for your Umepata accommodation request has been confirmed.')
            ->line('Booking reference: '.$reference)
            ->line('Property: '.((string) ($this->details['property_name'] ?? 'Accommodation')))
            ->line('Stay: '.((string) ($this->details['checkin'] ?? '—')).' to '.((string) ($this->details['checkout'] ?? '—')))
            ->line('Total payable: '.((string) ($this->details['amount'] ?? '—')))
            ->line('Payment instructions:')
            ->line((string) ($this->details['payment_instructions'] ?? ''));

        if (filled($this->details['payment_deadline'] ?? null)) {
            $mail->line('Please complete payment by: '.(string) $this->details['payment_deadline']);
        }

        return $mail
            ->line('Use booking reference '.$reference.' as your payment reference.')
            ->line('Your booking is not yet confirmed as paid. It will be confirmed after Umepata verifies your payment.')
            ->line('Thank you for booking with Umepata.');
    }
}
