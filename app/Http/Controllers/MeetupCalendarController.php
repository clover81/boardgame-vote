<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Support\MeetupPersonalLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeetupCalendarController extends Controller
{
    public function download(
        Request $request,
        Meetup $meetup
    ): Response {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        abort_if($meetup->status === 'cancelled', 404);

        return $this->calendar($meetup);
    }

    public function publicDownload(string $token): Response
    {
        abort(404);
    }

    public function personalDownload(string $token, int $invitation, string $credential): Response
    {
        [$meetup] = MeetupPersonalLink::find($token, $invitation, $credential);
        abort_unless(in_array($meetup->status, ['open', 'closed'], true), 404);

        return $this->calendar($meetup);
    }

    private function calendar(Meetup $meetup): Response
    {
        $date = $meetup->starts_on->toDateString();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Clover//Partidas//ES',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:'.hash('sha256', $meetup->public_token).'@clover',
            'DTSTAMP:'.$meetup->updated_at
                ->utc()
                ->format('Ymd\THis\Z'),
            'SUMMARY:'.$this->escape($meetup->name),
        ];

        if ($meetup->first_game_time) {
            $start = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i',
                $date.' '.substr($meetup->first_game_time, 0, 5),
                $meetup->timezone
            );

            $lines[] = 'DTSTART:'.$start
                ->utc()
                ->format('Ymd\THis\Z');
        } else {
            // Si no conocemos la hora, crear un evento de día completo.
            $lines[] = 'DTSTART;VALUE=DATE:'
                .$meetup->starts_on->format('Ymd');

            $lines[] = 'DTEND;VALUE=DATE:'
                .$meetup->starts_on->addDay()->format('Ymd');
        }

        $description = [
            'Primera partida: '.$this->timeLabel(
                $meetup->first_game_time
            ),
        ];

        if ($meetup->has_second_game) {
            $description[] = 'Segunda partida: '.$this->timeLabel(
                $meetup->second_game_time
            );
        }

        if ($meetup->has_dinner) {
            $description[] = 'Cena: '.$this->timeLabel(
                $meetup->dinner_time
            );
        }

        if ($meetup->description) {
            $description[] = '';
            $description[] = $meetup->description;
        }

        $description[] = '';
        $description[] = 'Organizado con Partidas Clover.';

        $lines[] = 'DESCRIPTION:'.$this->escape(
            implode("\n", $description)
        );

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $content = implode(
            "\r\n",
            array_map(
                fn (string $line) => $this->foldLine($line),
                $lines
            )
        )."\r\n";

        return response($content, 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' =>
                'attachment; filename="clover-partida-'.$meetup->id.'.ics"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function timeLabel(?string $time): string
    {
        return $time
            ? substr($time, 0, 5).' h'
            : 'Por concretar';
    }

    private function escape(string $value): string
    {
        return str_replace(
            ["\\", "\r\n", "\r", "\n", ";", ","],
            ["\\\\", "\\n", "\\n", "\\n", "\\;", "\\,"],
            $value
        );
    }

    private function foldLine(string $line): string
    {
        $parts = [];
        $limit = 75;

        // Respetar UTF-8 y el limite de bytes de iCalendar.
        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');

            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }

        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
