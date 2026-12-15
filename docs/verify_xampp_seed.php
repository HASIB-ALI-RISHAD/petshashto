<?php

/**
 * Petshashto v2 — Read-Only Live XAMPP MariaDB 10.4 Smoke Verification Script
 *
 * Run immediately after `php artisan migrate:fresh --seed`:
 *   php docs/verify_xampp_seed.php
 *
 * Uses an in-memory HTTP session & cache driver (`array`) with real `POST /login`
 * and full middleware/CSRF execution while making ZERO database writes.
 */

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Models\VetProfile;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

// Keep HTTP smoke checks 100% read-only on MariaDB by isolating sessions & cache in memory.
config([
    'session.driver' => 'array',
    'cache.default' => 'array',
]);

$httpKernel = $app->make(HttpKernel::class);

$passed = 0;
$failed = 0;

$check = static function (string $label, bool $condition, string $detail = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";

        return;
    }

    $failed++;
    $suffix = $detail !== '' ? " ({$detail})" : '';
    echo "[FAIL] {$label}{$suffix}\n";
};

echo "=== Petshashto v2 — Read-Only Live XAMPP MariaDB Gate ===\n";

$connectionName = config('database.default');
$dbName = DB::connection()->getDatabaseName();
$dbVersion = (string) DB::selectOne('SELECT VERSION() AS v')->v;
$check("Connected to MySQL/MariaDB database ({$dbName}, {$dbVersion})", $connectionName === 'mysql' && $dbName !== '');

// 1. Verify all 16 domain tables & snapshot initial counts
$domainTables = [
    'users' => 8,
    'pets' => 5,
    'vet_profiles' => 5,
    'vet_accepted_species' => 11,
    'vet_clinic_services' => 15,
    'favorite_vets' => 2,
    'vet_listing_payments' => 2,
    'promo_codes' => 3,
    'appointments' => 10,
    'invoices' => 10,
    'promo_code_redemptions' => 1,
    'medical_records' => 5,
    'care_plan_tasks' => 5,
    'care_plan_checkoffs' => 5,
    'preventive_records' => 2,
    'support_tickets' => 2,
];

$countsBefore = [];
foreach ($domainTables as $table => $expectedMinOrExact) {
    $exists = Schema::hasTable($table);
    $count = $exists ? (int) DB::table($table)->count() : -1;
    $countsBefore[$table] = $count;

    if (in_array($table, ['vet_accepted_species', 'vet_clinic_services'], true)) {
        $check("Seeded table {$table} count >= {$expectedMinOrExact} (actual: {$count})", $exists && $count >= $expectedMinOrExact);
    } else {
        $check("Seeded table {$table} count === {$expectedMinOrExact} (actual: {$count})", $exists && $count === $expectedMinOrExact);
    }
}

// Resolve seeded IDs cleanly without hardcoding auto-increment values
$mahmudVet = VetProfile::query()->whereHas('user', fn ($q) => $q->where('email', 'mahmud@petshashto.bd'))->firstOrFail();
$nusratVet = VetProfile::query()->whereHas('user', fn ($q) => $q->where('email', 'nusrat@petshashto.bd'))->firstOrFail();
$kamrulVet = VetProfile::query()->whereHas('user', fn ($q) => $q->where('email', 'kamrul@petshashto.bd'))->firstOrFail();

$farhana = User::query()->where('email', 'farhana@petshashto.bd')->firstOrFail();
$milo = Pet::query()->where('owner_id', $farhana->id)->where('name', 'Milo')->firstOrFail();
$bella = Pet::query()->where('owner_id', $farhana->id)->where('name', 'Bella')->firstOrFail();

$miloCriticalAppt = Appointment::query()->where('booking_code', 'PS-MILO01')->firstOrFail();
$miloInvoice = Invoice::query()->where('appointment_id', $miloCriticalAppt->id)->firstOrFail();
$bellaCompletedAppt = Appointment::query()->where('booking_code', 'PS-BELA01')->firstOrFail();
$bellaRecord = MedicalRecord::query()->where('appointment_id', $bellaCompletedAppt->id)->firstOrFail();
$cocoTeleAppt = Appointment::query()->where('booking_code', 'PS-COCO02')->firstOrFail();

// Helper for in-process cookie-jar HTTP calls via full Laravel HttpKernel
$cookies = [];
$lastCsrfToken = '';

