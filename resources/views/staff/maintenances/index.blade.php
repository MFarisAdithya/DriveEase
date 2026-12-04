@extends('layouts.portal')

@section('title', 'Log Perawatan & Servis Armada - DriveEase Staf')

@section('content')
<div class="space-y-6">
    <!-- Header & Primary Actions -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-ink">Log Perawatan &amp; Servis Armada</h1>
            <p class="text-xs text-muted mt-0.5">Catat, pantau, perbarui progres, dan kelola riwayat servis maupun perbaikan unit kendaraan.</p>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2 ml-auto">
            <a href="{{ route('staff.readiness.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-line bg-surface px-4 py-2 text-xs font-bold text-ink hover:bg-surface-hover transition-colors">
                Kesiapan Armada
            </a>
            <a href="{{ route('staff.maintenances.create') }}" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-action hover:bg-action-hover px-4 py-2 text-xs font-bold text-ink shadow-sm transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Tambah Catatan
            </a>
        </div>
    </div>

    <!-- Summary Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Total Catatan</span>
            <p class="text-2xl font-bold text-ink mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-info">Dijadwalkan</span>
            <p class="text-2xl font-bold text-info mt-1">{{ $stats['scheduled'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-warning">Dalam Proses</span>
            <p class="text-2xl font-bold text-warning mt-1">{{ $stats['in_progress'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-success">Selesai</span>
            <p class="text-2xl font-bold text-success mt-1">{{ $stats['completed'] }}</p>
        </div>
    </div>

    <!-- Search & Filters -->
    <form method="GET" action="{{ route('staff.maintenances.index') }}" class="bg-surface rounded-xl border border-line p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr_auto] items-end gap-3 text-xs">
        <div>
            <label for="maintenance_search" class="block font-semibold text-ink mb-1">Cari Catatan / Unit</label>
            <input id="maintenance_search" name="search" type="text" value="{{ request('search') }}" placeholder="Judul, bengkel, nama mobil, atau plat..." class="w-full min-w-0 rounded-lg border border-field-line bg-surface-raised p-2.5 text-sm">
        </div>
        <div>
            <label for="filter_car_id" class="block font-semibold text-ink mb-1">Kendaraan</label>
            <select id="filter_car_id" name="car_id" class="w-full min-w-0 rounded-lg border border-field-line bg-surface-raised p-2.5 text-sm">
                <option value="">Semua Armada</option>
                @foreach ($cars as $car)
                    <option value="{{ $car->id }}" @selected((string) request('car_id') === (string) $car->id)>
                        {{ $car->name }} ({{ $car->plate_number }})
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter_type" class="block font-semibold text-ink mb-1">Jenis Perawatan</label>
            <select id="filter_type" name="maintenance_type" class="w-full min-w-0 rounded-lg border border-field-line bg-surface-raised p-2.5 text-sm">
                <option value="">Semua Jenis</option>
                @foreach ($typeLabels as $code => $label)
                    <option value="{{ $code }}" @selected(request('maintenance_type') === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter_status" class="block font-semibold text-ink mb-1">Status</label>
            <select id="filter_status" name="status" class="w-full min-w-0 rounded-lg border border-field-line bg-surface-raised p-2.5 text-sm">
                <option value="">Semua Status</option>
                @foreach ($statusLabels as $code => $label)
                    <option value="{{ $code }}" @selected(request('status') === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center justify-end gap-3">
            @if (request()->anyFilled(['search', 'car_id', 'maintenance_type', 'status']))
                <a href="{{ route('staff.maintenances.index') }}" class="text-danger font-semibold hover:underline py-2">Reset</a>
            @endif
            <button type="submit" class="min-h-10 rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink transition-colors">
                Filter
            </button>
        </div>
    </form>

    <!-- Maintenance Table -->
    <div class="bg-surface rounded-xl border border-line shadow-sm overflow-hidden">
        <div role="region" aria-label="Daftar log perawatan kendaraan" tabindex="0" class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-raised text-[11px] font-semibold text-muted uppercase tracking-wider border-b border-line">
                        <th scope="col" class="px-4 py-3">Tanggal</th>
                        <th scope="col" class="px-4 py-3">Kendaraan</th>
                        <th scope="col" class="px-4 py-3">Pekerjaan &amp; Jenis</th>
                        <th scope="col" class="px-4 py-3">Bengkel / Odometer</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3">Petugas</th>
                        <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-xs">
                    @forelse ($maintenances as $item)
                        <tr class="hover:bg-surface-raised/80 transition-colors">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="font-semibold text-ink block">{{ $item->maintenance_date?->format('d M Y') }}</span>
                                @if ($item->completed_at)
                                    <span class="text-[11px] text-muted">Selesai: {{ $item->completed_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="font-bold text-ink block">{{ $item->car?->name ?? 'Unit terhapus' }}</span>
                                <span class="font-mono text-[11px] text-muted">{{ $item->car?->plate_number ?? '-' }}</span>
                            </td>
                            <td class="px-4 py-3.5 max-w-xs">
                                <a href="{{ route('staff.maintenances.show', $item) }}" class="font-bold text-link hover:underline block">{{ $item->title }}</a>
                                <span class="text-muted">{{ $item->typeLabel() }}</span>
                            </td>
                            <td class="px-4 py-3.5 text-muted">
                                <span class="block text-ink">{{ $item->workshop_name ?: 'Internal garasi' }}</span>
                                <span>{{ $item->odometer_km !== null ? number_format($item->odometer_km, 0, ',', '.').' km' : 'Kilometer tidak dicatat' }}</span>
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold {{ $item->statusBadgeClasses() }}">
                                    {{ $item->statusLabel() }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-muted">
                                <span class="block text-ink font-medium">{{ $item->recorder?->name ?? '-' }}</span>
                                @if ($item->updater && $item->updater->id !== $item->recorder?->id)
                                    <span class="text-[11px]">Diperbarui: {{ $item->updater->name }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <a href="{{ route('staff.maintenances.show', $item) }}" class="rounded-lg border border-field-line bg-surface-raised px-2.5 py-1.5 font-semibold text-ink hover:bg-surface-hover transition-colors">
                                        Detail
                                    </a>
                                    <a href="{{ route('staff.maintenances.edit', $item) }}" class="rounded-lg border border-field-line bg-surface px-2.5 py-1.5 font-semibold text-link hover:bg-surface-hover transition-colors">
                                        Ubah
                                    </a>
                                    <form method="POST" action="{{ route('staff.maintenances.destroy', $item) }}" class="inline-block" onsubmit="return confirm('Hapus catatan perawatan {{ $item->title }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-2.5 py-1.5 font-semibold text-danger hover:bg-danger-surface/80 transition-colors">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-muted">
                                <p class="font-medium">Belum ada catatan perawatan yang sesuai filter.</p>
                                @if (request()->anyFilled(['search', 'car_id', 'maintenance_type', 'status']))
                                    <a href="{{ route('staff.maintenances.index') }}" class="text-link hover:underline mt-1 inline-block">Tampilkan semua catatan</a>
                                @else
                                    <a href="{{ route('staff.maintenances.create') }}" class="text-link hover:underline mt-1 inline-block">Tambah catatan perawatan pertama &rarr;</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($maintenances->hasPages())
            <div class="border-t border-line p-4">
                {{ $maintenances->links('layouts.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
