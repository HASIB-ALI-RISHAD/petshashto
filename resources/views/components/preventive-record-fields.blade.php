@props(['careTypes', 'record' => null, 'useOldInput' => false, 'submitLabel' => 'Save Preventive Record'])
@php
    $selectedType = $useOldInput
        ? old('care_type', $record?->care_type ?? 'Vaccine')
        : ($record?->care_type ?? 'Vaccine');
    $itemName = $useOldInput ? old('item_name', $record?->item_name) : ($record?->item_name ?? '');
    $adminDate = $useOldInput
        ? old('administered_date', $record?->administered_date?->format('Y-m-d') ?? now()->format('Y-m-d'))
        : ($record?->administered_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
    $dueDate = $useOldInput
        ? old('next_due_date', $record?->next_due_date?->format('Y-m-d') ?? now()->addMonths(3)->format('Y-m-d'))
        : ($record?->next_due_date?->format('Y-m-d') ?? now()->addMonths(3)->format('Y-m-d'));
    $batchNo = $useOldInput ? old('batch_no', $record?->batch_no) : ($record?->batch_no ?? '');
    $notes = $useOldInput ? old('notes', $record?->notes) : ($record?->notes ?? '');
@endphp
<div class="row g-2">
    <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Care Type</label>
        <select name="care_type" class="form-select form-select-sm" required>
            @foreach($careTypes as $type)
                <option value="{{ $type }}" @selected($selectedType === $type)>{{ $type }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-8">
        <label class="form-label small fw-semibold mb-1">Vaccine / Product Name</label>
        <input type="text" name="item_name" value="{{ $itemName }}" placeholder="e.g., Nobivac Tricat Trio or Drontal Cat" required class="form-control form-control-sm">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Administered Date</label>
        <input type="date" name="administered_date" value="{{ $adminDate }}" required class="form-control form-control-sm">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Next Due Date</label>
        <input type="date" name="next_due_date" value="{{ $dueDate }}" required class="form-control form-control-sm">
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold mb-1">Batch No. (Optional)</label>
        <input type="text" name="batch_no" value="{{ $batchNo }}" placeholder="LOT-102" class="form-control form-control-sm">
    </div>
    <div class="col-12">
        <label class="form-label small fw-semibold mb-1">Notes (Optional)</label>
        <input type="text" name="notes" value="{{ $notes }}" placeholder="Clinic or dose remarks" class="form-control form-control-sm">
    </div>
    <div class="col-12 mt-2">
        <button type="submit" class="btn btn-sm ps-btn-pine px-3">{{ $submitLabel }}</button>
    </div>
</div>
