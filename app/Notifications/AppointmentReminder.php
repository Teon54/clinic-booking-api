<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Appointment $appointment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->appointment->loadMissing(['doctor', 'service']);

        return (new MailMessage)
            ->subject("Reminder — {$a->service->name} tomorrow")
            ->greeting("Hello {$notifiable->name},")
            ->line("Reminder: your appointment with Dr. {$a->doctor->name} for {$a->service->name} is at ".$a->starts_at->format('Y-m-d H:i').'.');
    }
}
