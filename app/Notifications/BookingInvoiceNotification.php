<?php

namespace App\\Notifications;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Notifications\\Messages\\MailMessage;
use Illuminate\\Notifications\\Notification;

class BookingInvoiceNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly array $details,
        private readonly string $invoiceUrl,
        private readonly bool $paymentReceived = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = (string) ($this->details['reference'] ?? '');
        $name = trim((string) ($this->details['customer_name'] ?? ''));
        $mail = (new MailMessage)
            ->subject($this->paymentReceived
                ? 'Payment received — booking confirmed ('.$reference.')'
                : 'Your Umepata accommodation invoice ('.$reference.')')
            ->greeting($name !== '' ? 'Hello '.$name.',' : 'Hello,')
            ->line($this->paymentReceived
                ? 'We have recorded your payment. Your Umepata accommodation booking is now marked as confirmed.'
                : 'Please find your Umepata accommodation invoice details below.')
            ->line('Booking reference: '.$reference)
            ->line('Accommodation: '.((string) ($this->details['property_name'] ?? 'Accommodation')))
            ->line('Stay: '.((string) ($this->details['checkin'] ?? '—')).' to '.((string) ($this->details['checkout'] ?? '—')))
            ->line('Total amount: '.((string) ($this->details['amount'] ?? '—')));

        if ($this->paymentReceived) {
            $mail->line('Payment status: PAID')
                ->line('Booking status: CONFIRMED');
        }

        return $mail
            ->action('View and print invoice', $this->invoiceUrl)
            ->line('This secure invoice link is available for 30 days.')
            ->line('Thank you for booking with Umepata.');
    }
}
