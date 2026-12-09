<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Support\MeetupCalendar;
use App\Support\MeetupPersonalLink;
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
        return response(MeetupCalendar::ics($meetup), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.MeetupCalendar::filename($meetup).'"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
