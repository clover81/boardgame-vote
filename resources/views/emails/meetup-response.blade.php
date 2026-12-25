<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sesiones · Clover</title>
</head>
<body style="margin:0;padding:16px;background:#f5f2fa;font-family:Arial,sans-serif;color:#21132f;">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0">
<tr>
<td align="center">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0"
       style="max-width:560px;background:#ffffff;border:1px solid #e3dcec;border-radius:16px;">

<tr>
    <td style="background:#38216b;color:#ffffff;padding:24px;border-radius:15px 15px 0 0;">
        <p style="margin:0;color:#ccff00;font-size:13px;font-weight:bold;">
            🎲 JUEGOS DE MESA
        </p>
        <h1 style="margin:8px 0 0;font-size:23px;">
            Sesiones · Clover
        </h1>
    </td>
</tr>

<tr>
    <td style="padding:24px;">

        <h2 style="margin:0 0 8px;font-size:22px;line-height:1.35;overflow-wrap:anywhere;">
            {{ $playerName }}
            {{ $updated ? 'ha cambiado sus planes' : 'ha confirmado su respuesta' }}
        </h2>

        <p style="margin:0;color:#64596e;font-size:14px;line-height:1.6;">
            {{ $meetupName }} · {{ $meetupDate }}
        </p>

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:20px;">

            @foreach ($activities as $activity)
                @php
                    $answer = match ($activity['answer']) {
                        'yes' => 'Sí',
                        'no' => 'No',
                        'maybe' => 'Quizás',
                        default => 'Pendiente',
                    };

                    $color = match ($activity['answer']) {
                        'yes' => '#047857',
                        'no' => '#b91c1c',
                        'maybe' => '#92400e',
                        default => '#64596e',
                    };
                @endphp

                <tr>
                    <td style="padding:13px 0;border-bottom:1px solid #ece7f1;font-size:15px;">
                        {{ $activity['label'] }}
                    </td>
                    <td align="right" style="padding:13px 0;border-bottom:1px solid #ece7f1;color:{{ $color }};font-weight:bold;font-size:15px;">
                        {{ $answer }}
                    </td>
                </tr>
            @endforeach

        </table>

        @if ($comment)
            <div style="margin-top:20px;padding:16px;background:#f0eafa;border-radius:12px;">
                <p style="margin:0 0 8px;font-weight:bold;color:#55308c;font-size:14px;">
                    Comentario de {{ $playerName }}
                </p>
                <p style="margin:0;font-size:14px;line-height:1.6;overflow-wrap:anywhere;">{!! nl2br(e($comment)) !!}</p>
            </div>
        @endif

        @if ($joinedPoll ?? null)
            <p style="margin-top:20px;padding:12px;background:#e6f99a;color:#25310e;border-radius:10px;font-size:14px;font-weight:bold;">
                La votación ya estaba abierta: {{ $playerName }} se ha añadido a {{ $joinedPoll }} y ya puede votar.
            </p>
        @endif

        <p style="margin:22px 0 10px;font-size:15px;font-weight:bold;">
            {{ $completed }} de {{ $total }} invitados han respondido.
        </p>

        @if ($completed === $total)
            <p style="padding:12px;background:#e6f99a;color:#25310e;border-radius:10px;font-size:14px;font-weight:bold;">
                ¡Todos han respondido! Revisa las confirmaciones y los posibles «Quizás».
            </p>
        @else
            <p style="color:#64596e;font-size:14px;">
                Quedan {{ $total - $completed }} invitados por responder.
            </p>
        @endif

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:22px;">
            <tr>
                <td align="center" style="background:#5530a8;border-radius:12px;">
                    <a href="{{ $meetupUrl }}"
                       style="display:block;padding:15px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;">
                        Ver asistencia actualizada →
                    </a>
                </td>
            </tr>
        </table>

        <p style="margin:22px 0 0;font-size:12px;line-height:1.6;color:#64596e;">
            Recibes este aviso porque has activado las notificaciones
            de esta partida.
        </p>

    </td>
</tr>
</table>

<p style="margin:20px 0;font-size:12px;color:#64596e;">
    Clover · Buenos juegos, mejor compañía.
</p>

</td>
</tr>
</table>

</body>
</html>
