<?php

namespace Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Marketing\Models\MarketingDelivery;
use Modules\Marketing\Models\MarketingSubscriber;
use Modules\Marketing\Models\MarketingSuppression;

/**
 * Rotte pubbliche di tracciamento e disiscrizione GDPR: protette da token univoco e throttle.
 */
class PublicMarketingController extends Controller
{
    /** GIF trasparente 1x1. */
    private const PIXEL_GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function trackOpen(string $token): Response
    {
        $delivery = MarketingDelivery::query()->where('track_token', $token)->first();
        if ($delivery !== null && $delivery->opened_at === null) {
            $delivery->update(['opened_at' => now()]);
        }

        return response(base64_decode(self::PIXEL_GIF), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function trackClick(string $token): RedirectResponse
    {
        $delivery = MarketingDelivery::query()->with('campaign')->where('track_token', $token)->firstOrFail();
        $target = $delivery->campaign->resolvedCtaUrl();
        abort_if(blank($target), 404);

        $updates = ['clicked_at' => $delivery->clicked_at ?? now()];
        if ($delivery->opened_at === null) {
            $updates['opened_at'] = now();
        }
        $delivery->update($updates);

        return redirect()->away($target);
    }

    public function showUnsubscribe(Request $request, string $token): View
    {
        $subscriber = MarketingSubscriber::query()->with('list')->where('unsubscribe_token', $token)->firstOrFail();

        return view('marketing::public.unsubscribe', [
            'subscriber' => $subscriber,
            'deliveryToken' => (string) $request->query('d', ''),
        ]);
    }

    public function confirmUnsubscribe(Request $request, string $token): RedirectResponse
    {
        $subscriber = MarketingSubscriber::query()->where('unsubscribe_token', $token)->firstOrFail();

        $subscriber->update([
            'status' => 'unsubscribed',
            'unsubscribed_at' => now(),
        ]);

        if ($request->boolean('everything')) {
            MarketingSuppression::add($subscriber->email, 'Richiesta dal destinatario');
        }

        $deliveryToken = (string) $request->input('d', '');
        if ($deliveryToken !== '') {
            MarketingDelivery::query()
                ->where('track_token', $deliveryToken)
                ->where('subscriber_id', $subscriber->id)
                ->update(['unsubscribed_at' => now()]);
        }

        return redirect()->route('marketing.public.unsubscribe.show', $token)
            ->with('status', 'Disiscrizione completata: non riceverai più comunicazioni da questa lista.');
    }
}
