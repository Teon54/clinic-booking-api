<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Booking confirmation. Locally the mailer is the `log` driver; in production
 * point MAIL_MAILER at a real provider, or add an SMS channel here
 * (e.g. Kavenegar) — the notification itself does not change.
 */
class AppointmentBooked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Appointment $appointment,
        public readonly bool $confirmed = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->appointment->loadMissing(['doctor', 'service']);
        $verb = $this->confirmed ? 'confirmed' : 'received';

        return (new MailMessage)
            ->subject("Appointment {$verb} — {$a->service->name}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your appointment with Dr. {$a->doctor->name} for {$a->service->name} has been {$verb}.")
            ->line('Time: '.$a->starts_at->format('Y-m-d H:i'))
            ->line('Status: '.$a->status->value);
    }
}
