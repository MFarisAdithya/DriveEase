@extends('layouts.admin')

@section('title', 'Voucher Promo - DriveEase Admin')
@section('page_title', 'Kelola Voucher Promo')

@section('content')
<div class="space-y-6">
    <!-- Top Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Total Voucher</span>
            <p class="text-2xl font-bold text-ink mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-success">Sedang Aktif</span>
            <p class="text-2xl font-bold text-success mt-1">{{ $stats['active'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-info">Total Pemakaian</span>
            <p class="text-2xl font-bold text-info mt-1">{{ $stats['total_redemptions'] }}</p>
        </div>
        <div class="bg-surface rounded-xl p-4 border border-line shadow-sm">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Nonaktif</span>
            <p class="text-2xl font-bold text-ink mt-1">{{ $stats['inactive'] }}</p>
        </div>
    </div>

    <!-- Filter & Add Action -->
    <div class="bg-surface rounded-xl p-5 border border-line shadow-sm flex flex-col lg:flex-row lg:items-end justify-between gap-4">
        <form action="{{ route('admin.vouchers.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr_auto] items-end gap-3 flex-1 text-xs">
            <div>
                <label for="voucher_search" class="block font-semibold text-ink mb-1">Cari Kode / Nama</label>
                <input type="text"
                       id="voucher_search"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Cari kode atau nama voucher..."
                       class="w-full rounded-lg border border-field-line bg-surface-raised px-3 py-2 text-sm focus:outline-none focus:border-focus focus:ring-1 focus:ring-focus">
            </div>
            <div>
                <label for="voucher_type_filter" class="block font-semibold text-ink mb-1">Jenis Potongan</label>
                <select id="voucher_type_filter" name="discount_type" class="w-full rounded-lg border border-field-line bg-surface-raised px-3 py-2 text-sm">
                    <option value="">Semua Jenis</option>
                    @foreach ($typeLabels as $code => $label)
                        <option value="{{ $code }}" @selected(request('discount_type') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="voucher_status_filter" class="block font-semibold text-ink mb-1">Status</label>
                <select id="voucher_status_filter" name="status" class="w-full rounded-lg border border-field-line bg-surface-raised px-3 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="active" @selected(request('status') === 'active')>Aktif</option>
                    <option value="upcoming" @selected(request('status') === 'upcoming')>Belum Berlaku</option>
                    <option value="expired" @selected(request('status') === 'expired')>Kedaluwarsa</option>
                    <option value="exhausted" @selected(request('status') === 'exhausted')>Kuota Habis</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
                </select>
            </div>
            <div class="flex items-center justify-end gap-2">
                @if (request()->anyFilled(['search', 'discount_type', 'status']))
                    <a href="{{ route('admin.vouchers.index') }}" class="text-danger font-semibold hover:underline py-2">Reset</a>
                @endif
                <button type="submit" class="min-h-10 rounded-lg bg-surface-hover hover:bg-line px-4 py-2 font-semibold text-ink transition-colors">
                    Filter
                </button>
            </div>
        </form>

        <a href="{{ route('admin.vouchers.create') }}" class="inline-flex min-h-10 items-center justify-center gap-2 self-end px-4 py-2 bg-action hover:bg-action-hover text-ink text-xs font-bold rounded-lg shadow-sm transition-colors shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Buat Voucher Baru
        </a>
    </div>

    <!-- Vouchers Table -->
    <div class="bg-surface rounded-xl border border-line shadow-sm overflow-hidden">
        <div role="region" aria-label="Daftar voucher promo" tabindex="0" class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-raised text-[11px] font-semibold text-muted uppercase tracking-wider border-b border-line">
                        <th scope="col" class="py-3 px-4">Kode &amp; Nama</th>
                        <th scope="col" class="py-3 px-4">Potongan</th>
                        <th scope="col" class="py-3 px-4">Min. Sewa</th>
                        <th scope="col" class="py-3 px-4">Kuota Terpakai</th>
                        <th scope="col" class="py-3 px-4">Masa Berlaku (WIB)</th>
                        <th scope="col" class="py-3 px-4">Status</th>
                        <th scope="col" class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-xs">
                    @forelse ($vouchers as $voucher)
                        <tr class="hover:bg-surface-raised/80 transition-colors">
                            <td class="py-3.5 px-4">
                                <a href="{{ route('admin.vouchers.show', $voucher) }}" class="font-mono font-bold text-link hover:underline block">{{ $voucher->code }}</a>
                                <span class="text-ink font-medium">{{ $voucher->name }}</span>
                            </td>
                            <td class="py-3.5 px-4">
                                <strong class="text-ink block">{{ $voucher->discountSummary() }}</strong>
                                <span class="text-muted">{{ $voucher->typeLabel() }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-ink font-semibold">
                                Rp {{ number_format((float) $voucher->min_transaction_amount, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4">
                                <strong class="text-ink">{{ $voucher->used_count }}</strong>
                                <span class="text-muted">/ {{ $voucher->usage_limit ?? 'Tanpa batas' }}</span>
                                <span class="block text-[11px] text-muted">Maks {{ $voucher->usage_limit_per_user }}x / pelanggan</span>
                            </td>
                            <td class="py-3.5 px-4 text-muted">
                                <span class="block">Mulai: <strong class="text-ink">{{ $voucher->starts_at ? $voucher->starts_at->timezone('Asia/Jakarta')->format('d M Y H:i') : 'Langsung' }}</strong></span>
                                <span class="block">Akhir: <strong class="text-ink">{{ $voucher->expires_at ? $voucher->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i') : 'Tanpa batas' }}</strong></span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold {{ $voucher->availabilityBadgeClasses() }}">
                                    {{ $voucher->availabilityLabel() }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <a href="{{ route('admin.vouchers.show', $voucher) }}" class="rounded-lg border border-field-line bg-surface-raised px-2.5 py-1.5 font-semibold text-ink hover:bg-surface-hover transition-colors">
                                        Detail
                                    </a>
                                    <a href="{{ route('admin.vouchers.edit', $voucher) }}" class="rounded-lg border border-field-line bg-surface px-2.5 py-1.5 font-semibold text-link hover:bg-surface-hover transition-colors">
                                        Ubah
                                    </a>
                                    <form method="POST" action="{{ route('admin.vouchers.toggle-status', $voucher) }}" class="inline-block">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-field-line bg-surface px-2.5 py-1.5 font-semibold text-ink hover:bg-surface-hover transition-colors">
                                            {{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    @if ($voucher->redemptions_count === 0)
                                        <form method="POST" action="{{ route('admin.vouchers.destroy', $voucher) }}" class="inline-block" onsubmit="return confirm('Hapus voucher {{ $voucher->code }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-2.5 py-1.5 font-semibold text-danger hover:bg-danger-surface/80 transition-colors">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-muted">
                                <p class="font-medium">Belum ada voucher promo yang ditemukan.</p>
                                <a href="{{ route('admin.vouchers.create') }}" class="text-xs text-link hover:underline mt-1 inline-block">Buat voucher promo pertama &rarr;</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($vouchers->hasPages())
            <div class="p-4 border-t border-line">
                {{ $vouchers->links('layouts.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
