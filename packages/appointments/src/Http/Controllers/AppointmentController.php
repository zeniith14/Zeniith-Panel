<?php

namespace Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Appointments\Mail\AppointmentMail;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Models\AppointmentType;
use Modules\Appointments\Support\Calendar;

class AppointmentController extends Controller
{
    public function __construct(private readonly Calendar $calendar, private readonly RecordVisibility $visibility) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);
        $monday = (isset($data['week']) ? Carbon::parse($data['week']) : LocalDate::today())->startOfWeek();

        $appointments = $this->visibility->scope(Appointment::query(), $request->user(), 'appointments', 'user_id')
            ->with('type:id,name', 'user:id,name', 'customer:id,name')
            ->where('starts_at', '>=', $monday)->where('starts_at', '<', $monday->copy()->addWeek())
            ->orderBy('starts_at')->get();

        $allowed = $this->visibility->userIds($request->user(), 'appointments');

        return view('appointments::index', [
            'monday' => $monday,
            'days' => $appointments->groupBy(fn (Appointment $a): string => $a->starts_at->toDateString()),
            'types' => AppointmentType::query()->where('is_active', true)->orderBy('name')->get(),
            'users' => User::query()->when($allowed !== null, fn ($q) => $q->whereKey($allowed))->orderBy('name')->get(['id', 'name']),
            'customers' => $request->user()->can('clients.view') ? Customer::query()->orderBy('name')->limit(500)->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'appointment_type_id' => ['required', Rule::exists('appointment_types', 'id')->where('is_active', true)],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'contact_name' => ['nullable', 'required_without:customer_id', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['contact_name.required_without' => 'Indica un cliente o un nome.']);

        abort_unless($this->visibility->allows($request->user(), 'appointments', (int) $data['user_id']), 403);
        abort_if(isset($data['customer_id']) && ! $request->user()->can('clients.view'), 403);

        $data['contact_name'] ??= Customer::query()->findOrFail($data['customer_id'])->name;

        try {
            $appointment = $this->calendar->schedule(AppointmentType::query()->findOrFail($data['appointment_type_id']),
                Carbon::parse($data['starts_at']), (int) $data['user_id'],
                collect($data)->only('customer_id', 'contact_name', 'contact_email', 'contact_phone', 'notes')->all());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['starts_at' => $e->getMessage()])->withInput();
        }

        if ($appointment->contact_email && $request->boolean('send_email')) {
            Mail::to($appointment->contact_email)->queue(new AppointmentMail($appointment));
        }
        // Chi fissa per un collega lo avvisa.
        if ($appointment->user_id !== $request->user()->id && $appointment->user?->email) {
            Mail::to($appointment->user->email)->queue(new AppointmentMail($appointment, forStaff: true));
        }

        return to_route('appointments.index', ['week' => $appointment->starts_at->toDateString()])->with('status', 'Appuntamento fissato.');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($this->visibility->allows($request->user(), 'appointments', $appointment->user_id), 403);

        if ($appointment->status === 'confirmed') {
            $appointment->update(['status' => 'cancelled']);
            if ($appointment->contact_email && $request->boolean('send_email')) {
                Mail::to($appointment->contact_email)->queue(new AppointmentMail($appointment));
            }
        }

        return back()->with('status', 'Appuntamento annullato.');
    }

    public function move(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($this->visibility->allows($request->user(), 'appointments', $appointment->user_id), 403);
        $data = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i']]);

        try {
            $this->calendar->reschedule($appointment, Carbon::parse($data['starts_at']), fromPublic: false);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['starts_at' => $e->getMessage()]);
        }

        if ($appointment->contact_email && $request->boolean('send_email')) {
            Mail::to($appointment->contact_email)->queue(new AppointmentMail($appointment, 'moved'));
        }

        return to_route('appointments.index', ['week' => $appointment->starts_at->toDateString()])->with('status', 'Appuntamento spostato.');
    }

    public function types(Request $request): View
    {
        return view('appointments::types', [
            'types' => AppointmentType::query()->with('staff:id,name')->withCount('appointments')->orderBy('name')->get(),
            'editing' => $request->filled('edit') ? AppointmentType::query()->with('staff')->findOrFail($request->integer('edit')) : null,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveType(Request $request, ?AppointmentType $appointmentType = null): RedirectResponse
    {
        $type = $appointmentType ?? new AppointmentType;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:200'],
            'duration_minutes' => ['required', 'integer', 'between:5,480'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i', 'after:work_start'],
            'min_notice_hours' => ['required', 'integer', 'between:0,720'],
            'max_days_ahead' => ['required', 'integer', 'between:1,180'],
            'staff' => ['required', 'array', 'min:1'],
            'staff.*' => ['integer', 'exists:users,id'],
        ], ['staff.required' => 'Scegli almeno una persona.']);

        if (! $type->exists) {
            // L'indirizzo pubblico resta quello anche se il nome cambia.
            $base = Str::slug($data['name']) ?: 'appuntamento';
            $slug = $base;
            for ($i = 2; AppointmentType::query()->where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            $type->slug = $slug;
        }

        $type->fill([
            ...collect($data)->except('staff')->all(),
            'working_days' => array_map(intval(...), $data['working_days']),
            'is_public' => $request->boolean('is_public'),
            'is_active' => $request->boolean('is_active'),
        ])->save();
        $type->staff()->sync($data['staff']);

        return to_route('appointments.types')->with('status', 'Tipo di appuntamento salvato.');
    }
}
