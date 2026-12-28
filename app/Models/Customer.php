<?php

namespace App\Models;

use App\Models\Concerns\HasRecordTimeline;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasRecordTimeline;

    protected $fillable = [
        'name',
        'vat_number',
        'email',
        'phone',
        'danea_code',
        'danea_internal_id',
        'danea_extra1',
        'has_connectivity_services',
        'danea_synced_at',
        'danea_excluded_at',
        'status',
        'presence_tracking_enabled',
        'security_scan_enabled',
        'audit_recipients',
        'report_send_day_default',
        // Branding Manager (piano "Business Insight Engine"): identità
        // grafica del report per questo cliente - vedi App\Support\
        // BrandingManager per i valori di ripiego quando sono vuoti.
        'brand_display_name', 'brand_logo_path', 'brand_primary_color', 'brand_secondary_color',
        'brand_footer_text', 'brand_disclaimer_text', 'brand_contact_phone', 'brand_contact_email', 'brand_website',
    ];

    protected function casts(): array
    {
        return [
            'presence_tracking_enabled' => 'boolean',
            'security_scan_enabled' => 'boolean',
            'report_send_day_default' => 'integer',
            'has_connectivity_services' => 'boolean',
            'danea_synced_at' => 'datetime',
            'danea_excluded_at' => 'datetime',
        ];
    }

    /** @return list<string> */
    protected function timelineFields(): array
    {
        return ['name', 'vat_number', 'email', 'phone', 'status'];
    }

    public function sites(): HasMany
    {
        return $this->hasMany(CustomerSite::class);
    }

    public function workOrders(): HasManyThrough
    {
        return $this->hasManyThrough(WorkOrder::class, CustomerSite::class);
    }

    /**
     * Elenco degli indirizzi aggiuntivi tra cui scegliere quando si invia
     * un report a questo cliente (campo "Email disponibili per il
     * report" nella scheda cliente) - la SCELTA di chi riceve un invio
     * specifico si fa al momento dell'invio, questo è solo il magazzino
     * tra cui pescare. Stringa separata da virgole, ripulita da spazi e
     * voci vuote.
     *
     * @return list<string>
     */
    public function additionalReportRecipients(): array
    {
        return collect(explode(',', (string) $this->audit_recipients))
            ->map(fn (string $email): string => trim($email))
            ->filter(fn (string $email): bool => $email !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Tutti gli indirizzi selezionabili per l'invio di un report a questo
     * cliente: l'email principale (se presente) più le aggiuntive - NON
     * significa che vadano usati tutti, solo che sono le uniche scelte
     * valide (richiesto esplicitamente, 18/09/2026: "devo selezionare io
     * dove deve andare" - nessun destinatario, nemmeno quello principale,
     * è incluso di default, va sempre spuntato esplicitamente al momento
     * dell'invio).
     *
     * @return list<string>
     */
    public function selectableReportRecipients(): array
    {
        return collect([$this->email])
            ->concat($this->additionalReportRecipients())
            ->filter(fn (?string $email): bool => filled($email))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Sede legale (site_type = 'legal', importata da Danea) - al massimo
     * una per cliente.
     */
    public function legalSite(): ?CustomerSite
    {
        return $this->sites()->where('site_type', 'legal')->first();
    }

    /**
     * Sede operativa (site_type = 'operational') - se il cliente non ne ha
     * ancora una configurata, mostriamo la sede legale al posto suo: meglio
     * un indirizzo vero, anche se è quello legale, che un campo vuoto.
     */
    public function operationalSite(): ?CustomerSite
    {
        return $this->sites()->where('site_type', 'operational')->first() ?? $this->legalSite();
    }

    /**
     * Le tre funzioni seguenti lavorano SOLO sulle relazioni già caricate
     * (sites.assignments...): sono pensate per l'elenco clienti e non fanno
     * mai query aggiuntive per riga.
     */
    public function listPrimarySite(): ?CustomerSite
    {
        return $this->sites->firstWhere('site_type', 'operational') ?? $this->sites->first();
    }

    public function listActiveService(): ?SiteAssignment
    {
        return $this->sites->flatMap->assignments->first(fn (SiteAssignment $assignment) => $assignment->status === 'active');
    }

    /**
     * @return array{label: string, class: string, at: ?Carbon}
     */
    public function daneaSyncSummary(): array
    {
        return match (true) {
            $this->danea_excluded_at !== null => ['label' => 'Escluso', 'class' => 'bg-ink-100 text-ink-500', 'at' => $this->danea_excluded_at],
            $this->danea_synced_at !== null => ['label' => 'Sincronizzato', 'class' => 'bg-success-50 text-success-700', 'at' => $this->danea_synced_at],
            default => ['label' => 'Mai sincronizzato', 'class' => 'bg-warning-50 text-warning-700', 'at' => null],
        };
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function folderItems(): HasMany
    {
        return $this->hasMany(CustomerFolderItem::class);
    }

    public function systemAlerts(): HasMany
    {
        return $this->hasMany(SystemAlert::class)->latest('detected_at');
    }
}
