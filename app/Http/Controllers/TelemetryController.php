<?php

namespace App\Http\Controllers;

use App\Telemetry\Collector;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** `POST /api/telemetry` (routes/telemetry.php): sessionless, answers 204 with no body (422 / 429 are thrown). */
class TelemetryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Decoded whatever the Content-Type says: the tracker's beacon and fetch both send JSON.
        $body = json_decode($request->getContent(), true);

        Collector::collect($body, (string) $request->ip(), $request->userAgent());

        return response()->noContent();
    }
}
