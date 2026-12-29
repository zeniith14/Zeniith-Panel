<?php

namespace Modules\Sales\Support;

use App\Events\ContractAccepted;
use App\Events\QuoteAccepted;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sales\Models\AcceptanceLink;

/** Registra la risposta del cliente, una volta sola per versione. */
final class AcceptanceDecision
{
    /**
     * @param  array{name: string, email: string, ip: string|null, user_agent: string|null}  $signer
     * @return bool Falso se nel frattempo il link non vale più o qualcuno ha già risposto.
     */
    public function record(AcceptanceLink $link, string $decision, array $signer): bool
    {
        $pdf = Storage::disk('local')->get($link->version->path);

        // Il PDF deve essere ancora quello generato.
        if ($pdf === null || ! hash_equals($link->version->checksum, hash('sha256', $pdf))) {
            return false;
        }

        return DB::transaction(function () use ($link, $decision, $signer, $pdf): bool {
            // Il blocco sulla versione mette in fila due risposte da link diversi.
            $version = DocumentVersion::query()->with('document')->lockForUpdate()->findOrFail($link->document_version_id);
            $current = AcceptanceLink::query()->lockForUpdate()->findOrFail($link->id);
            $current->setRelation('version', $version);

            if ($current->decided_at !== null || ! $current->isReadable()
                || AcceptanceLink::query()->where('document_version_id', $version->id)->whereNotNull('decided_at')->lockForUpdate()->value('id') !== null) {
                return false;
            }

            // La condizione nella scrittura vale anche dove il blocco è ignorato (SQLite).
            $written = AcceptanceLink::query()->whereKey($current->id)->whereNull('decided_at')->update([
                'decision' => $decision,
                'decided_at' => now(),
                'signer_name' => $signer['name'],
                'signer_email' => $signer['email'],
                'signer_ip' => $signer['ip'],
                'user_agent' => mb_substr((string) $signer['user_agent'], 0, 500),
                'pdf_sha256' => hash('sha256', $pdf),
            ]);

            if ($written !== 1) {
                return false;
            }

            if ($decision === AcceptanceLink::ACCEPTED) {
                $event = $version->document->type === 'contract' ? ContractAccepted::class : QuoteAccepted::class;

                DB::afterCommit(fn () => $event::dispatch($version, $signer['name'], $signer['email']));
            }

            return true;
        });
    }
}
