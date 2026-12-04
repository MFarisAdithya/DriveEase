@extends('layouts.portal')

@section('title', 'Detail Perawatan Kendaraan - DriveEase Staf')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('staff.maintenances.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-ink transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            Kembali ke Log Perawatan
        </a>
        <div class="flex items-center gap-2 ml-auto">
            <a href="{{ route('staff.maintenances.edit', $maintenance) }}" class="inline-flex min-h-10 items-center rounded-lg bg-action hover:bg-action-hover px-4 py-2 text-xs font-bold text-ink shadow-sm transition-colors">
                Ubah Catatan
            </a>
            <form method="POST" action="{{ route('staff.maintenances.destroy', $maintenance) }}" onsubmit="return confirm('Hapus catatan perawatan {{ $maintenance->title }}?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex min-h-10 items-center rounded-lg border border-danger-line bg-danger-surface px-4 py-2 text-xs font-bold text-danger hover:bg-danger-surface/80 transition-colors">
                    Hapus Catatan
                </button>
            </form>
        </div>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm overflow-hidden">
        <div class="p-6 sm:p-8 border-b border-line flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl font-bold text-ink">{{ $maintenance->title }}</h1>
                    <span class="inline-flex items-center rounded-full px-3 py-0.5 text-xs font-semibold {{ $maintenance->statusBadgeClasses() }}">
                        {{ $maintenance->statusLabel() }}
                    </span>
                </div>
                <p class="text-xs text-muted mt-1">{{ $maintenance->typeLabel() }}</p>
            </div>
            <div class="text-left sm:text-right text-xs">
                <span class="block text-muted">Unit Kendaraan</span>
                <strong class="text-sm text-ink block">{{ $maintenance->car?->name ?? '-' }} ({{ $maintenance->car?->plate_number ?? '-' }})</strong>
                @if ($maintenance->car)
                    <span class="text-muted">{{ $maintenance->car->readinessLabel() }}</span>
                @endif
            </div>
        </div>

        <div class="p-6 sm:p-8 space-y-6 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="rounded-lg border border-line bg-surface-raised p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted block">Tanggal Perawatan</span>
                    <strong class="text-sm text-ink mt-1 block">{{ $maintenance->maintenance_date?->format('d M Y') }}</strong>
                </div>
                <div class="rounded-lg border border-line bg-surface-raised p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted block">Odometer</span>
                    <strong class="text-sm text-ink mt-1 block">{{ $maintenance->odometer_km !== null ? number_format($maintenance->odometer_km, 0, ',', '.').' km' : 'Tidak dicatat' }}</strong>
                </div>
                <div class="rounded-lg border border-line bg-surface-raised p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted block">Bengkel / Lokasi</span>
                    <strong class="text-sm text-ink mt-1 block">{{ $maintenance->workshop_name ?: 'Garasi internal' }}</strong>
                </div>
            </div>

            <div>
                <h2 class="text-[11px] font-semibold uppercase tracking-wider text-muted mb-2">Rincian Keluhan / Pekerjaan</h2>
                <div class="rounded-lg border border-line bg-surface-raised p-4 text-sm text-ink leading-relaxed">
                    {{ $maintenance->description }}
                </div>
            </div>

            <div>
                <h2 class="text-[11px] font-semibold uppercase tracking-wider text-muted mb-2">Catatan Hasil Pengerjaan</h2>
                <div class="rounded-lg border border-line bg-surface-raised p-4 text-sm text-ink leading-relaxed">
                    {{ $maintenance->result_notes ?: 'Belum ada catatan hasil pengerjaan.' }}
                </div>
            </div>

            <div class="pt-4 border-t border-line flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-muted">
                <span>Dicatat oleh: <strong class="text-ink">{{ $maintenance->recorder?->name ?? '-' }}</strong> ({{ $maintenance->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB)</span>
                <span>
                    @if ($maintenance->completed_at)
                        Selesai pada: <strong class="text-ink">{{ $maintenance->completed_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</strong>
                    @elseif ($maintenance->updater)
                        Terakhir diperbarui oleh: <strong class="text-ink">{{ $maintenance->updater->name }}</strong>
                    @endif
                </span>
            </div>
        </div>
    </div>
</div>
@endsection
