<?php

namespace Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Appointments\Mail\AppointmentMail;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Models\AppointmentType;
use Modules\Appointments\Support\Calendar;

/** La pagina dove il cliente prenota, aperta a tutti solo per i tipi pubblici. */
class BookingController extends Controller
{
    public function __construct(private readonly Calendar $calendar) {}

    public function show(Request $request, string $slug): View
    {
        $type = $this->publicType($slug);
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? null;
        $today = LocalDate::today();

        // Senza una data scelta si parte dal primo giorno con posto.
        for ($offset = 0; $date === null && $offset <= $type->max_days_ahead; $offset++) {
            $candidate = $today->copy()->addDays($offset);
            if ($this->calendar->freeSlots($type, $candidate) !== []) {
                $date = $candidate->toDateString();
            }
        }
        $date ??= $today->toDateString();

        return view('appointments::booking.show', [
            'type' => $type,
            'date' => $date,
            'today' => $today,
            'slots' => $this->calendar->freeSlots($type, Carbon::parse($date)),
        ]);
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $type = $this->publicType($slug);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Campo invisibile: lo compilano solo i programmi automatici.
            'website' => ['prohibited'],
        ], ['time.*' => 'Scegli un orario.']);

        try {
            $appointment = $this->calendar->book($type, Carbon::parse("{$data['date']} {$data['time']}"),
                collect($data)->only('contact_name', 'contact_email', 'contact_phone', 'notes')->all());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['time' => $e->getMessage()])->withInput();
        }

        $this->notify($appointment, 'booked');

        return back()->with('status', 'Prenotato per il '.$appointment->starts_at->format('d/m/Y \a\l\l\e H:i').'. Ti abbiamo mandato la conferma.');
    }

    public function manage(Appointment $appointment): View
    {
        $appointment->load('type');
        $future = $appointment->status === 'confirmed' && $appointment->starts_at->gt(LocalDate::wallClock());

        return view('appointments::booking.manage', [
            'appointment' => $appointment,
            'cancelUrl' => $this->signed('booking.cancel', $appointment),
            'moveUrl' => $this->signed('booking.move', $appointment),
            'canChange' => $future,
            'choices' => $future && $appointment->type->is_public ? $this->choices($appointment) : [],
        ]);
    }

    public function cancel(Appointment $appointment): View
    {
        if ($appointment->status === 'confirmed' && $appointment->starts_at->gt(LocalDate::wallClock())) {
            $appointment->update(['status' => 'cancelled']);
            $this->notify($appointment, 'booked');
        }

        return $this->manage($appointment);
    }

    public function move(Request $request, Appointment $appointment): View
    {
        abort_unless($appointment->status === 'confirmed' && $appointment->starts_at->gt(LocalDate::wallClock()) && $appointment->type->is_public, 404);
        $slot = $request->validate(['slot' => ['required', 'date_format:Y-m-d H:i']], ['slot.*' => 'Scegli il nuovo orario.'])['slot'];

        try {
            $this->calendar->reschedule($appointment, Carbon::parse($slot), fromPublic: true);
        } catch (InvalidArgumentException $e) {
            return $this->manage($appointment)->withErrors(['slot' => $e->getMessage()]);
        }

        $this->notify($appointment, 'moved');

        return $this->manage($appointment);
    }

    /** Al cliente e alla persona incaricata. */
    private function notify(Appointment $appointment, string $reason): void
    {
        if ($appointment->contact_email) {
            Mail::to($appointment->contact_email)->queue(new AppointmentMail($appointment, $reason));
        }
        if ($appointment->user?->email) {
            Mail::to($appointment->user->email)->queue(new AppointmentMail($appointment, $reason, forStaff: true));
        }
    }

    /** @return array<string, list<string>> data => orari liberi, per le prossime due settimane con posto */
    private function choices(Appointment $appointment): array
    {
        $choices = [];
        $today = LocalDate::today();
        for ($offset = 0; $offset <= $appointment->type->max_days_ahead && count($choices) < 14; $offset++) {
            $day = $today->copy()->addDays($offset);
            if ($slots = $this->calendar->freeSlots($appointment->type, $day, $appointment->id)) {
                $choices[$day->toDateString()] = $slots;
            }
        }

        return $choices;
    }

    private function signed(string $route, Appointment $appointment): string
    {
        return url(URL::temporarySignedRoute($route, now()->addHours(2), ['appointment' => $appointment->id], absolute: false));
    }

    private function publicType(string $slug): AppointmentType
    {
        return AppointmentType::query()->where('slug', $slug)->where('is_public', true)->where('is_active', true)->firstOrFail();
    }
}
