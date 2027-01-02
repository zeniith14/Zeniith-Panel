<?php

namespace App\Support\Updates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class UpdateChecker
{
    public function enabled(): bool
    {
        // La demo pubblica non la aggiorna chi la visita.
        return config('updates.enabled') && ! config('demo.enabled');
    }

    public function installed(): ?string
    {
        $file = config('updates.version_file');

        return File::exists($file) ? $this->normalize(File::get($file)) : null;
    }

    /**
     * Chiede a GitHub l'ultima versione pubblicata, al massimo una volta al
     * giorno. Se GitHub non risponde resta la risposta di prima.
     */
    public function check(): void
    {
        if (! $this->enabled() || $this->checkedToday()) {
            return;
        }

        $repository = config('updates.repository');

        try {
            $response = Http::acceptJson()->timeout(10)
                ->get("https://api.github.com/repos/{$repository}/releases/latest");
        } catch (ConnectionException) {
            return;
        }

        // 404: nessuna versione ancora pubblicata. È una risposta, non un errore.
        if (! $response->successful() && $response->status() !== 404) {
            return;
        }

        $version = $this->normalize((string) $response->json('tag_name'));

        File::put(config('updates.status_file'), json_encode([
            'checked_at' => now()->toIso8601String(),
            'version' => $version,
            'notes' => (string) $response->json('body'),
            // Costruito qui: nella pagina non finisce un indirizzo scelto da altri.
            'url' => $version ? "https://github.com/{$repository}/releases/tag/".rawurlencode((string) $response->json('tag_name')) : null,
        ], JSON_PRETTY_PRINT));
    }

    /**
     * La versione più nuova di quella installata, se c'è.
     *
     * @return array{version: string, notes: string, url: string}|null
     */
    public function available(): ?array
    {
        $status = $this->enabled() ? $this->status() : null;
        $installed = $this->installed();

        if (! $installed || ! ($status['version'] ?? null) || ! version_compare($status['version'], $installed, '>')) {
            return null;
        }

        return $status;
    }

    private function checkedToday(): bool
    {
        $checkedAt = $this->status()['checked_at'] ?? null;

        return $checkedAt !== null && now()->subDay()->isBefore($checkedAt);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function status(): ?array
    {
        return File::exists(config('updates.status_file')) ? File::json(config('updates.status_file')) : null;
    }

    private function normalize(string $version): ?string
    {
        return preg_match('/^v?(\d+\.\d+\.\d+)$/', trim($version), $match) === 1 ? $match[1] : null;
    }
}
