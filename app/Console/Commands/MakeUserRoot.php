<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeUserRoot extends Command
{
    /**
     * php artisan user:make-root email@esempio.it
     *
     * Serve soprattutto per il primissimo root: finché non esiste ancora
     * nessun root, nessuno può usare "Gestione utenti" (è root-only) per
     * promuovere se stesso.
     */
    protected $signature = 'user:make-root {email : Email dell\'utente già registrato da promuovere a root}';

    protected $description = 'Promuove un utente esistente a root (superutente)';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("Nessun utente trovato con l'email: {$email}");
            $this->line('Deve prima registrarsi da /register.');

            return self::FAILURE;
        }

        // 'role' non è mass-assignabile via update() di proposito (vedi
        // #[Fillable] su App\Models\User); questo comando è un'operazione
        // deliberata da riga di comando, forceFill è sicuro qui.
        $user->forceFill(['role' => 'root'])->save();

        $this->info("{$user->name} ({$user->email}) è ora root.");

        return self::SUCCESS;
    }
}
