<?php

namespace App\Support;

use App\Contracts\CompanyProfile;

/** Senza altri dati conosciamo solo il nome dell'applicazione. */
final class DefaultCompanyProfile implements CompanyProfile
{
    public function name(): string
    {
        return (string) config('app.name');
    }

    public function lines(): array
    {
        return [];
    }
}
