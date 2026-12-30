<?php

namespace Modules\Signatures\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Signatures\Models\SignatureRequest;

/** Permette di collegare documenti del core a una richiesta di firma (codice SIG-...). */
final class SignatureLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'signature_request';
    }

    public function label(): string
    {
        return 'Richiesta di firma';
    }

    public function find(string $code): ?int
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        return SignatureRequest::query()->where('code', $code)->value('id');
    }

    public function describe(int $id): ?array
    {
        $request = SignatureRequest::query()->find($id);

        if ($request === null) {
            return null;
        }

        return [
            'title' => "{$request->code} — {$request->title}",
            'url' => route('signatures.show', $request),
            'customer_id' => $request->customer_id,
        ];
    }
}
