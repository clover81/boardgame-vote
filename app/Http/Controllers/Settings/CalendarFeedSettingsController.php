<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\CalendarFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarFeedSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Calendar', [
            'feedUrl' => CalendarFeed::url($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hadLink = CalendarFeed::url($request->user()) !== null;
        CalendarFeed::rotate($request->user());

        return to_route('calendar-feed.edit')->with('success', $hadLink
            ? 'Enlace cambiado. El anterior ya no funciona: suscríbete con el nuevo.'
            : 'Enlace creado. Ya puedes añadirlo a tu calendario.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        CalendarFeed::disable($request->user());

        return to_route('calendar-feed.edit')->with('success', 'Enlace desactivado. Tu calendario dejará de recibir las sesiones.');
    }
}