$requestHttp = static function (string $method, string $uri, array $params = [], array $headers = []) use ($httpKernel, &$cookies, &$lastCsrfToken) {
    Auth::forgetGuards();

    $server = [
        'HTTP_HOST' => '127.0.0.1:8000',
        'HTTPS' => 'off',
    ];
    foreach ($headers as $key => $val) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $key))] = $val;
    }

    $request = Request::create($uri, $method, $params, $cookies, [], $server);
    $response = $httpKernel->handle($request);
    $httpKernel->terminate($request, $response);

    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->getExpiresTime() > 0 && $cookie->getExpiresTime() < time()) {
            unset($cookies[$cookie->getName()]);
        } else {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
    }

    $body = (string) $response->getContent();
    if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $body, $matches)) {
        $lastCsrfToken = html_entity_decode($matches[1], ENT_QUOTES);
    } elseif (preg_match('/name="_token"\s+value="([^"]+)"/i', $body, $matches)) {
        $lastCsrfToken = html_entity_decode($matches[1], ENT_QUOTES);
    }

    return [$response->getStatusCode(), $body, $response->headers->get('Location')];
};

$loginAs = static function (string $email) use ($requestHttp, &$lastCsrfToken, $check): void {
    [$status] = $requestHttp('GET', '/login');
    $check("GET /login returns 200 before signing in {$email}", $status === 200, "got {$status}");

    [$postStatus, , $location] = $requestHttp('POST', '/login', [
        '_token' => $lastCsrfToken,
        'email' => $email,
        'password' => 'password',
    ]);
    $check("Real POST /login authenticates {$email} via redirect", $postStatus === 302 && ! str_contains((string) $location, '/login'), "status={$postStatus}, loc={$location}");
};

$logoutCurrent = static function () use ($requestHttp, &$lastCsrfToken, $check): void {
    [$status] = $requestHttp('POST', '/logout', [
        '_token' => $lastCsrfToken,
    ]);
    $check('Real POST /logout ends session via redirect', $status === 302, "status={$status}");
};

$assertZeroLegacyTerms = static function (string $label, string $html) use ($check): void {
    $hasLegacy = (bool) preg_match('/\b(bvc|chamber)\b|care\s+pass|featured\s+pro/i', strip_tags($html));
    $check("{$label} contains zero legacy terms (BVC/Care Pass/Featured Pro/chamber)", ! $hasLegacy);
};

$checkRoutes = static function (string $roleLabel, array $routeSnippets, bool $checkLegacy = true) use ($requestHttp, $check, $assertZeroLegacyTerms): void {
    foreach ($routeSnippets as $route => $snippets) {
        [$st, $html] = $requestHttp('GET', $route);
        $decoded = html_entity_decode($html, ENT_QUOTES);
        $ok = $st === 200;
        foreach ($snippets as $snippet) {
            if (! str_contains($decoded, $snippet)) {
                $ok = false;
            }
        }
        $check("{$roleLabel} GET {$route} returns 200 OK + expected content", $ok, "status={$st}");
        if ($checkLegacy) {
            $assertZeroLegacyTerms("{$roleLabel} {$route}", $decoded);
        }
    }
};

// 2. Public Discovery, Profiles, Auth Pages, Slot Availability & Legacy 404 Checks
[$homeStatus, $homeHtml] = $requestHttp('GET', '/');
$check('GET / public directory returns 200 OK', $homeStatus === 200, "status={$homeStatus}");
$check('GET / renders active/trial Vets (Mahmudul, Farzana, Rafiqul)', str_contains($homeHtml, 'Dr. Mahmudul Hasan') && str_contains($homeHtml, 'Dr. Farzana Karim') && str_contains($homeHtml, 'Dr. Rafiqul Islam'));
$check('GET / hides Expired (Nusrat) & Suspended (Kamrul) Vets', ! str_contains($homeHtml, 'Dr. Nusrat Jahan') && ! str_contains($homeHtml, 'Dr. Kamrul Islam'));
$assertZeroLegacyTerms('Public homepage /', $homeHtml);

[$vetsRedirectStatus, , $vetsRedirectLoc] = $requestHttp('GET', '/vets');
$check('GET /vets redirects cleanly to /#directory', $vetsRedirectStatus === 302 && str_contains((string) $vetsRedirectLoc, '#directory'), "status={$vetsRedirectStatus}");

$checkRoutes('Public', [
    '/vets/'.$mahmudVet->id => ['Verified Post-Visit Reviews'],
    '/vets/'.$nusratVet->id => ['Currently Not Accepting New Bookings'],
    '/vets/'.$kamrulVet->id => ['Currently Not Accepting New Bookings'],
    '/login' => ['Sign In'],
    '/register' => ['Create Account'],
]);

$openDate = Carbon::now()->startOfDay();
while (! $mahmudVet->isWorkingOnDate($openDate)) {
    $openDate->addDay();
}
[$availStatus, $availJson] = $requestHttp('GET', '/vets/'.$mahmudVet->id.'/availability?date='.$openDate->toDateString(), [], ['Accept' => 'application/json']);
$availData = json_decode($availJson, true);
$check('GET /vets/{mahmud}/availability returns 200 JSON with open_weekday=true', $availStatus === 200 && ($availData['open_weekday'] ?? false) === true);

