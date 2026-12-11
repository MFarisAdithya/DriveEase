@extends('layouts.admin')

@section('title', 'Detail Voucher ' . $voucher->code . ' - DriveEase Admin')
@section('page_title', 'Detail Voucher Promo')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.vouchers.index') }}" class="text-xs font-semibold text-muted hover:text-ink">
            &larr; Kembali ke Daftar Voucher
        </a>
        <div class="flex flex-wrap items-center justify-end gap-2 ml-auto">
            <form method="POST" action="{{ route('admin.vouchers.toggle-status', $voucher) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="min-h-10 rounded-lg border border-field-line bg-surface px-4 py-2 text-xs font-bold text-ink hover:bg-surface-hover">
                    {{ $voucher->is_active ? 'Nonaktifkan Voucher' : 'Aktifkan Voucher' }}
                </button>
            </form>
            <a href="{{ route('admin.vouchers.edit', $voucher) }}" class="inline-flex min-h-10 items-center rounded-lg bg-action hover:bg-action-hover px-4 py-2 text-xs font-bold text-ink shadow-sm">
                Ubah Voucher
            </a>
            @if ($redemptions->total() === 0)
                <form method="POST" action="{{ route('admin.vouchers.destroy', $voucher) }}" onsubmit="return confirm('Hapus voucher {{ $voucher->code }}?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="min-h-10 rounded-lg border border-danger-line bg-danger-surface px-4 py-2 text-xs font-bold text-danger">
                        Hapus Voucher
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm p-6 sm:p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-line pb-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="font-mono text-2xl font-extrabold text-ink">{{ $voucher->code }}</h2>
                    <span class="rounded-full px-3 py-0.5 text-xs font-semibold {{ $voucher->availabilityBadgeClasses() }}">
                        {{ $voucher->availabilityLabel() }}
                    </span>
                </div>
                <p class="text-sm text-muted mt-1">{{ $voucher->name }}</p>
            </div>
            <div class="text-left sm:text-right">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-muted block">{{ $voucher->typeLabel() }}</span>
                <strong class="text-2xl font-extrabold text-ink">{{ $voucher->discountSummary() }}</strong>
            </div>
        </div>

        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <dt class="text-muted font-semibold uppercase">Minimal Sewa</dt>
                <dd class="mt-1 text-sm font-bold text-ink">Rp {{ number_format((float) $voucher->min_transaction_amount, 0, ',', '.') }}</dd>
            </div>
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <dt class="text-muted font-semibold uppercase">Kuota Terpakai</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $voucher->used_count }} / {{ $voucher->usage_limit ?? 'Tanpa batas' }}</dd>
            </div>
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <dt class="text-muted font-semibold uppercase">Batas per Pelanggan</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $voucher->usage_limit_per_user }} kali</dd>
            </div>
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <dt class="text-muted font-semibold uppercase">Dibuat Oleh</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $voucher->creator?->name ?? '-' }}</dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <span class="text-muted font-semibold uppercase block">Masa Berlaku (WIB)</span>
                <p class="mt-1 text-ink">Mulai: <strong>{{ $voucher->starts_at ? $voucher->starts_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : 'Langsung aktif' }}</strong></p>
                <p class="mt-0.5 text-ink">Berakhir: <strong>{{ $voucher->expires_at ? $voucher->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : 'Tanpa batas waktu' }}</strong></p>
            </div>
            <div class="rounded-lg border border-line bg-surface-raised p-4">
                <span class="text-muted font-semibold uppercase block">Keterangan</span>
                <p class="mt-1 text-ink">{{ $voucher->description ?: 'Tidak ada keterangan tambahan.' }}</p>
            </div>
        </div>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm overflow-hidden">
        <div class="p-5 border-b border-line">
            <h3 class="text-base font-bold text-ink">Riwayat Penukaran Voucher</h3>
        </div>
        <div role="region" aria-label="Riwayat penukaran voucher" tabindex="0" class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-raised text-[11px] font-semibold text-muted uppercase tracking-wider border-b border-line">
                        <th scope="col" class="py-3 px-4">Kode Pesanan</th>
                        <th scope="col" class="py-3 px-4">Pelanggan</th>
                        <th scope="col" class="py-3 px-4">Potongan</th>
                        <th scope="col" class="py-3 px-4">Status</th>
                        <th scope="col" class="py-3 px-4">Waktu (WIB)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line text-xs">
                    @forelse ($redemptions as $redemption)
                        <tr class="hover:bg-surface-raised/80">
                            <td class="py-3 px-4 font-mono font-bold">
                                @if ($redemption->rental)
                                    <a href="{{ route('admin.bookings.show', $redemption->rental) }}" class="text-link hover:underline">{{ $redemption->rental->rental_code }}</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <strong class="text-ink block">{{ $redemption->user?->name ?? '-' }}</strong>
                                <span class="text-muted">{{ $redemption->user?->email ?? 'Walk-in' }}</span>
                            </td>
                            <td class="py-3 px-4 font-bold text-ink">
                                Rp {{ number_format((float) $redemption->discount_amount, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 font-semibold {{ $redemption->status === \App\Models\VoucherRedemption::STATUS_APPLIED ? 'bg-success-surface text-success' : 'bg-surface-hover text-muted' }}">
                                    {{ $redemption->statusLabel() }}
                                </span>
                                @if ($redemption->release_reason)
                                    <span class="block text-[11px] text-muted mt-0.5">{{ $redemption->release_reason }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-muted">
                                <span>Dipakai: {{ $redemption->redeemed_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                                @if ($redemption->released_at)
                                    <span class="block">Dikembalikan: {{ $redemption->released_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-muted">Belum ada pelanggan yang menukarkan voucher ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($redemptions->hasPages())
            <div class="p-4 border-t border-line">
                {{ $redemptions->links('layouts.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
