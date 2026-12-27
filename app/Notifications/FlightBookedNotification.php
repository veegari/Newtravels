<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the Umepata team that a traveller paid by card and the airline booking went through. */
class FlightBookedNotification extends Notification
{
    use Queueable;

    /** @param array<string, string> $details label => value, shown in this order */
    public function __construct(private readonly array $details) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Flight booked and paid online')
            ->greeting('A flight was booked and paid for on the website.');

        foreach ($this->details as $label => $value) {
            if (trim($value) !== '') {
                $mail->line($label.': '.$value);
            }
        }

        return $mail
            ->line('Booked at '.now('Africa/Dar_es_Salaam')->format('d M Y H:i').' (Dar es Salaam time).')
            ->line('Traveller names and contact details are in the Nuitee dashboard under this booking.');
    }
}
