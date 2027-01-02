<?php

namespace App\Support\Updates;

use Illuminate\Support\Facades\File;

/**
 * La macchina che ospita il pannello. Da dentro il container non si vede:
 * la scrivono panel.sh e panel.ps1 a ogni installazione e aggiornamento.
 */
class HostSystem
{
    public const FAMILIES = ['windows', 'linux', 'macos'];

    public function record(string $family, string $name): void
    {
        File::put(config('updates.host_file'), json_encode(['family' => $family, 'name' => $name], JSON_PRETTY_PRINT));
    }

    public function name(): ?string
    {
        return $this->read('name');
    }

    /**
     * I comandi da lanciare sul server: uno se il sistema è noto, altrimenti entrambi.
     *
     * @return list<string>
     */
    public function updateCommands(): array
    {
        return match ($this->read('family')) {
            'windows' => ['.\panel.ps1 update'],
            'linux', 'macos' => ['sh panel.sh update'],
            default => ['sh panel.sh update', '.\panel.ps1 update'],
        };
    }

    private function read(string $key): ?string
    {
        $data = File::exists(config('updates.host_file')) ? File::json(config('updates.host_file')) : null;
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
