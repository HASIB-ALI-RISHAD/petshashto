<div class="p-2 rounded-2 bg-white border js-task-row" style="border-color:rgba(20,49,41,0.14) !important;">
    <input type="hidden" name="tasks[{{ $idx }}][id]" value="{{ $task['id'] ?? '' }}">
    <div class="row g-2 align-items-center">
        <div class="col-md-3">
            <select name="tasks[{{ $idx }}][time_of_day]" class="form-select form-select-sm">
                @foreach($careTaskTimes as $bucket)
                    <option value="{{ $bucket }}" @selected(($task['time_of_day'] ?? 'Morning') === $bucket)>{{ $bucket }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-8">
            <input type="text" name="tasks[{{ $idx }}][task_text]" value="{{ $task['task_text'] ?? '' }}" class="form-control form-control-sm" placeholder="Daily home care task...">
        </div>
        <div class="col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-outline-danger js-remove-row" title="Remove">×</button>
        </div>
    </div>
</div>
