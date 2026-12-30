<?php

namespace Modules\Appointments\Console;

use App\Support\LocalDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Modules\Appointments\Mail\AppointmentMail;
use Modules\Appointments\Models\Appointment;

/** Il giorno prima ricorda l'appuntamento al cliente, una volta sola. */
class SendReminders extends Command
{
    protected $signature = 'appointments:remind';

    protected $description = 'Manda il promemoria degli appuntamenti di domani.';

    public function handle(): int
    {
        $tomorrow = LocalDate::today()->addDay();
        $sent = 0;

        $appointments = Appointment::query()->where('status', 'confirmed')->whereNull('reminder_sent_at')->whereNotNull('contact_email')
            ->where('starts_at', '>=', $tomorrow->copy()->startOfDay())->where('starts_at', '<=', $tomorrow->copy()->endOfDay())->get();

        foreach ($appointments as $appointment) {
            // Segnato prima di accodare: due giri insieme non mandano due email.
            if (Appointment::query()->whereKey($appointment->id)->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]) === 1) {
                Mail::to($appointment->contact_email)->queue(new AppointmentMail($appointment, 'reminder'));
                $sent++;
            }
        }

        $this->info("Promemoria inviati: {$sent}.");

        return self::SUCCESS;
    }
}
