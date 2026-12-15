@props([
    'points' => [],
    'compact' => false,
])

@php
    $pointCount = count($points);
    $weights = array_map(fn (array $p): float => (float) $p['weight_kg'], $points);
    $minW = $pointCount > 0 ? min($weights) : 0.0;
    $maxW = $pointCount > 0 ? max($weights) : 1.0;
    $spread = max(0.5, $maxW - $minW);
    $padMin = max(0.0, $minW - ($spread * 0.2));
    $padMax = $maxW + ($spread * 0.2);
    $range = max(0.2, $padMax - $padMin);

    $width = $compact ? 320 : 560;
    $height = $compact ? 118 : 148;
    $padX = 28;
    $padY = 20;
    $plotW = $width - ($padX * 2);
    $plotH = $height - ($padY * 2);

    $coords = [];
    foreach ($points as $idx => $pt) {
        $x = $pointCount === 1
            ? ($width / 2)
            : $padX + ($idx / ($pointCount - 1)) * $plotW;
        $ratio = ($pt['weight_kg'] - $padMin) / $range;
        $y = $padY + $plotH - ($ratio * $plotH);
        $coords[] = [
            'x' => round($x, 1),
            'y' => round($y, 1),
            'weight' => number_format((float) $pt['weight_kg'], 2),
            'label' => $pt['label'],
            'source' => $pt['source'],
        ];
    }

    $polyline = implode(' ', array_map(fn (array $c): string => $c['x'].','.$c['y'], $coords));
    $firstWeight = $pointCount > 0 ? $weights[0] : null;
    $lastWeight = $pointCount > 0 ? $weights[$pointCount - 1] : null;
    $deltaWeight = ($firstWeight !== null && $lastWeight !== null) ? round($lastWeight - $firstWeight, 2) : 0.0;
@endphp

<div class="ps-frame {{ $compact ? 'p-3 mb-3' : 'p-4 mb-4' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <span class="ps-tag ps-tag-sand mb-1">WEIGHT TREND</span>
            <h{{ $compact ? '3' : '2' }} class="ps-serif {{ $compact ? 'fs-5' : 'fs-4' }} mb-0">
                Longitudinal Weight Chart
            </h{{ $compact ? '3' : '2' }}>
        </div>
        @if($pointCount > 0)
            <div class="d-flex align-items-center gap-2 small">
                <strong style="color:var(--ps-pine);">{{ number_format((float) $lastWeight, 2) }} kg</strong>
                @if($pointCount > 1)
                    <span class="ps-tag {{ $deltaWeight > 0 ? 'ps-tag-pine' : ($deltaWeight < 0 ? 'ps-tag-ochre' : 'ps-tag-sand') }}">
                        {{ $deltaWeight > 0 ? '+' : '' }}{{ number_format($deltaWeight, 2) }} kg
                    </span>
                @endif
            </div>
        @endif
    </div>

    @if($pointCount === 0)
        <div class="small ps-muted">No recorded weight measurements yet.</div>
    @else
        <div class="rounded-3 p-2 mb-2" style="background:var(--ps-canvas);border:1px solid rgba(20,49,41,0.1);">
            <svg viewBox="0 0 {{ $width }} {{ $height }}" class="w-100 d-block" style="max-height:{{ $compact ? '128px' : '165px' }};" role="img" aria-label="Pet weight trend chart">
                <line x1="{{ $padX }}" y1="{{ $padY + $plotH }}" x2="{{ $width - $padX }}" y2="{{ $padY + $plotH }}" stroke="rgba(20,49,41,0.15)" stroke-width="1" />
                <line x1="{{ $padX }}" y1="{{ $padY + ($plotH / 2) }}" x2="{{ $width - $padX }}" y2="{{ $padY + ($plotH / 2) }}" stroke="rgba(20,49,41,0.08)" stroke-dasharray="3,3" stroke-width="1" />

                @if($pointCount > 1)
                    <polyline
                        fill="none"
                        stroke="#143129"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        points="{{ $polyline }}"
                    />
                @endif

                @foreach($coords as $pt)
                    <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#143129" stroke="#ffffff" stroke-width="1.5" />
                    <text x="{{ $pt['x'] }}" y="{{ max(12, $pt['y'] - 8) }}" text-anchor="middle" font-size="{{ $compact ? '10' : '11' }}" font-weight="700" fill="#143129">
                        {{ $pt['weight'] }} kg
                    </text>
                @endforeach
            </svg>
        </div>

        <div class="d-flex flex-wrap gap-2 small">
            @foreach($points as $pt)
                <span class="ps-tag ps-tag-sand">
                    {{ $pt['label'] }}: {{ number_format((float) $pt['weight_kg'], 2) }} kg
                </span>
            @endforeach
        </div>
    @endif
</div>
