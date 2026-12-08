@extends('layouts.app')

@section('title', '429 - Terlalu Banyak Permintaan | DriveEase')

@section('body')
<div class="min-h-screen flex items-center justify-center p-4 bg-canvas text-center">
    <div class="max-w-md w-full bg-surface rounded-2xl p-8 border border-line shadow-xl">
        <div class="w-16 h-16 rounded-full bg-warning-surface text-warning flex items-center justify-center mx-auto mb-4">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
            </svg>
        </div>
        <h1 class="text-3xl font-extrabold text-ink mb-2">429</h1>
        <h2 class="text-base font-bold text-ink mb-2">Terlalu Banyak Permintaan</h2>
        <p class="text-xs text-muted mb-6 leading-relaxed">
            Anda mengirim terlalu banyak permintaan dalam waktu singkat. Demi keamanan, silakan tunggu beberapa saat sebelum mencoba kembali.
        </p>
        <div>
            <a href="{{ route('home') }}" class="px-5 py-2.5 bg-action hover:bg-action-hover text-ink text-xs font-semibold rounded-lg shadow-sm transition-colors inline-block">
                Kembali ke Beranda
            </a>
        </div>
    </div>
</div>
@endsection
