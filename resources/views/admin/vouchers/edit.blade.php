@extends('layouts.admin')

@section('title', 'Ubah Voucher Promo - DriveEase Admin')
@section('page_title', 'Ubah Voucher Promo')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <a href="{{ route('admin.vouchers.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-ink transition-colors">
            &larr; Kembali ke Daftar Voucher
        </a>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm p-6 sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-4 mb-6">
            <div>
                <h2 class="text-base font-bold text-ink">Ubah Voucher <span class="font-mono">{{ $voucher->code }}</span></h2>
                <p class="text-xs text-muted mt-0.5">Telah digunakan {{ $voucher->used_count }} kali.</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $voucher->availabilityBadgeClasses() }}">
                {{ $voucher->availabilityLabel() }}
            </span>
        </div>

        <form action="{{ route('admin.vouchers.update', $voucher) }}" method="POST" class="space-y-5">
            @csrf
            @method('PUT')

            @include('admin.vouchers._form')

            <div class="pt-4 border-t border-line flex items-center justify-end gap-3">
                <a href="{{ route('admin.vouchers.show', $voucher) }}" class="px-4 py-2.5 text-xs font-semibold text-ink hover:bg-surface-hover rounded-lg transition-colors">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-action hover:bg-action-hover text-ink text-xs font-bold rounded-lg shadow-sm transition-colors">
                    Perbarui Voucher
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
