<?php

namespace Modules\VoipUcm\Models;

use App\Models\CustomerSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mappatura interno telefonico -> dipendente per il centralino Grandstream
 * UCM di una sede (UcmApiService::callStatsForGroup() la usa per sapere
 * quali estensioni del CDR sono "nostre" e chi ci sta dietro - il CDR da
 * solo sa solo i numeri, mai i nomi). Impostata a mano: non c'è modo
 * automatico di scoprire "questo interno è di questa persona".
 */
class UcmExtension extends Model
{
    protected $fillable = [
        'customer_site_id',
        'extension',
        'employee_name',
        'machine_id',
    ];

    public function customerSite(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class);
    }
}
