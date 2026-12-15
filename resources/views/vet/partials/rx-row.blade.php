<div class="p-2 rounded-2 bg-white border js-rx-row" style="border-color:rgba(20,49,41,0.14) !important;">
    <div class="row g-2 align-items-center">
        <div class="col-md-3">
            <input type="text" name="rx_items[{{ $idx }}][medicine]" value="{{ $item['medicine'] ?? '' }}" class="form-control form-control-sm" placeholder="Medicine Name *">
        </div>
        <div class="col-md-2">
            <input type="text" name="rx_items[{{ $idx }}][dosage]" value="{{ $item['dosage'] ?? '' }}" class="form-control form-control-sm" placeholder="Dosage">
        </div>
        <div class="col-md-2">
            <input type="text" name="rx_items[{{ $idx }}][frequency]" value="{{ $item['frequency'] ?? '' }}" list="rx-frequency-presets" class="form-control form-control-sm" placeholder="OD / BD / TID">
        </div>
        <div class="col-md-2">
            <input type="text" name="rx_items[{{ $idx }}][duration]" value="{{ $item['duration'] ?? '' }}" class="form-control form-control-sm" placeholder="Duration">
        </div>
        <div class="col-md-2">
            <input type="text" name="rx_items[{{ $idx }}][notes]" value="{{ $item['notes'] ?? '' }}" class="form-control form-control-sm" placeholder="Notes">
        </div>
        <div class="col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-outline-danger js-remove-row" title="Remove">×</button>
        </div>
    </div>
</div>
