<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AppStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Estado de la app»: solo para el administrador (la cuenta que también
 * edita el catálogo compartido).
 */
class AppStatusController extends Controller
{
    public function show(Request $request, AppStatus $status): Response
    {
        abort_unless($request->user()->canEditSharedCatalog(), 403);

        return Inertia::render('settings/Status', [
            'status' => $status->report(),
        ]);
    }

    public function flushFailed(Request $request, AppStatus $status): RedirectResponse
    {
        abort_unless($request->user()->canEditSharedCatalog(), 403);

        $status->flushFailedJobs();

        return back()->with('success', 'Lista de envíos fallidos vaciada.');
    }
}
