<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Votaciones Clover</title>
</head>
<body style="margin:0;padding:16px;background:#f5f2fa;font-family:Arial,sans-serif;color:#21132f;">

@php
    $pending = max(0, $total - $completed);
    $percentage = $total > 0
        ? min(100, max(0, (int) round($completed * 100 / $total)))
        : 0;
@endphp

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
            Votaciones · Clover
        </h1>
    </td>
</tr>

<tr>
    <td style="padding:24px;">

        <table role="presentation" cellspacing="0" cellpadding="0">
            <tr>
                <td align="center" width="56" height="56"
                    style="background:{{ $ready ? '#e6f99a' : '#f0eafa' }};border-radius:14px;font-size:28px;">
                    {{ $ready ? '🏆' : '🗳️' }}
                </td>
            </tr>
        </table>

        <h2 style="margin:18px 0 8px;font-size:24px;line-height:1.35;overflow-wrap:anywhere;">
            @if ($ready)
                ¡Ya habéis votado todos!
            @else
                ¡{{ $playerName }} ha votado!
            @endif
        </h2>

        <p style="margin:0;color:#64596e;font-size:14px;line-height:1.6;">
            @if ($ready)
                {{ $playerName }} acaba de completar la votación.
            @else
                {{ $playerName }} ha registrado sus preferencias.
            @endif
        </p>

        <div style="margin-top:22px;padding:16px;background:#f0eafa;border-radius:12px;">
            <p style="margin:0 0 6px;font-size:11px;font-weight:bold;color:#55308c;letter-spacing:1px;">
                VOTACIÓN
            </p>

            <p style="margin:0;font-size:19px;font-weight:bold;line-height:1.4;overflow-wrap:anywhere;">
                {{ $pollName }}
            </p>
        </div>

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:24px;">
            <tr>
                <td style="color:#64596e;font-size:13px;">
                    Participación
                </td>
                <td rowspan="2" align="right"
                    style="font-size:23px;font-weight:bold;color:#55308c;">
                    {{ $percentage }}%
                </td>
            </tr>

            <tr>
                <td style="padding-top:5px;">
                    <span style="font-size:32px;font-weight:bold;color:#55308c;">
                        {{ $completed }}
                    </span>
                    <span style="font-size:14px;color:#64596e;">
                        de {{ $total }} jugadores
                    </span>
                </td>
            </tr>
        </table>

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:10px;border-radius:8px;background:#e3dcec;">
            <tr>
                @if ($percentage > 0)
                    <td width="{{ $percentage }}%" height="10"
                        style="background:{{ $ready ? '#84cc16' : '#7040d0' }};border-radius:8px;font-size:0;line-height:0;">
                        &nbsp;
                    </td>
                @endif

                @if ($percentage < 100)
                    <td width="{{ 100 - $percentage }}%" height="10"
                        style="font-size:0;line-height:0;">
                        &nbsp;
                    </td>
                @endif
            </tr>
        </table>

        @if ($ready)
            <div style="margin-top:20px;padding:16px;background:#e6f99a;color:#25310e;border-radius:12px;">
                <p style="margin:0;font-size:15px;font-weight:bold;line-height:1.5;">
                    ✓ ¡Todos han votado!
                </p>

                <p style="margin:6px 0 0;font-size:14px;line-height:1.5;">
                    Ya puedes cerrar la votación y consultar el resultado.
                </p>
            </div>
        @else
            <p style="margin:16px 0 0;color:#64596e;font-size:14px;">
                {{ $pending === 1
                    ? 'Queda 1 jugador por votar.'
                    : 'Quedan '.$pending.' jugadores por votar.' }}
            </p>
        @endif

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
               style="margin-top:24px;">
            <tr>
                <td align="center" style="background:#5530a8;border-radius:12px;">
                    <a href="{{ $pollUrl }}"
                       style="display:block;padding:16px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;">
                        {{ $ready ? 'Ir a cerrar la votación' : 'Ver votación' }} →
                    </a>
                </td>
            </tr>
        </table>

        <p style="margin:24px 0 0;font-size:12px;line-height:1.6;color:#64596e;">
            Recibes este aviso porque tienes activadas las notificaciones
            de votaciones.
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
