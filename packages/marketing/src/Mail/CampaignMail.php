<?php

namespace Modules\Marketing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Modules\Marketing\Models\MarketingCampaign;

class CampaignMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public MarketingCampaign $campaign,
        public string $renderedBody,
        public ?string $ctaUrl,
        public ?string $openPixelUrl,
        public ?string $unsubscribeUrl,
        public bool $isTest = false,
    ) {}

    public function envelope(): Envelope
    {
        $from = filled($this->campaign->from_email)
            ? new Address($this->campaign->from_email, $this->campaign->from_name ?: config('app.name'))
            : null;

        return new Envelope(
            from: $from,
            subject: ($this->isTest ? '[TEST] ' : '').$this->campaign->subject,
        );
    }

    public function headers(): Headers
    {
        $text = [];
        if ($this->unsubscribeUrl !== null) {
            $text['List-Unsubscribe'] = "<{$this->unsubscribeUrl}>";
        }

        return new Headers(text: $text);
    }

    public function content(): Content
    {
        return new Content(
            view: 'marketing::emails.campaign',
        );
    }
}
