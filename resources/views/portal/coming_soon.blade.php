@extends('layouts.portal')

@section('title', $pageTitle.' — Petshashto')

@section('portal_content')
<div class="ps-frame p-4 p-lg-5">
    <span class="ps-tag ps-tag-sand mb-2">{{ strtoupper($portalTitle) }} · PHASE 1 ROADMAP</span>
    <h1 class="ps-serif fs-2 mb-2">{{ $pageTitle }}</h1>
    <p class="ps-muted mb-4">{{ $phaseNote }}</p>
    <a href="{{ route(auth()->user()->dashboardRoute()) }}" class="btn btn-sm ps-btn-pine px-3">Return to Portal Overview</a>
</div>
@endsection
