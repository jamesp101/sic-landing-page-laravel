<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPage;
use App\Ai\AiSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The AI writing screen: provider, model, API key (never sent back) and house style. Superadmins only. */
class AiController extends Controller
{
    public function __invoke(Request $request): View
    {
        AdminPage::resolve($request, ['superAdmin' => true]);

        return view('admin.ai.index', [
            'values' => AiSettings::formValues(),
            'providers' => array_map(fn (string $provider): array => [
                'value' => $provider,
                'defaultModel' => AiSettings::DEFAULT_MODELS[$provider] ?? '',
            ], AiSettings::PROVIDERS),
        ]);
    }
}
