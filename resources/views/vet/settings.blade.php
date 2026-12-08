@extends('layouts.portal')

@section('title', 'Clinic & Schedule — Veterinarian Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">PRACTICE CONFIGURATION</span>
        <h1 class="ps-serif fs-2 mb-0">Clinic &amp; Schedule Settings</h1>
    </div>
    <a href="{{ route('vets.show', $vet) }}" class="btn btn-sm ps-btn-outline">Preview Public Profile →</a>
</div>

<form method="POST" action="{{ route('vet.settings.update') }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <div class="ps-frame p-4 mb-4">
        <h2 class="ps-serif fs-4 mb-3">Portrait, Credentials &amp; Bio</h2>
        <div class="row g-3 align-items-center mb-3">
            <div class="col-auto">
                @if($vet->photoUrl())
                    <img src="{{ $vet->photoUrl() }}" alt="{{ $user->name }}" style="width:76px;height:76px;object-fit:cover;border-radius:12px;border:1px solid rgba(20,49,41,0.14);">
                @else
                    <div class="ps-monogram" style="width:76px;height:76px;font-size:1.75rem;">{{ $vet->initials() }}</div>
                @endif
            </div>
            <div class="col">
                <label class="form-label small fw-semibold">Veterinarian Portrait (JPG / PNG / WebP, max 2 MB)</label>
                <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="form-control form-control-sm">
                @if($vet->photo_path)
                    <div class="form-check mt-2">
                        <input type="checkbox" name="remove_photo" value="1" id="vet-remove-photo" class="form-check-input">
                        <label class="form-check-label small" for="vet-remove-photo">Remove existing portrait (use initials monogram)</label>
                    </div>
                @endif
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Degree</label>
                <input type="text" name="degree" value="{{ old('degree', $vet->degree) }}" required class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Specialty</label>
                <input type="text" name="specialty" value="{{ old('specialty', $vet->specialty) }}" required class="form-control">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Clinical Bio</label>
                <textarea name="bio" rows="3" class="form-control" placeholder="Years of practice, key clinical interests, and patient focus">{{ old('bio', $vet->bio) }}</textarea>
            </div>
        </div>
    </div>

    <div class="ps-frame p-4 mb-4">
        <h2 class="ps-serif fs-4 mb-3">Clinic Address (Text Card — No Maps)</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Clinic Name</label>
                <input type="text" name="clinic_name" value="{{ old('clinic_name', $vet->clinic_name) }}" required class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">District</label>
                <select name="district" id="vet-district" class="form-select" required>
                    @foreach(array_keys($districts) as $dist)
                        <option value="{{ $dist }}" @selected(old('district', $vet->district) === $dist)>{{ $dist }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Thana / Area</label>
                <select name="thana_area" id="vet-thana" class="form-select" required></select>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Full Clinic Address</label>
                <input type="text" name="clinic_address" value="{{ old('clinic_address', $vet->clinic_address) }}" required class="form-control">
            </div>
        </div>
    </div>

    <div class="ps-frame p-4 mb-4">
        <h2 class="ps-serif fs-4 mb-3">Care Modes &amp; Consultation Fees (0% Platform Commission)</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="offers_clinic" value="1" id="mode-clinic" class="form-check-input" @checked(old('offers_clinic', $vet->offers_clinic))>
                        <label class="form-check-label fw-semibold small" for="mode-clinic">In-Clinic Visits</label>
                    </div>
                    <label class="form-label small ps-muted">Fee (BDT)</label>
                    <input type="number" name="clinic_fee" value="{{ old('clinic_fee', $vet->clinic_fee) }}" min="0" required class="form-control form-control-sm">
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="offers_online" value="1" id="mode-online" class="form-check-input" @checked(old('offers_online', $vet->offers_online))>
                        <label class="form-check-label fw-semibold small" for="mode-online">Online Tele-Vet</label>
                    </div>
                    <label class="form-label small ps-muted">Fee (BDT)</label>
                    <input type="number" name="online_fee" value="{{ old('online_fee', $vet->online_fee) }}" min="0" required class="form-control form-control-sm">
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="offers_home_visit" value="1" id="mode-home" class="form-check-input" @checked(old('offers_home_visit', $vet->offers_home_visit))>
                        <label class="form-check-label fw-semibold small" for="mode-home">Home Visits</label>
                    </div>
                    <label class="form-label small ps-muted">Fee (BDT)</label>
                    <input type="number" name="home_visit_fee" value="{{ old('home_visit_fee', $vet->home_visit_fee) }}" min="0" required class="form-control form-control-sm">
                </div>
            </div>
        </div>
    </div>

    <div class="ps-frame p-4 mb-4">
        <h2 class="ps-serif fs-4 mb-3">Curated Accepted Species &amp; Clinic Services</h2>
        <div class="mb-4">
            <label class="form-label small fw-semibold d-block">Accepted Species (At least 1 required)</label>
            <div class="d-flex flex-wrap gap-3">
                @php $checkedSpecies = old('accepted_species', $vet->speciesList()); @endphp
                @foreach($speciesList as $sp)
                    <label class="form-check-label small d-flex align-items-center gap-1">
                        <input type="checkbox" name="accepted_species[]" value="{{ $sp }}" class="form-check-input" @checked(in_array($sp, $checkedSpecies, true))>
                        <span>{{ $sp }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div>
            <label class="form-label small fw-semibold d-block">Clinic Services</label>
            <div class="row g-2">
                @php $checkedServices = old('clinic_services', $vet->servicesList()); @endphp
                @foreach($servicesList as $svc)
                    <div class="col-sm-6 col-md-4">
                        <label class="form-check-label small d-flex align-items-center gap-2">
                            <input type="checkbox" name="clinic_services[]" value="{{ $svc }}" class="form-check-input" @checked(in_array($svc, $checkedServices, true))>
                            <span>{{ $svc }}</span>
                        </label>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="ps-frame p-4 mb-4">
        <h2 class="ps-serif fs-4 mb-3">Working Days, Time Windows &amp; Capacity</h2>
        <div class="mb-3">
            <label class="form-label small fw-semibold d-block">Working Days</label>
            <div class="d-flex flex-wrap gap-3">
                @php $checkedDays = old('available_days', $vet->workingDaysList()); @endphp
                @foreach($workingDays as $day)
                    <label class="form-check-label small d-flex align-items-center gap-1">
                        <input type="checkbox" name="available_days[]" value="{{ $day }}" class="form-check-input" @checked(in_array($day, $checkedDays, true))>
                        <span>{{ $day }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Slots Per Time Window (1–15)</label>
                <input type="number" name="slots_per_window" value="{{ old('slots_per_window', $vet->slots_per_window) }}" min="1" max="15" required class="form-control">
            </div>
        </div>

        <div>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label small fw-semibold mb-0">Daily Time Windows</label>
                <button type="button" id="add-window-btn" class="btn btn-sm ps-btn-outline">+ Add Time Window</button>
            </div>
            <div id="windows-list" class="d-grid gap-2">
                @foreach(old('available_windows', $vet->timeWindowsList()) as $win)
                    <div class="input-group input-group-sm window-row">
                        <input type="text" name="available_windows[]" value="{{ $win }}" required maxlength="60" class="form-control">
                        <button type="button" class="btn btn-outline-danger remove-window-btn">Remove</button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <button type="submit" class="btn ps-btn-pine px-4 py-2">Save Clinic &amp; Schedule Settings</button>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const districtsMap = @json($districts);
    const distSelect = document.getElementById('vet-district');
    const thanaSelect = document.getElementById('vet-thana');
    const currentThana = @json(old('thana_area', $vet->thana_area));

    function populateThanas() {
        const list = districtsMap[distSelect.value] || [];
        thanaSelect.innerHTML = '';
        list.forEach(function (area) {
            const opt = document.createElement('option');
            opt.value = area;
            opt.textContent = area;
            if (area === currentThana) opt.selected = true;
            thanaSelect.appendChild(opt);
        });
    }
    distSelect.addEventListener('change', populateThanas);
    populateThanas();

    const listWrap = document.getElementById('windows-list');
    document.getElementById('add-window-btn').addEventListener('click', function () {
        const div = document.createElement('div');
        div.className = 'input-group input-group-sm window-row';
        div.innerHTML = '<input type="text" name="available_windows[]" placeholder="e.g., Afternoon (3PM-5PM)" required maxlength="60" class="form-control">' +
            '<button type="button" class="btn btn-outline-danger remove-window-btn">Remove</button>';
        listWrap.appendChild(div);
    });

    listWrap.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-window-btn')) {
            if (listWrap.querySelectorAll('.window-row').length > 1) {
                e.target.closest('.window-row').remove();
            }
        }
    });
});
</script>
@endpush
