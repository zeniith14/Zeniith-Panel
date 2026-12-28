<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Cerca un utente del pannello dal nome detto a voce. Se il nome è comune a
 * più persone non sceglie: meglio un ticket non assegnato che assegnato male.
 */
class FindOperatorBySpokenName
{
    public function __invoke(string $spokenName): ?User
    {
        $words = $this->words($spokenName);
        if ($words === []) {
            return null;
        }

        $matches = User::query()->get()->filter(
            fn (User $user): bool => array_diff($words, $this->words($user->name)) === [],
        );

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** @return list<string> */
    private function words(string $name): array
    {
        return array_values(array_filter(explode(' ', Str::slug($name, ' '))));
    }
}
