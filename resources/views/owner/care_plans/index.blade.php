@extends('layouts.portal')

@section('title', 'Interactive Care Checklists — Pet Parent Portal')

@section('portal_content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <span class="ps-tag ps-tag-pine mb-1">DAILY RECOVERY TRACKER</span>
        <h1 class="ps-serif fs-2 mb-0">Interactive Care Checklists</h1>
        <div class="small ps-muted">Track Morning, Evening, and Anytime post-visit Care Plan tasks across Day 1 through completion.</div>
    </div>
    <a href="{{ route('owner.appointments.index') }}" class="btn btn-sm ps-btn-outline px-3">View Appointments</a>
</div>

@if($records->isEmpty())
    <div class="ps-frame p-4 text-center">
        <p class="ps-muted mb-3">
            No post-visit Care Plans yet. Once a Veterinarian signs a Consultation with recovery tasks, your interactive Day 1…N checklist appears here automatically.
        </p>
        <a href="{{ route('owner.pets.index') }}" class="btn btn-sm ps-btn-pine px-4">Open Pet Passports →</a>
    </div>
@else
    <div class="d-grid gap-4">
        @foreach($records as $record)
            @php
                $totalDays = $record->carePlanTotalDays();
                $defaultDay = $activeDays[$record->id] ?? $record->currentCarePlanDay();
                $isRunning = $record->isCarePlanRunningToday();
                $startDate = $record->carePlanStartDate();
                $endDate = $record->carePlanEndDate();
                $groupedTasks = $record->groupedCarePlanTasks();
                $defaultProgress = $record->carePlanDayProgress($defaultDay);
            @endphp
            <section class="ps-frame p-4 js-care-plan-card"
                     data-record-id="{{ $record->id }}"
                     style="{{ (int) $highlightedRecordId === (int) $record->id ? 'border-color:var(--ps-pine);box-shadow:0 0 0 1px rgba(20,49,41,0.22);' : '' }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="ps-tag {{ $isRunning ? 'ps-tag-pine' : 'ps-tag-sand' }}">
                                {{ $isRunning ? 'Active Care Plan · Day '.$record->currentCarePlanDay().' of '.$totalDays : 'Completed Care Window ('.$totalDays.' days)' }}
                            </span>
                            <span class="ps-tag ps-tag-sand">{{ $record->appointment?->booking_code }}</span>
                        </div>
                        <h2 class="ps-serif fs-3 mb-0">
                            {{ $record->pet?->name ?? 'Pet' }}
                            @if($record->pet?->trashed())
                                <span class="ps-tag ps-tag-sand ms-1">(Archived)</span>
                            @endif
                            <span class="ps-muted fs-6 fw-normal">· {{ $record->soap_assessment }}</span>
                        </h2>
                        <div class="small ps-muted mt-1">
                            Signed {{ $startDate->format('d M Y') }} (Day 1) – {{ $endDate->format('d M Y') }} (Day {{ $totalDays }})
                            · {{ $record->vet?->name }}
                            @if($record->vet?->vetProfile)
                                — {{ $record->vet->vetProfile->clinic_name }}
                            @endif
                        </div>
                    </div>

                    <a href="{{ route('prescriptions.show', $record) }}" class="btn btn-sm ps-btn-outline">
                        <i class="bi bi-file-medical me-1"></i>View Digital Rx
                    </a>
                </div>

                {{-- Day 1 .. Day N Tabs --}}
                <div class="d-flex flex-wrap gap-1 mb-3" role="tablist" aria-label="Care Plan Day Tabs">
                    @for($day = 1; $day <= $totalDays; $day++)
                        @php
                            $dayProg = $record->carePlanDayProgress($day);
                            $dayDate = $startDate->copy()->addDays($day - 1);
                            $isActive = $day === $defaultDay;
                        @endphp
                        <button type="button"
                                class="btn btn-sm js-care-day-tab {{ $isActive ? 'ps-btn-pine' : 'ps-btn-outline' }}"
                                data-record-id="{{ $record->id }}"
                                data-day="{{ $day }}"
                                data-completed="{{ $dayProg['completed'] }}"
                                data-total="{{ $dayProg['total'] }}">
                            Day {{ $day }}
                            <span class="opacity-75 small ms-1">({{ $dayDate->format('M d') }})</span>
                        </button>
                    @endfor
                </div>

                {{-- Live Progress Bar for Selected Day --}}
                <div class="p-3 rounded-3 mb-3" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                    <div class="d-flex justify-content-between align-items-center small mb-2">
                        <strong class="js-care-day-heading" data-record-id="{{ $record->id }}">Day {{ $defaultDay }} Progress</strong>
                        <span class="fw-semibold js-care-progress-text" data-record-id="{{ $record->id }}" style="color:var(--ps-pine);">
                            {{ $defaultProgress['completed'] }} / {{ $defaultProgress['total'] }} completed ({{ $defaultProgress['percent'] }}%)
                        </span>
                    </div>
                    <div class="progress" style="height:8px;background:rgba(20,49,41,0.1);">
                        <div class="progress-bar js-care-progress-bar"
                             data-record-id="{{ $record->id }}"
                             role="progressbar"
                             style="width:{{ $defaultProgress['percent'] }}%;background:var(--ps-pine);"
                             aria-valuenow="{{ $defaultProgress['percent'] }}"
                             aria-valuemin="0"
                             aria-valuemax="100"></div>
                    </div>
                </div>

                {{-- Day Panels (Day 1..N) --}}
                @for($day = 1; $day <= $totalDays; $day++)
                    <div class="js-care-day-panel {{ $day === $defaultDay ? '' : 'd-none' }}"
                         data-record-id="{{ $record->id }}"
                         data-day="{{ $day }}">
                        <div class="row g-3 mb-3">
                            @foreach($groupedTasks as $bucket => $tasks)
                                @if($tasks->isNotEmpty())
                                    <div class="col-md-4">
                                        <div class="p-3 rounded-3 h-100" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.12);">
                                            <div class="small text-uppercase fw-bold mb-2" style="color:var(--ps-pine);letter-spacing:0.05em;">
                                                {{ $bucket }}
                                            </div>
                                            <div class="d-grid gap-2">
                                                @foreach($tasks as $task)
                                                    @php
                                                        $checked = $task->isCompletedOnDay($day);
                                                        $inputId = "cp-{$record->id}-d{$day}-t{$task->id}";
                                                    @endphp
                                                    <div class="form-check small mb-0">
                                                        <input type="checkbox"
                                                               class="form-check-input js-care-checkoff"
                                                               id="{{ $inputId }}"
                                                               data-checkoff-url="{{ route('owner.care-tasks.checkoff', $task) }}"
                                                               data-record-id="{{ $record->id }}"
                                                               data-task-id="{{ $task->id }}"
                                                               data-day="{{ $day }}"
                                                               @checked($checked)>
                                                        <label for="{{ $inputId }}"
                                                               class="form-check-label {{ $checked ? 'text-decoration-line-through ps-muted' : '' }}">
                                                            {{ $task->task_text }}
                                                        </label>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endfor

                {{-- Diet & Hydration + Red Flags --}}
                @if($record->care_plan_diet || ! empty($record->care_plan_red_flags))
                    <div class="row g-3">
                        @if($record->care_plan_diet)
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 h-100 small" style="background:var(--ps-sage-tint);border:1px solid rgba(20,49,41,0.14);">
                                    <div class="fw-bold mb-1" style="color:var(--ps-pine);">Diet &amp; Hydration</div>
                                    <div>{{ $record->care_plan_diet }}</div>
                                </div>
                            </div>
                        @endif
                        @if(! empty($record->care_plan_red_flags))
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 h-100 small" style="background:var(--ps-crimson-tint);border:1px solid rgba(166,50,40,0.22);">
                                    <div class="fw-bold mb-1" style="color:var(--ps-crimson);">Red-Flag Warning Signs</div>
                                    <ul class="mb-0 ps-3">
                                        @foreach($record->care_plan_red_flags as $flag)
                                            <li>{{ $flag }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endif
@endsection
