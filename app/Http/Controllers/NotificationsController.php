<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Solo le proprie notifiche (auth()->user()->notifications) - non serve
 * nessun controllo di permesso in più oltre a essere loggati: chi ha
 * ricevuto l'alert (vedi AlertRecipients) è già chi doveva vederlo.
 */
class NotificationsController extends Controller
{
    /**
     * Segna una notifica come letta e reindirizza al link dell'alert (se
     * presente), altrimenti torna indietro.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $model = $request->user()->notifications()->findOrFail($notification);
        $model->markAsRead();

        return redirect($model->data['url'] ?? url()->previous());
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
