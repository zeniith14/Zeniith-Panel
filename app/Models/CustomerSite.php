<?php

namespace App\Models;

use Database\Factories\CustomerSiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerSite extends Model
{
    /** @use HasFactory<CustomerSiteFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'parent_id',
        'site_type',
        'danea_site_key',
        'danea_destination_id',
        'danea_data',
        'danea_synced_at',
        'danea_excluded_at',
        'name',
        'address',
        'city',
        'province',
        'postal_code',
        'country',
        'status',
        'bandwidth_down_mbps',
        'bandwidth_up_mbps',
        'lat',
        'lng',
        'position_source',
        'geocoded_address',
        'geocoded_at',
        // Diagnostica di rete - TUTTI facoltativi: una sede "base" (solo
        // indirizzo) deve poter esistere senza nessuno di questi valori.
        // Per sede e non per cliente: un cliente con più sedi ha PC diversi
        // in luoghi diversi, ognuno col suo gruppo host Zabbix.
        'zabbix_url',
        'zabbix_auth_token',
        'zabbix_host_group',
        'radius_username',
        // Centralino Grandstream UCM (telefonia) - facoltativo, stesso
        // principio di zabbix_url: vedi hasUcmIntegration().
        'ucm_url',
        'ucm_port',
        'ucm_api_port',
        'ucm_username',
        'ucm_password',
    ];

    protected $casts = [
        'lat' => 'decimal:7',
        'lng' => 'decimal:7',
        'geocoded_at' => 'datetime',
        'danea_data' => 'array',
        'danea_synced_at' => 'datetime',
        'danea_excluded_at' => 'datetime',
        // Token di autenticazione Zabbix: mai in chiaro nel DB, stesso
        // principio già adottato per le password PPPoE.
        'zabbix_auth_token' => 'encrypted',
        // Stesso principio per le credenziali API del centralino.
        'ucm_password' => 'encrypted',
    ];

    /**
     * True se questa sede ha configurato almeno un parametro di diagnostica
     * di rete (Zabbix e/o FreeRadius). Una sede "base" (solo indirizzo)
     * restituisce sempre false qui, senza eccezioni.
     */
    public function hasNetworkDiagnostics(): bool
    {
        return filled($this->zabbix_url)
            || filled($this->zabbix_host_group)
            || filled($this->radius_username);
    }

    /**
     * True se questa sede ha configurato il centralino Grandstream UCM
     * (telefonia) - stesso principio di hasNetworkDiagnostics(): una sede
     * senza questi valori non ha semplicemente la sezione "Telefonia" nel
     * report, mai un'eccezione.
     */
    public function hasUcmIntegration(): bool
    {
        return filled($this->ucm_url) && filled($this->ucm_username);
    }

    public function hasCoordinates(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    public function hasManualCoordinates(): bool
    {
        return $this->hasCoordinates() && ($this->position_source === null || $this->position_source === 'manual');
    }

    public function fullAddress(): ?string
    {
        $address = collect([
            $this->address,
            $this->postal_code,
            $this->city,
            $this->province,
            $this->country ?: 'Italia',
        ])
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->implode(', ');

        return $address !== '' ? $address : null;
    }

    /**
     * Sede inserita a mano: senza chiave Danea. La sincronizzazione Danea
     * lavora esclusivamente sulle sedi con danea_site_key valorizzata.
     */
    public function isManual(): bool
    {
        return $this->danea_site_key === null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(CustomerSite::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'customer_site_id');
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SiteAssignment::class);
    }

    public function assetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    /**
     * Solo gli apparati attualmente installati (non ancora disinstallati).
     */
    public function activeAssetAssignments(): HasMany
    {
        return $this->assetAssignments()->whereNull('unassigned_at');
    }
}