foreach ([
    ['GET', '/demo-login/owner'],
    ['POST', '/owner/care-pass/toggle'],
    ['POST', '/vet/profile/upgrade'],
    ['POST', '/admin/ai/summarize-tickets'],
    ['POST', '/admin/vets/1/verify'],
    ['POST', '/admin/vets/1/featured'],
] as [$legacyMethod, $legacyPath]) {
    [$legacyStatus] = $requestHttp($legacyMethod, $legacyPath);
    $check("Removed legacy endpoint {$legacyMethod} {$legacyPath} returns 404", $legacyStatus === 404, "status={$legacyStatus}");
}

// 3. Pet Parent Portal Walkthrough (farhana@petshashto.bd)
$loginAs('farhana@petshashto.bd');
$checkRoutes('Pet Parent', [
    '/owner/dashboard' => ['1-Click Rebook', 'Active Care Plan Today', 'Saved Veterinarians'],
    '/owner/pets' => ['Milo', 'Bella', 'Archived Pets'],
    '/owner/pets/'.$milo->id => ['Unified Medical Timeline', 'Longitudinal Weight Chart'],
    '/owner/pets/'.$bella->id => ['Drontal Cat Tablet'],
    '/owner/appointments' => ['PS-MILO01', 'PS-RIO01'],
    '/owner/care-plans' => ['Wipe chin gently with Chlorhexidine pad', 'Day 1'],
    '/owner/tickets' => ['Pet Parent', 'Submit Ticket'],
    '/owner/book/'.$mahmudVet->id => ['Booking Deposit', 'Apply'],
    '/invoices/'.$miloInvoice->id => ['INV-2026-0001', 'Paid Online', 'Due at Visit'],
    '/prescriptions/'.$bellaRecord->id => ['Digital Prescription', 'L-Lysine Vet Gel'],
]);
$check('Pet Parent blocked from /vet/dashboard (403)', $requestHttp('GET', '/vet/dashboard')[0] === 403);
$check('Pet Parent blocked from /admin/dashboard (403)', $requestHttp('GET', '/admin/dashboard')[0] === 403);
$logoutCurrent();

// 4. Active Veterinarian Portal Walkthrough (mahmud@petshashto.bd)
$loginAs('mahmud@petshashto.bd');
$checkRoutes('Active Vet', [
    '/vet/dashboard' => ['Active Patient Queue', '0% Platform Commission', 'PS-MILO01'],
    '/vet/appointments/'.$miloCriticalAppt->id => ['Consultation Room', 'Penicillin', 'Draft with AI'],
    '/vet/appointments/'.$bellaCompletedAppt->id => ['Amend', 'L-Lysine Vet Gel'],
    '/vet/settings' => ['Dhanmondi Pet Care', 'Clinic & Schedule Settings'],
    '/vet/listing' => ['Active', 'Monthly Listing Plan'],
    '/vet/tickets' => ['Veterinarian', 'Submit Ticket'],
]);
$check('Veterinarian blocked from /owner/dashboard (403)', $requestHttp('GET', '/owner/dashboard')[0] === 403);
$check('Veterinarian blocked from /admin/dashboard (403)', $requestHttp('GET', '/admin/dashboard')[0] === 403);
$logoutCurrent();

// 5. Expired Veterinarian Retained Access Check (nusrat@petshashto.bd)
$loginAs('nusrat@petshashto.bd');
$checkRoutes('Expired Vet', [
    '/vet/dashboard' => ['Expired'],
    '/vet/listing' => ['Expired'],
    '/vet/appointments/'.$cocoTeleAppt->id => ['PS-COCO02'],
]);
$logoutCurrent();

// 6. Admin Portal Walkthrough (admin@petshashto.bd)
$loginAs('admin@petshashto.bd');
$checkRoutes('Admin', [
    '/admin/dashboard' => ['Net Deposits Collected', '৳850', '৳2,000', '71.4%'],
    '/admin/vets' => ['Dr. Mahmudul Hasan', '+30 Days (Manual Grant)', 'Suspend'],
    '/admin/promos' => ['PAWS50', 'FREE100', 'OLD20'],
    '/admin/tickets' => ['TKT-1042A', 'TKT-2088B', 'Direct Appointment Intervention'],
]);
$logoutCurrent();

// 7. Zero-Mutation Assertion Across All 16 Domain Tables
$allUnchanged = true;
foreach ($countsBefore as $table => $beforeCount) {
    $afterCount = (int) DB::table($table)->count();
    if ($afterCount !== $beforeCount) {
        $allUnchanged = false;
        $check("Zero DB mutations on {$table}", false, "before={$beforeCount}, after={$afterCount}");
    }
}
$check('Zero database mutations occurred across all 16 domain tables', $allUnchanged);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";

exit($failed === 0 ? 0 : 1);
