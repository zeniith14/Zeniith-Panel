<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\ZammadApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Per ogni cliente già collegato a un'Organizzazione Zammad
 * (Customer::zammad_organization_id), crea un contatto cliente su Zammad
 * (nome "Segreteria", cognome = ragione sociale del cliente) con gli stessi dati dell'Organizzazione (indirizzo) ed
 * email/telefono - se il cliente non li ha, si va a prendere quelli dal
 * profilo Danea importato (Customer::daneaProfile).
 *
 * Password: generata casuale e diversa per ognuno (mai la stessa per tutti
 * - un cliente con la password di un altro potrebbe entrare nel suo
 * portale/ticket), stampata a schermo qui: comunicala tu stesso a ogni
 * cliente, il comando non manda email per conto tuo.
 */
#[Signature('zammad:create-secretary-contacts {--dry-run : Mostra solo cosa farebbe, senza creare nulla su Zammad}')]
#[Description('Crea su Zammad un contatto cliente (nome = azienda) per ogni cliente gia collegato a un\'Organizzazione')]
class CreateZammadSecretaryContacts extends Command
{
    public function handle(ZammadApiService $zammad): int
    {
        if (! $zammad->isConfigured()) {
            $this->error('Zammad non è configurato (ZAMMAD_URL/ZAMMAD_API_TOKEN mancanti).');

            return self::FAILURE;
        }

        $dryRun = $this->option('dry-run');

        // 'daneaProfile' esiste solo se il plugin danea-sync e' installato
        // (registra la relazione su Customer via resolveRelationUsing).
        $hasDaneaProfile = (new Customer())->isRelation('daneaProfile');
        $with = $hasDaneaProfile ? ['daneaProfile', 'sites'] : ['sites'];

        $customers = Customer::query()
            ->whereNotNull('zammad_organization_id')
            ->with($with)
            ->orderBy('name')
            ->get();

        if ($customers->isEmpty()) {
            $this->info('Nessun cliente ha ancora un\'Organizzazione Zammad collegata.');

            return self::SUCCESS;
        }

        $created = [];
        $skipped = [];

        foreach ($customers as $customer) {
            $daneaProfile = $hasDaneaProfile ? $customer->daneaProfile : null;
            $email = ZammadApiService::firstValidEmail($customer->email) ?? ZammadApiService::firstValidEmail($daneaProfile?->email);
            if ($email === null) {
                $skipped[] = "{$customer->name}: nessuna email (né nel gestionale né su Danea), impossibile creare un contatto Zammad senza email.";

                continue;
            }

            if ($zammad->organizationHasMembers((int) $customer->zammad_organization_id)) {
                $skipped[] = "{$customer->name}: l'organizzazione ha già un utente su Zammad.";

                continue;
            }

            $phone = $customer->phone ?: $daneaProfile?->phone ?: $daneaProfile?->mobile;
            $address = $customer->operationalSite()?->fullAddress();
            $password = Str::password(20);

            if ($dryRun) {
                $created[] = ['name' => $customer->name, 'email' => $email, 'password' => '(dry-run, non generata)'];

                continue;
            }

            $result = $zammad->createUser([
                'firstname' => 'Segreteria',
                'lastname' => $customer->name,
                'email' => $email,
                'phone' => $phone,
                'address' => $address,
                'organization_id' => $customer->zammad_organization_id,
                'password' => $password,
                'roles' => ['Customer'],
            ]);

            if ($result === null || ! isset($result['id'])) {
                $skipped[] = "{$customer->name}: Zammad ha rifiutato la creazione (email {$email} già in uso su Zammad? controlla i log).";

                continue;
            }

            $created[] = ['name' => $customer->name, 'email' => $email, 'password' => $password];
        }

        if ($created !== []) {
            $this->info($dryRun ? 'Verrebbero creati questi contatti:' : 'Contatti creati - segna queste password, non verranno mostrate di nuovo:');
            $this->table(['Cliente', 'Email', 'Password'], $created);
        }

        if ($skipped !== []) {
            $this->warn('Saltati:');
            foreach ($skipped as $reason) {
                $this->line("- {$reason}");
            }
        }

        return self::SUCCESS;
    }
}
