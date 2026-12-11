@extends('layouts.admin')

@section('title', 'Kelola Voucher - DriveEase Admin')
@section('page_title', 'Kelola Voucher Promo')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    {{-- Form Tambah Voucher --}}
    <div class="bg-surface rounded-xl border border-line p-6 shadow-sm">
        <h2 class="text-base font-bold text-ink mb-4">Buat Voucher Baru</h2>

        @if ($errors->any())
            <ul class="mb-4 rounded-lg border border-danger-line bg-danger-surface p-3 text-xs text-danger space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('admin.vouchers.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end text-xs">
            @csrf
            <div>
                <label for="code" class="block font-semibold text-ink mb-1">Kode Voucher</label>
                <input id="code" name="code" value="{{ old('code') }}" required placeholder="HEMAT50K" class="w-full rounded-lg border border-field-line bg-surface-raised p-2.5 font-mono uppercase">
            </div>
            <div>
                <label for="discount_type" class="block font-semibold text-ink mb-1">Jenis Potongan</label>
                <select id="discount_type" name="discount_type" class="w-full rounded-lg border border-field-line bg-surface-raised p-2.5">
                    <option value="fixed" @selected(old('discount_type') === 'fixed')>Nominal (Rp)</option>
                    <option value="percent" @selected(old('discount_type') === 'percent')>Persen (%)</option>
                </select>
            </div>
            <div>
                <label for="discount_value" class="block font-semibold text-ink mb-1">Nilai (Rp / %)</label>
                <input id="discount_value" name="discount_value" type="number" min="1" value="{{ old('discount_value') }}" required placeholder="50000 atau 10" class="w-full rounded-lg border border-field-line bg-surface-raised p-2.5">
            </div>
            <div>
                <label for="quota" class="block font-semibold text-ink mb-1">Kuota</label>
                <input id="quota" name="quota" type="number" min="1" value="{{ old('quota', 10) }}" required class="w-full rounded-lg border border-field-line bg-surface-raised p-2.5">
            </div>
            <div>
                <label for="expires_at" class="block font-semibold text-ink mb-1">Berlaku Sampai</label>
                <input id="expires_at" name="expires_at" type="date" value="{{ old('expires_at') }}" class="w-full rounded-lg border border-field-line bg-surface-raised p-2.5">
            </div>
            <div class="sm:col-span-2 lg:col-span-5 flex justify-end">
                <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-5 py-2.5 font-bold text-ink">
                    Simpan Voucher
                </button>
            </div>
        </form>
    </div>

    {{-- Tabel Daftar Voucher --}}
    <div class="bg-surface rounded-xl border border-line shadow-sm overflow-hidden">
        <div class="p-5 border-b border-line">
            <h2 class="text-base font-bold text-ink">Daftar Voucher</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-surface-raised text-muted uppercase border-b border-line">
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Potongan</th>
                        <th class="px-4 py-3">Sisa Kuota</th>
                        <th class="px-4 py-3">Kadaluarsa</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($vouchers as $voucher)
                        <tr>
                            <td class="px-4 py-3 font-mono font-bold text-ink">{{ $voucher->code }}</td>
                            <td class="px-4 py-3 font-semibold text-ink">
                                {{ $voucher->discount_type === 'percent' ? $voucher->discount_value.'%' : 'Rp '.number_format($voucher->discount_value, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-ink">{{ $voucher->quota }}</td>
                            <td class="px-4 py-3 text-muted">{{ $voucher->expires_at ? $voucher->expires_at->format('d M Y') : 'Tanpa batas' }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-0.5 font-semibold {{ $voucher->is_active ? 'bg-success-surface text-success' : 'bg-danger-surface text-danger' }}">
                                    {{ $voucher->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                <form method="POST" action="{{ route('admin.vouchers.toggle', $voucher) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded border border-field-line bg-surface-raised px-2.5 py-1 font-semibold text-ink">
                                        {{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.vouchers.destroy', $voucher) }}" class="inline" onsubmit="return confirm('Hapus voucher {{ $voucher->code }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded border border-danger-line bg-danger-surface px-2.5 py-1 font-semibold text-danger">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-muted">Belum ada voucher.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection