<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppearanceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ui_palette' => [
                'required',
                'string',
                Rule::in(['original', 'calm-blue']),
            ],
        ]);

        $request->user()->forceFill([
            'ui_palette' => $validated['ui_palette'],
        ])->save();

        return redirect()
            ->route('appearance.edit')
            ->with('success', 'Interfaz actualizada correctamente.');
    }
}
