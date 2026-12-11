@extends('layouts.admin')

@section('title', 'Buat Voucher Promo - DriveEase Admin')
@section('page_title', 'Buat Voucher Promo')

@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div>
        <a href="{{ route('admin.vouchers.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-ink transition-colors">
            &larr; Kembali ke Daftar Voucher
        </a>
    </div>

    <div class="bg-surface rounded-xl border border-line shadow-sm p-6 sm:p-8">
        <h2 class="text-base font-bold text-ink border-b border-line pb-4 mb-6">
            Formulir Tambah Voucher Promo
        </h2>

        <form action="{{ route('admin.vouchers.store') }}" method="POST" class="space-y-5">
            @csrf

            @include('admin.vouchers._form')

            <div class="pt-4 border-t border-line flex items-center justify-end gap-3">
                <a href="{{ route('admin.vouchers.index') }}" class="px-4 py-2.5 text-xs font-semibold text-ink hover:bg-surface-hover rounded-lg transition-colors">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-action hover:bg-action-hover text-ink text-xs font-bold rounded-lg shadow-sm transition-colors">
                    Simpan Voucher
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
