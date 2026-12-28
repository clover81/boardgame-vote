<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ProblemReport;
use App\Models\User;
use App\Notifications\ProblemReported;
use App\Services\AccountNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Avisar de un problema»: cualquier cuenta puede enviar un aviso, que se
 * guarda y le llega al administrador de la app (la cuenta que también edita
 * el catálogo compartido), al móvil o por correo. El administrador ve aquí
 * mismo los avisos recibidos y los marca como resueltos.
 */
class ProblemReportController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Problem', [
            'page' => ProblemReport::cleanPage($request->query('desde')),
            'reports' => $user->canEditSharedCatalog()
                ? ProblemReport::query()
                    // El autor sale por su nombre; si borró la cuenta, falta.
                    ->leftJoin('users', 'users.id', '=', 'problem_reports.user_id')
                    ->select(['problem_reports.*', 'users.name as reporter_name'])
                    ->orderByRaw('problem_reports.resolved_at IS NOT NULL')
                    ->latest('problem_reports.created_at')
                    ->limit(50)
                    ->get()
                    ->map(fn (ProblemReport $report) => [
                        'id' => $report->id,
                        'message' => $report->message,
                        // Los avisos antiguos se guardaron sin limpiar.
                        'page' => ProblemReport::cleanPage($report->page),
                        'user_agent' => $report->user_agent,
                        'reporter' => is_string($name = $report->getAttribute('reporter_name')) ? $name : 'Cuenta eliminada',
                        'created_at' => $report->created_at->toIso8601String(),
                        'resolved' => $report->resolved_at !== null,
                    ])
                    ->values()
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'page' => ['nullable', 'string', 'max:2048'],
        ], [
            'message.required' => 'Cuéntanos qué ha pasado.',
            'message.max' => 'Como mucho 2000 caracteres.',
        ]);

        $message = trim($validated['message']);
        if ($message === '') {
            return back()->withErrors(['message' => 'Cuéntanos qué ha pasado.']);
        }

        $user = $request->user();
        $report = ProblemReport::create([
            'user_id' => $user->id,
            'message' => $message,
            'page' => ProblemReport::cleanPage($validated['page'] ?? null),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        // El administrador es la cuenta que también edita el catálogo compartido.
        $adminId = config('auth.catalog_admin_user_id');
        $admin = is_numeric($adminId) ? User::query()->find((int) $adminId) : null;
        if ($admin !== null && $admin->id !== $user->id) {
            rescue(fn () => AccountNotifier::send($admin, [
                'title' => $user->name.' ha avisado de un problema',
                'body' => Str::limit($message, 120),
                'url' => route('problem-reports.create'),
                'tag' => 'problem-report-'.$report->id,
            ], new ProblemReported($user->name, $message, $report->page)));
        }

        return redirect()
            ->route('problem-reports.create')
            ->with('success', 'Gracias, hemos recibido tu aviso.');
    }

    public function resolve(Request $request, ProblemReport $report): RedirectResponse
    {
        abort_unless($request->user()->canEditSharedCatalog(), 403);

        $report->forceFill([
            'resolved_at' => $report->resolved_at === null ? now() : null,
        ])->save();

        return back();
    }
}
