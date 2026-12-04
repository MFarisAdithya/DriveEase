@extends('layouts.portal')

@section('title', 'Ubah Catatan Perawatan - DriveEase Staf')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <a href="{{ route('staff.maintenances.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-ink transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            Kembali ke Log Perawatan
        </a>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm p-6 sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-4 mb-6">
            <div>
                <h1 class="text-lg font-bold text-ink">Ubah Catatan Perawatan</h1>
                <p class="text-xs text-muted mt-0.5">{{ $maintenance->car?->name }} ({{ $maintenance->car?->plate_number }})</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $maintenance->statusBadgeClasses() }}">
                {{ $maintenance->statusLabel() }}
            </span>
        </div>

        <form action="{{ route('staff.maintenances.update', $maintenance) }}" method="POST" class="space-y-5">
            @csrf
            @method('PUT')

            @include('staff.maintenances._form')

            <div class="pt-4 border-t border-line flex items-center justify-end gap-3">
                <a href="{{ route('staff.maintenances.show', $maintenance) }}" class="px-4 py-2.5 text-xs font-semibold text-ink hover:bg-surface-hover rounded-lg transition-colors">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-action hover:bg-action-hover text-ink text-xs font-bold rounded-lg shadow-sm transition-colors">
                    Perbarui Catatan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
