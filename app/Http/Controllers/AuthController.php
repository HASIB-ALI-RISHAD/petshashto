<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VetProfile;
use App\Support\PetshashtoTaxonomy;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View
    {
        $rawRedirect = $request->query('redirect', '');
        $redirect = is_string($rawRedirect) ? $rawRedirect : '';
        if ($redirect !== '' && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            $request->session()->put('url.intended', $redirect);
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        $request->session()->regenerate();
        /** @var User $user */
        $user = Auth::user();

        return redirect()->intended(route($user->dashboardRoute()));
    }

    public function showRegister(Request $request): View
    {
        $defaultRole = $request->query('role') === 'vet' ? 'vet' : 'owner';

        return view('auth.register', [
            'defaultRole' => $defaultRole,
            'districts' => PetshashtoTaxonomy::DISTRICTS,
            'speciesList' => PetshashtoTaxonomy::SPECIES,
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $role = $request->input('role', 'owner');
        $districtInput = $request->input('district');
        $allowedThanas = is_string($districtInput)
            ? (PetshashtoTaxonomy::DISTRICTS[$districtInput] ?? [])
            : [];

        $rules = [
            'role' => ['required', Rule::in(['owner', 'vet'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'district' => ['required', 'string', Rule::in(array_keys(PetshashtoTaxonomy::DISTRICTS))],
            'thana_area' => ['nullable', 'string', 'max:80', Rule::in($allowedThanas)],
            'address' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        if ($role === 'vet') {
            $rules = array_merge($rules, [
                'thana_area' => ['required', 'string', 'max:80', Rule::in($allowedThanas)],
                'degree' => ['required', 'string', 'max:100'],
                'specialty' => ['required', 'string', 'max:100'],
                'clinic_name' => ['required', 'string', 'max:150'],
                'clinic_address' => ['required', 'string', 'max:255'],
                'accepted_species' => ['required', 'array', 'min:1'],
                'accepted_species.*' => ['required', 'string', Rule::in(PetshashtoTaxonomy::SPECIES)],
                'clinic_fee' => ['required', 'integer', 'min:0', 'max:50000'],
                'online_fee' => ['required', 'integer', 'min:0', 'max:50000'],
            ]);
        }

        $validated = $request->validate($rules);

        try {
            $user = DB::transaction(function () use ($validated): User {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'district' => $validated['district'],
                    'thana_area' => $validated['thana_area'] ?? null,
                    'address' => $validated['address'] ?? ($validated['clinic_address'] ?? null),
                    'role' => $validated['role'],
                    'password' => $validated['password'],
                ]);

                if ($validated['role'] === 'vet') {
                    $vetProfile = VetProfile::create([
                        'user_id' => $user->id,
                        'degree' => $validated['degree'],
                        'specialty' => $validated['specialty'],
                        'clinic_name' => $validated['clinic_name'],
                        'district' => $validated['district'],
                        'thana_area' => $validated['thana_area'],
                        'clinic_address' => $validated['clinic_address'],
                        'offers_clinic' => true,
                        'clinic_fee' => (int) $validated['clinic_fee'],
                        'offers_online' => true,
                        'online_fee' => (int) $validated['online_fee'],
                        'offers_home_visit' => false,
                        'home_visit_fee' => 1200,
                        'available_days' => 'Sat,Sun,Mon,Tue,Wed,Thu',
                        'available_windows' => PetshashtoTaxonomy::DEFAULT_TIME_WINDOWS,
                        'slots_per_window' => 3,
                        'is_suspended' => false,
                        'listing_plan_type' => 'trial',
                        'listing_expires_at' => now()->addDays(30),
                    ]);

                    $vetProfile->syncAcceptedSpecies($validated['accepted_species']);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return back()
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors(['email' => 'The email has already been taken.']);
            }

            throw $e;
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route($user->dashboardRoute())
            ->with('success', $user->role === 'vet'
                ? 'Welcome to Petshashto! Your 30-day Free Trial Listing Plan is active immediately.'
                : 'Welcome to Petshashto! Add your first Pet Passport to get started.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been signed out.');
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException) {
            return true;
        }

        if ((string) $exception->getCode() === '23000') {
            return true;
        }

        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($driverCode, [1062, 19], true);
    }
}
