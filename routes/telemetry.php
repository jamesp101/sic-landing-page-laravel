<?php

// Visitor telemetry from the public tracker (App\Telemetry\Collector). Registered in bootstrap/app.php in the `web`
// group WITHOUT the session, CSRF and queued-cookie middleware: it reads no session, needs no token and never
// answers with a cookie. RequestPolicy still applies (security headers, no-store, the anonymous body limit).
use App\Http\Controllers\TelemetryController;
use Illuminate\Support\Facades\Route;

Route::post('/api/telemetry', TelemetryController::class)->name('telemetry');
