<?php

namespace Modules\Marketing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MarketingCampaign extends Model
{
    public const STATUSES = [
        'draft' => 'Bozza',
        'scheduled' => 'Programmata',
        'sending' => 'In invio',
        'sent' => 'Inviata',
        'cancelled' => 'Annullata',
    ];

    protected $fillable = [
        'code',
        'list_id',
        'name',
        'subject',
        'from_name',
        'from_email',
        'body',
        'cta_label',
        'cta_url',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'status',
        'scheduled_at',
        'sent_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(MarketingList::class, 'list_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MarketingDelivery::class, 'campaign_id')->latest('id');
    }

    /** Personalizza il contenuto con i segnaposto del destinatario e lo rende in HTML sicuro. */
    public function renderBodyFor(?string $name, ?string $company, string $email): string
    {
        $text = strtr((string) $this->body, [
            '{nome}' => $name ?: 'Cliente',
            '{azienda}' => $company ?: '',
            '{email}' => $email,
        ]);

        return Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /** Restituisce l'URL CTA con eventuali parametri UTM appesi. */
    public function resolvedCtaUrl(): ?string
    {
        if (blank($this->cta_url)) {
            return null;
        }

        $utm = array_filter([
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => $this->utm_campaign,
        ]);

        if ($utm === []) {
            return $this->cta_url;
        }

        $separator = str_contains($this->cta_url, '?') ? '&' : '?';

        return $this->cta_url.$separator.http_build_query($utm);
    }

    /** @return array{sent: int, failed: int, opened: int, clicked: int, unsubscribed: int, open_rate: float, click_rate: float} */
    public function metrics(): array
    {
        $sent = $this->deliveries()->where('status', 'sent')->count();
        $failed = $this->deliveries()->where('status', 'failed')->count();
        $opened = $this->deliveries()->whereNotNull('opened_at')->count();
        $clicked = $this->deliveries()->whereNotNull('clicked_at')->count();
        $unsubscribed = $this->deliveries()->whereNotNull('unsubscribed_at')->count();

        return [
            'sent' => $sent,
            'failed' => $failed,
            'opened' => $opened,
            'clicked' => $clicked,
            'unsubscribed' => $unsubscribed,
            'open_rate' => $sent > 0 ? round(($opened / $sent) * 100, 1) : 0.0,
            'click_rate' => $sent > 0 ? round(($clicked / $sent) * 100, 1) : 0.0,
        ];
    }
}
