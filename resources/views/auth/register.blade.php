@extends('layouts.app')

@section('title', 'Register — Petshashto')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="ps-frame p-4 p-lg-5">
                <span class="ps-tag ps-tag-pine mb-2">INSTANT ACCOUNT ACTIVATION</span>
                <h1 class="ps-serif fs-2 mb-1">Create your Petshashto account</h1>
                <p class="small ps-muted mb-4">
                    Pet Parents manage Pet Passports across clinics; Veterinarians go live immediately with a 30-day Free Trial Listing Plan.
                </p>

                @php $selectedRole = old('role', $defaultRole); @endphp

                <form method="POST" action="{{ route('register.store') }}" id="register-form">
                    @csrf

                    <div class="mb-4">
                        <label class="form-label small fw-semibold d-block">I am registering as</label>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="ps-frame p-3 d-flex align-items-center gap-2 w-100" style="cursor:pointer;">
                                    <input type="radio" name="role" value="owner" class="form-check-input mt-0 role-radio" @checked($selectedRole === 'owner')>
                                    <div>
                                        <div class="fw-semibold small">Pet Parent</div>
                                        <div class="small ps-muted">Manage Pet Passports &amp; book care</div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-6">
                                <label class="ps-frame p-3 d-flex align-items-center gap-2 w-100" style="cursor:pointer;">
                                    <input type="radio" name="role" value="vet" class="form-check-input mt-0 role-radio" @checked($selectedRole === 'vet')>
                                    <div>
                                        <div class="fw-semibold small">Veterinarian</div>
                                        <div class="small ps-muted">30-day Free Trial · 0% Commission</div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name</label>
                            <input type="text" name="name" value="{{ old('name') }}" required class="form-control" placeholder="e.g., Farhana Rahman or Dr. Mahmud">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" value="{{ old('email') }}" required class="form-control" placeholder="you@example.com">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Phone</label>
                            <input type="text" name="phone" value="{{ old('phone') }}" class="form-control" placeholder="+880 17XX-XXXXXX">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">District</label>
                            <select name="district" id="reg-district" class="form-select" required>
                                @foreach(array_keys($districts) as $dist)
                                    <option value="{{ $dist }}" @selected(old('district', 'Dhaka') === $dist)>{{ $dist }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Thana / Area</label>
                            <select name="thana_area" id="reg-thana" class="form-select">
                                <option value="">Select Area</option>
                            </select>
                        </div>
                        <div class="col-12" id="owner-address-wrap">
                            <label class="form-label small fw-semibold">Home Address (Optional)</label>
                            <input type="text" name="address" value="{{ old('address') }}" class="form-control" placeholder="House, Road, Area">
                        </div>
                    </div>

                    {{-- Veterinarian Onboarding Fields (Zero KYC Gate) --}}
                    <div id="vet-fields" class="p-3 p-lg-4 rounded-3 mb-4 {{ $selectedRole === 'vet' ? '' : 'd-none' }}" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.14);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <strong class="small" style="color:var(--ps-pine);">Clinic &amp; Practice Details</strong>
                            <span class="ps-tag ps-tag-pine">30-Day Free Trial Activated Immediately</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Veterinary Degree</label>
                                <input type="text" name="degree" value="{{ old('degree', 'DVM') }}" class="form-control vet-req" placeholder="e.g., DVM (BAU), MS in Medicine">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Specialty</label>
                                <input type="text" name="specialty" value="{{ old('specialty', 'Small Animal Medicine') }}" class="form-control vet-req">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Clinic Name</label>
                                <input type="text" name="clinic_name" value="{{ old('clinic_name') }}" class="form-control vet-req" placeholder="e.g., Dhanmondi Pet Care Clinic">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Clinic Street Address</label>
                                <input type="text" name="clinic_address" value="{{ old('clinic_address') }}" class="form-control vet-req" placeholder="House, Road, Area (Text Address)">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">In-Clinic Fee (BDT)</label>
                                <input type="number" name="clinic_fee" value="{{ old('clinic_fee', 600) }}" min="0" class="form-control vet-req">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Tele-Vet Online Fee (BDT)</label>
                                <input type="number" name="online_fee" value="{{ old('online_fee', 450) }}" min="0" class="form-control vet-req">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold d-block">Accepted Species (Select at least 1)</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach($speciesList as $sp)
                                        <label class="form-check-label small d-flex align-items-center gap-1">
                                            <input type="checkbox" name="accepted_species[]" value="{{ $sp }}" class="form-check-input"
                                                @checked(in_array($sp, old('accepted_species', ['Cat', 'Dog']), true))>
                                            <span>{{ $sp }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Password (min. 8 characters)</label>
                            <input type="password" name="password" required minlength="8" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Confirm Password</label>
                            <input type="password" name="password_confirmation" required minlength="8" class="form-control">
                        </div>
                    </div>

                    <button type="submit" class="btn ps-btn-pine w-100 py-2">Create Account</button>
                </form>

                <div class="text-center small ps-muted mt-4">
                    Already have an account? <a href="{{ route('login') }}" class="fw-semibold" style="color:var(--ps-pine);">Sign In</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const districtsMap = @json($districts);
    const distSelect = document.getElementById('reg-district');
    const thanaSelect = document.getElementById('reg-thana');
    const vetFields = document.getElementById('vet-fields');
    const ownerWrap = document.getElementById('owner-address-wrap');
    const vetInputs = document.querySelectorAll('.vet-req');
    const oldThana = @json(old('thana_area', 'Dhanmondi'));

    if (!distSelect || !thanaSelect || !vetFields || !ownerWrap) return;

    function populateThanas() {
        const dist = distSelect.value;
        const list = districtsMap[dist] || [];
        thanaSelect.innerHTML = '<option value="">Select Area</option>';
        list.forEach(function (area) {
            const opt = document.createElement('option');
            opt.value = area;
            opt.textContent = area;
            if (area === oldThana) opt.selected = true;
            thanaSelect.appendChild(opt);
        });
    }

    function syncRoleUI() {
        const selected = document.querySelector('.role-radio:checked')?.value || 'owner';
        const isVet = selected === 'vet';
        vetFields.classList.toggle('d-none', !isVet);
        ownerWrap.classList.toggle('d-none', isVet);
        vetInputs.forEach(function (el) { el.required = isVet; });
        thanaSelect.required = isVet;
    }

    document.querySelectorAll('.role-radio').forEach(function (radio) {
        radio.addEventListener('change', syncRoleUI);
    });
    distSelect.addEventListener('change', populateThanas);

    populateThanas();
    syncRoleUI();
});
</script>
@endpush
