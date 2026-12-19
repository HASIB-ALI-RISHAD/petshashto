<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Petshashto — Veterinary Care Built for Bangladesh Households')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;0,6..72,600;1,6..72,400&display=swap" rel="stylesheet">
    <style>
        :root {
            --ps-canvas: #f7f6f2;
            --ps-surface: #ffffff;
            --ps-pine: #143129;
            --ps-pine-soft: #1f483d;
            --ps-sage-tint: #dce8e1;
            --ps-sand: #e7dfd2;
            --ps-ochre: #c97b24;
            --ps-ochre-tint: #fdf3e7;
            --ps-crimson: #a63228;
            --ps-crimson-tint: #f9eae8;
            --ps-ink: #1b2421;
            --ps-muted: #5a6661;
        }
        body {
            font-family: 'DM Sans', system-ui, -apple-system, sans-serif;
            background: var(--ps-canvas);
            color: var(--ps-ink);
            font-variant-numeric: tabular-nums;
            line-height: 1.55;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        h1, h2, h3, h4, .ps-serif {
            font-family: 'Newsreader', Georgia, serif;
            font-weight: 500;
            letter-spacing: -0.02em;
            color: var(--ps-pine);
        }
        .ps-topbar {
            background: var(--ps-surface);
            border-bottom: 1px solid rgba(20, 49, 41, 0.14);
        }
        .ps-frame {
            background: var(--ps-surface);
            border: 1px solid rgba(20, 49, 41, 0.14);
            border-radius: 12px;
        }
        .ps-btn-pine {
            background: var(--ps-pine);
            color: #ffffff;
            border: 1px solid var(--ps-pine);
            border-radius: 8px;
            font-weight: 600;
        }
        .ps-btn-pine:hover {
            background: var(--ps-pine-soft);
            border-color: var(--ps-pine-soft);
            color: #ffffff;
        }
        .ps-btn-outline {
            background: transparent;
            color: var(--ps-pine);
            border: 1px solid rgba(20, 49, 41, 0.28);
            border-radius: 8px;
            font-weight: 600;
        }
        .ps-btn-outline:hover {
            background: var(--ps-sage-tint);
            border-color: var(--ps-pine);
            color: var(--ps-pine);
        }
        .ps-tag {
            display: inline-block;
            border-radius: 6px;
            padding: 2px 8px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .ps-tag-pine { background: var(--ps-sage-tint); color: var(--ps-pine); }
        .ps-tag-ochre { background: var(--ps-ochre-tint); color: var(--ps-ochre); }
        .ps-tag-crimson { background: var(--ps-crimson-tint); color: var(--ps-crimson); }
        .ps-tag-sand { background: var(--ps-sand); color: var(--ps-ink); }
        .ps-sidebar {
            width: 230px;
            flex-shrink: 0;
        }
        .ps-rail-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 0.87rem;
            font-weight: 600;
            color: var(--ps-muted);
            text-decoration: none;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .ps-rail-link:hover {
            background: rgba(20, 49, 41, 0.05);
            color: var(--ps-pine);
        }
        .ps-rail-link.active {
            background: var(--ps-sage-tint);
            color: var(--ps-pine);
        }
        .ps-muted { color: var(--ps-muted); }
        .ps-avatar {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid rgba(20, 49, 41, 0.14);
        }
        .ps-monogram {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            background: var(--ps-sage-tint);
            color: var(--ps-pine);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: 'Newsreader', Georgia, serif;
            font-size: 1.35rem;
            font-weight: 600;
            border: 1px solid rgba(20, 49, 41, 0.14);
            flex-shrink: 0;
        }
        @media (max-width: 991.98px) {
            .ps-sidebar { width: 100%; }
        }
        @media print {
            body { background: #ffffff !important; }
            .no-print { display: none !important; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <header class="ps-topbar py-3 sticky-top no-print">
        <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-4">
                <a href="{{ route('home') }}" class="text-decoration-none d-flex align-items-center gap-2">
                    <span class="ps-serif fs-3 fw-semibold" style="color:var(--ps-pine);">petshashto</span>
                    <span class="ps-tag ps-tag-pine d-none d-sm-inline-block">CLINICAL ATELIER</span>
                </a>
                <nav class="d-none d-md-flex align-items-center gap-3 small fw-semibold">
                    <a href="{{ route('home') }}#directory" class="text-decoration-none" style="color:var(--ps-muted);">Find Veterinarians</a>
                    <a href="{{ route('home') }}#for-vets" class="text-decoration-none" style="color:var(--ps-muted);">For Vets</a>
                </nav>
            </div>

            <div class="d-flex align-items-center gap-2">
                @auth
                    <span class="small d-none d-sm-inline ps-muted">{{ auth()->user()->name }}</span>
                    <a href="{{ route(auth()->user()->dashboardRoute()) }}" class="btn btn-sm ps-btn-pine px-3">My Portal</a>
                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm ps-btn-outline px-3">Log Out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-sm ps-btn-outline px-3">Sign In</a>
                    <a href="{{ route('register') }}" class="btn btn-sm ps-btn-pine px-3">Register</a>
                @endauth
            </div>
        </div>
    </header>

    <div class="flex-grow-1">
        @if(session('success') || session('error') || $errors->any())
            <div class="container pt-3 no-print">
                @if(session('success'))
                    <div class="alert alert-success border-0 rounded-3 mb-2" style="background:var(--ps-sage-tint);color:var(--ps-pine);">
                        <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger border-0 rounded-3 mb-2" style="background:var(--ps-crimson-tint);color:var(--ps-crimson);">
                        <i class="bi bi-exclamation-triangle me-1"></i>{{ session('error') }}
                    </div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger border-0 rounded-3 mb-2" style="background:var(--ps-crimson-tint);color:var(--ps-crimson);">
                        <strong class="d-block mb-1">Please check the form below:</strong>
                        <ul class="mb-0 ps-3 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        @yield('content')
    </div>

    <footer class="py-4 mt-5 border-top no-print" style="border-color:rgba(20,49,41,0.12) !important;">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small ps-muted">
            <div><strong style="color:var(--ps-pine);">petshashto</strong> · Nationwide Veterinary Marketplace · Bangladesh</div>
            <div>Dhaka · Chattogram · Sylhet · Rajshahi · Khulna</div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    window.petshashtoEscapeHtml = function (val) {
        const div = document.createElement('div');
        div.textContent = String(val ?? '');
        return div.innerHTML;
    };

    document.addEventListener('click', async function (event) {
        const btn = event.target.closest('.js-fav-toggle');
        if (!btn || btn.disabled) return;

        const url = btn.dataset.toggleUrl;
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (!url || !csrfMeta) return;

        btn.disabled = true;
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfMeta.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return;

            const data = await response.json();
            const isSaved = Boolean(data.saved);
            btn.dataset.saved = isSaved ? '1' : '0';
            btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
            btn.classList.toggle('ps-btn-pine', isSaved);
            btn.classList.toggle('ps-btn-outline', !isSaved);

            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-heart-fill', isSaved);
                icon.classList.toggle('bi-heart', !isSaved);
            }

            const label = btn.querySelector('.js-fav-label');
            if (label) {
                label.textContent = isSaved ? 'Saved' : 'Save';
            }

            if (btn.dataset.removeCard === '1' && !isSaved) {
                const card = btn.closest('.js-saved-vet-card');
                if (card) {
                    card.remove();
                }
            }
        } catch (_err) {
            // Preserve existing UI state on network/parse failures.
        } finally {
            btn.disabled = false;
        }
    });

    function syncCarePlanProgress(recordId, day, completed, total) {
        const percent = total > 0 ? Math.round((completed / total) * 100) : 0;
        const heading = document.querySelector(`.js-care-day-heading[data-record-id="${recordId}"]`);
        const textEl = document.querySelector(`.js-care-progress-text[data-record-id="${recordId}"]`);
        const barEl = document.querySelector(`.js-care-progress-bar[data-record-id="${recordId}"]`);

        if (heading) heading.textContent = `Day ${day} Progress`;
        if (textEl) textEl.textContent = `${completed} / ${total} completed (${percent}%)`;
        if (barEl) {
            barEl.style.width = `${percent}%`;
            barEl.setAttribute('aria-valuenow', String(percent));
        }
    }

    document.addEventListener('click', function (event) {
        const dayTab = event.target.closest('.js-care-day-tab');
        if (dayTab) {
            const recordId = dayTab.dataset.recordId;
            const day = dayTab.dataset.day;
            const card = dayTab.closest('.js-care-plan-card');
            if (!card) return;

            card.querySelectorAll('.js-care-day-tab').forEach(function (tab) {
                const isActive = tab.dataset.day === day;
                tab.classList.toggle('ps-btn-pine', isActive);
                tab.classList.toggle('ps-btn-outline', !isActive);
            });
            card.querySelectorAll('.js-care-day-panel').forEach(function (panel) {
                panel.classList.toggle('d-none', panel.dataset.day !== day);
            });

            syncCarePlanProgress(
                recordId,
                day,
                Number(dayTab.dataset.completed || 0),
                Number(dayTab.dataset.total || 0)
            );
            return;
        }

        const pill = event.target.closest('.js-timeline-pill');
        if (pill) {
            const timeline = pill.closest('#medical-timeline');
            if (!timeline || timeline.dataset.timelineLoaded !== 'all') return;

            event.preventDefault();
            const target = pill.dataset.timelineTarget || 'all';
            timeline.querySelectorAll('.js-timeline-pill').forEach(function (btn) {
                const isActive = btn.dataset.timelineTarget === target;
                btn.classList.toggle('ps-btn-pine', isActive);
                btn.classList.toggle('ps-btn-outline', !isActive);
            });

            let visibleCount = 0;
            timeline.querySelectorAll('.js-timeline-entry').forEach(function (entry) {
                const entryType = entry.dataset.entryType;
                const matches = target === 'all'
                    || (target === 'consultations' && entryType === 'consultation')
                    || (target === 'preventive' && entryType === 'preventive');
                entry.classList.toggle('d-none', !matches);
                if (matches) visibleCount++;
            });

            const emptyNote = timeline.querySelector('.js-timeline-empty-filtered');
            if (emptyNote) {
                emptyNote.classList.toggle('d-none', visibleCount > 0);
            }
        }
    });

    document.addEventListener('change', async function (event) {
        const checkbox = event.target.closest('.js-care-checkoff');
        if (!checkbox) return;

        const url = checkbox.dataset.checkoffUrl;
        const recordId = checkbox.dataset.recordId;
        const day = Number(checkbox.dataset.day || 1);
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (!url || !csrfMeta) return;

        checkbox.disabled = true;
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfMeta.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ day_number: day }),
            });

            if (!response.ok) {
                checkbox.checked = !checkbox.checked;
                return;
            }

            const data = await response.json();
            const checked = Boolean(data.checked);
            checkbox.checked = checked;

            const label = checkbox.closest('.form-check')?.querySelector('label');
            if (label) {
                label.classList.toggle('text-decoration-line-through', checked);
                label.classList.toggle('ps-muted', checked);
            }

            const tab = document.querySelector(`.js-care-day-tab[data-record-id="${recordId}"][data-day="${day}"]`);
            if (tab) {
                tab.dataset.completed = String(data.completed_count ?? 0);
                tab.dataset.total = String(data.total_count ?? 0);
            }

            syncCarePlanProgress(
                recordId,
                day,
                Number(data.completed_count ?? 0),
                Number(data.total_count ?? 0)
            );
        } catch (_err) {
            checkbox.checked = !checkbox.checked;
        } finally {
            checkbox.disabled = false;
        }
    });
    </script>
    @stack('scripts')
</body>
</html>
