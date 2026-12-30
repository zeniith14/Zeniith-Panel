<?php

namespace Modules\Events\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Events\Models\Event;

final class Registrations
{
    /**
     * Iscrive controllando i posti con l'evento bloccato, così due richieste
     * insieme non prendono l'ultimo posto. Chi è già iscritto non occupa un altro posto.
     *
     * @param  array{name: string, email: string, phone?: string|null}  $data
     */
    public function register(Event $event, array $data): void
    {
        DB::transaction(function () use ($event, $data): void {
            $locked = Event::query()->lockForUpdate()->findOrFail($event->id);
            $email = mb_strtolower($data['email']);
            $existing = $locked->registrations()->where('email', $email)->first();
            if ($existing !== null && $existing->status !== 'cancelled') {
                return;
            }
            if ($locked->seats !== null && $locked->taken() >= $locked->seats) {
                throw new InvalidArgumentException('I posti sono esauriti.');
            }
            $values = ['name' => $data['name'], 'email' => $email, 'phone' => $data['phone'] ?? null, 'status' => 'registered'];
            $existing ? $existing->update($values) : $locked->registrations()->create($values);
        }, 3);
    }
}
