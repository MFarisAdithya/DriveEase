@extends('layouts.app')

@section('title', '419 - Sesi Halaman Kedaluwarsa | DriveEase')

@section('body')
<div class="min-h-screen flex items-center justify-center p-4 bg-canvas text-center">
    <div class="max-w-md w-full bg-surface rounded-2xl p-8 border border-line shadow-xl">
        <div class="w-16 h-16 rounded-full bg-warning-surface text-warning flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <h1 class="text-3xl font-extrabold text-ink mb-2">419</h1>
        <h2 class="text-base font-bold text-ink mb-2">Sesi Halaman Kedaluwarsa</h2>
        <p class="text-xs text-muted mb-6 leading-relaxed">
            Token keamanan formulir telah kedaluwarsa karena halaman terlalu lama tidak aktif. Silakan muat ulang halaman dan coba kirim kembali.
        </p>
        <div class="flex items-center justify-center gap-3">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="px-5 py-2.5 bg-action hover:bg-action-hover text-ink text-xs font-semibold rounded-lg shadow-sm transition-colors inline-block">
                Muat Ulang / Kembali
            </a>
        </div>
    </div>
</div>
@endsection
