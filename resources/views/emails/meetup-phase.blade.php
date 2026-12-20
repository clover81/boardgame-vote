<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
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
            {{ $eyebrow }}
        </p>
        <h1 style="margin:8px 0 0;font-size:23px;line-height:1.3;overflow-wrap:anywhere;">
            {{ $heading }}
        </h1>
    </td>
</tr>

<tr>
    <td style="padding:24px;">

        <p style="margin:0;color:#64596e;font-size:14px;line-height:1.6;overflow-wrap:anywhere;">
            {{ $meetupLine }}
        </p>

        @foreach ($lines as $line)
            <p style="margin:14px 0 0;font-size:16px;line-height:1.6;overflow-wrap:anywhere;">
                {{ $line }}
            </p>
        @endforeach

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:24px;">
            <tr>
                <td align="center" style="background:#5530a8;border-radius:12px;">
                    <a href="{{ $actionUrl }}"
                       style="display:block;padding:15px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;">
                        {{ $actionLabel }} →
                    </a>
                </td>
            </tr>
        </table>

        @if ($calendar ?? null)
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                   style="margin-top:12px;border:1px solid #e4dcef;border-radius:12px;">
                <tr>
                    <td style="padding:14px 16px;">
                        <p style="margin:0;font-size:14px;font-weight:bold;color:#2a1f33;">
                            📆 Guárdala en tu calendario
                        </p>
                        <p style="margin:6px 0 0;font-size:14px;line-height:1.7;">
                            <a href="{{ $calendar['googleUrl'] }}" style="color:#5530a8;font-weight:bold;">Google Calendar</a>
                            &nbsp;·&nbsp;
                            <a href="{{ $calendar['icsUrl'] }}" style="color:#5530a8;font-weight:bold;">iPhone y otros</a>
                        </p>
                        <p style="margin:6px 0 0;font-size:12px;line-height:1.5;color:#64596e;">
                            También va adjunta como archivo de calendario.
                        </p>
                    </td>
                </tr>
            </table>
        @endif

        @if ($unsubscribeUrl ?? null)
            <p style="margin:14px 0 0;font-size:13px;line-height:1.6;color:#64596e;">
                Es tu enlace personal para esta sesión de juegos: no necesitas entrar con tu cuenta.
                No lo reenvíes, porque con él se responde en tu nombre.
            </p>

            <p style="margin:22px 0 0;font-size:12px;line-height:1.6;color:#64596e;">
                Te llega porque el organizador ha guardado este correo para avisarte.
                <a href="{{ $unsubscribeUrl }}" style="color:#5530a8;">No quiero recibir más avisos</a>.
            </p>
        @else
            <p style="margin:22px 0 0;font-size:12px;line-height:1.6;color:#64596e;">
                Te llega porque eres quien organiza esta votación.
            </p>
        @endif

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
