<?php

namespace Modules\Appointments\Models;

use App\Models\User;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppointmentType extends Model
{
    /** @use HasFactory<AppointmentTypeFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'description', 'location', 'duration_minutes', 'working_days',
        'work_start', 'work_end', 'min_notice_hours', 'max_days_ahead', 'is_public', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'working_days' => 'array', 'duration_minutes' => 'integer', 'min_notice_hours' => 'integer',
            'max_days_ahead' => 'integer', 'is_public' => 'boolean', 'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): AppointmentTypeFactory
    {
        return AppointmentTypeFactory::new();
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'appointment_type_user')->orderBy('name');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
