<?php

namespace App\Http\Controllers;

use App\Support\CalendarFeed;
use Illuminate\Http\Response;

/**
 * El archivo al que se suscribe el calendario. No pide sesión: el enlace
 * secreto es la credencial, y solo da a leer las sesiones de su cuenta.
 */
class CalendarFeedController extends Controller
{
    public function show(string $token): Response
    {
        $user = CalendarFeed::userFor($token);
        abort_if($user === null, 404);

        return response(CalendarFeed::ics($user), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="clover-sesiones.ics"',
            'Cache-Control' => 'private, max-age=300',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
