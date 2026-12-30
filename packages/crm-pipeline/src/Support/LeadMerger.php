<?php

namespace Modules\CrmPipeline\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\CrmPipeline\Models\Lead;
use Modules\CrmPipeline\Models\LeadActivity;

/** Trova i lead doppi e li unisce in uno, senza perdere storia né cose da fare. */
final class LeadMerger
{
    /** Stessa email, stesso telefono o stessa azienda. */
    public function duplicates(Lead $lead, Builder $visible): Collection
    {
        $email = mb_strtolower(trim((string) $lead->email));
        $phone = $this->digits($lead->phone);
        $company = mb_strtolower(trim($lead->company_name));

        return $visible->whereKeyNot($lead->id)->get()
            ->filter(fn (Lead $other): bool => ($email !== '' && mb_strtolower(trim((string) $other->email)) === $email)
                || ($phone !== '' && $this->digits($other->phone) === $phone)
                || mb_strtolower(trim($other->company_name)) === $company)
            ->values();
    }

    /** Tiene $lead: riempie i suoi campi vuoti, eredita storia e attività, poi elimina il doppione. */
    public function merge(Lead $lead, Lead $duplicate, User $by): void
    {
        DB::transaction(function () use ($lead, $duplicate, $by): void {
            foreach (['contact_name', 'email', 'phone', 'source', 'estimated_value', 'expected_close_date', 'owner_id', 'customer_id'] as $field) {
                if (blank($lead->{$field})) {
                    $lead->{$field} = $duplicate->{$field};
                }
            }
            $lead->priority = max((int) $lead->priority, (int) $duplicate->priority);
            $lead->notes = implode("\n\n", array_filter([$lead->notes, $duplicate->notes])) ?: null;
            $lead->save();

            LeadActivity::query()->where('lead_id', $duplicate->id)->update(['lead_id' => $lead->id]);
            $duplicate->todos()->update(['subject_id' => $lead->id]);
            LeadActivity::query()->create([
                'lead_id' => $lead->id,
                'type' => 'note',
                'content' => "Unito il doppione «{$duplicate->company_name}».",
                'created_by' => $by->id,
            ]);

            $duplicate->delete();
        });
    }

    private function digits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        // Gli ultimi nove: con o senza prefisso internazionale è lo stesso numero.
        return strlen($digits) >= 6 ? substr($digits, -9) : '';
    }
}
