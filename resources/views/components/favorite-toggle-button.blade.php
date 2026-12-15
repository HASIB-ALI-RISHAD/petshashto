@props(['vet', 'saved' => false, 'removeCard' => false])
@php
    $isSaved = (bool) $saved;
@endphp
<button
    type="button"
    class="btn btn-sm {{ $isSaved ? 'ps-btn-pine' : 'ps-btn-outline' }} px-3 js-fav-toggle"
    data-toggle-url="{{ route('owner.favorites.toggle', $vet) }}"
    data-saved="{{ $isSaved ? '1' : '0' }}"
    @if($removeCard) data-remove-card="1" @endif
    aria-pressed="{{ $isSaved ? 'true' : 'false' }}"
>
    <i class="bi {{ $isSaved ? 'bi-heart-fill' : 'bi-heart' }} me-1"></i>
    <span class="js-fav-label">{{ $isSaved ? 'Saved' : 'Save' }}</span>
</button>
