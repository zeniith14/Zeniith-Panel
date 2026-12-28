<?php

namespace Modules\DaneaSync\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Modules\DaneaSync\Models\DaneaSyncCommand;
use Modules\DaneaSync\Models\DaneaSyncRun;
use Modules\DaneaSync\Support\DaneaLink;

class DaneaDatabaseController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($validated['q'] ?? ''));

        $profiles = DaneaCustomerProfile::query()
            ->with([
                'customer.sites' => fn ($query) => $query
                    ->whereHas('daneaLink', fn (Builder $link) => $link->whereNull('removed_at'))
                    ->with('externalIdentifiers')
                    ->orderBy('site_type')
                    ->orderBy('name'),
                'customer.externalIdentifiers',
                'customer.daneaContacts' => fn ($query) => $query->orderBy('name'),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('danea_code', 'like', "%{$search}%")
                        ->orWhere('fiscal_code', 'like', "%{$search}%")
                        ->orWhere('vat_number', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('danea-sync::admin.danea-database.index', [
            'profiles' => $profiles,
            'search' => $search,
            'profileCount' => DaneaCustomerProfile::query()->count(),
            'lastSync' => DaneaSyncRun::query()->latest('completed_at')->first(),
            'pendingCommand' => DaneaSyncCommand::query()->where('status', 'pending')->oldest()->first(),
            'connectivityCount' => DaneaLink::query(Customer::class)
                ->whereNotNull('synced_at')
                ->where('data->connectivity', true)
                ->count(),
            'siteCount' => DaneaLink::query(CustomerSite::class)
                ->whereNull('removed_at')
                ->count(),
            'contactCount' => DaneaCustomerContact::query()->count(),
            'fieldGroups' => $this->fieldGroups(),
        ]);
    }

    /**
     * Correzione (16/09/2026, code review Danea, "TOCTOU nelle richieste
     * manuali di sync"): controllo ("c'è già una richiesta in attesa?") e
     * creazione erano due passi separati, non atomici - due tecnici che
     * cliccano "Richiedi aggiornamento" quasi insieme (o un doppio click)
     * potevano entrambi trovare nessuna richiesta pendente e crearne due,
     * lasciando la seconda per sempre in stato "pending" (l'endpoint del
     * bot prende solo la più vecchia). `lockForUpdate()` dentro una
     * transazione fa sì che la seconda richiesta aspetti il commit della
     * prima prima di rileggere lo stato, invece di leggerlo in parallelo.
     */
    public function requestSync(Request $request): RedirectResponse
    {
        $created = DB::transaction(function () use ($request): bool {
            $hasPendingCommand = DaneaSyncCommand::query()
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();

            if ($hasPendingCommand) {
                return false;
            }

            DaneaSyncCommand::create([
                'requested_by' => $request->user()->id,
                'status' => 'pending',
                'requested_at' => now(),
            ]);

            return true;
        });

        return back()->with('status', $created
            ? 'Aggiornamento richiesto: il PC Danea lo eseguirà entro circa 60 secondi.'
            : 'Un aggiornamento Danea è già in attesa del PC Windows.');
    }

    /** @return array<string, array<string, string>> */
    private function fieldGroups(): array
    {
        return [
            'Identificativi e anagrafica' => [
                'danea_internal_id' => 'ID interno Danea',
                'danea_code' => 'Codice Danea',
                'name' => 'Nome / Ragione sociale',
                'fiscal_code' => 'Codice fiscale',
                'vat_number' => 'Partita IVA',
                'is_customer' => 'Cliente',
                'is_supplier' => 'Fornitore',
            ],
            'Indirizzo e contatti' => [
                'address' => 'Indirizzo',
                'postal_code' => 'CAP',
                'city' => 'Città',
                'province' => 'Provincia',
                'region' => 'Regione',
                'country' => 'Nazione',
                'contact' => 'Referente',
                'phone' => 'Telefono',
                'mobile' => 'Cellulare',
                'fax' => 'Fax',
                'email' => 'Email',
                'pec' => 'PEC',
            ],
            'Condizioni commerciali e bancarie' => [
                'default_discounts' => 'Sconti predefiniti',
                'default_price_list_id' => 'Listino predefinito',
                'default_payment' => 'Pagamento predefinito',
                'default_bank_details' => 'Coordinate bancarie',
                'default_company_bank' => 'Nostra banca',
                'sdd_collection_type' => 'Tipo incasso SDD',
                'sdd_mandate_date' => 'Data mandato SDD',
                'credit_limit' => 'Fido',
                'default_agent' => 'Agente',
                'default_withholding_tax' => 'Ritenuta d’acconto',
                'default_vat_code' => 'Codice IVA',
                'default_account' => 'Conto predefinito',
            ],
            'Documenti e spedizioni' => [
                'send_documents_by_email' => 'Documenti via email',
                'declaration_of_intent_code' => 'Dichiarazione d’intento',
                'declaration_of_intent_date' => 'Data dichiarazione d’intento',
                'default_shipping_terms' => 'Porto predefinito',
                'default_carrier' => 'Vettore predefinito',
                'default_notes' => 'Note predefinite',
                'new_document_warning' => 'Avviso nuovo documento',
                'e_invoice_office_code' => 'Codice ufficio FE',
                'e_invoice_admin_reference' => 'Riferimento amministrazione FE',
            ],
            'Web, campi liberi e note' => [
                'website' => 'Sito web',
                'web_login' => 'Login web',
                'extra1' => 'Libero 1',
                'extra2' => 'Libero 2',
                'extra3' => 'Libero 3',
                'extra4' => 'Libero 4',
                'extra5' => 'Libero 5',
                'extra6' => 'Libero 6',
                'notes' => 'Note',
            ],
            'Fidelity e sincronizzazione' => [
                'loyalty_card_code' => 'Codice tessera',
                'loyalty_start_points' => 'Punti iniziali',
                'loyalty_earned_points' => 'Punti guadagnati',
                'loyalty_redeemed_points' => 'Punti scalati',
                'temporary_deleted' => 'Eliminato temporaneamente',
                'source_synced_at' => 'Sincronizzato dalla sorgente',
                'created_at' => 'Creato nel database centrale',
                'updated_at' => 'Aggiornato nel database centrale',
            ],
        ];
    }
}
