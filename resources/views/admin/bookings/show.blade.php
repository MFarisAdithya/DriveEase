@extends('layouts.admin')

@section('title', 'Detail Pemesanan ' . $rental->rental_code . ' - DriveEase Admin')
@section('page_title', 'Detail pemesanan')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.bookings.index') }}" class="text-xs font-semibold text-muted hover:text-ink">&larr; Kembali ke Daftar Pemesanan</a>
        <span class="font-mono text-xs font-bold px-3 py-1 rounded-full bg-surface border border-line text-ink">{{ $rental->rental_code }}</span>
    </div>

    @if ($errors->any())
        <ul role="alert" class="rounded-xl border border-danger-line bg-danger-surface p-4 text-xs text-danger space-y-1">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($rental->isAdminVerificationOverdue())
        <div role="alert" class="rounded-xl border border-warning-line bg-warning-surface p-4 text-xs text-warning">
            <strong>Peringatan SLA Verifikasi (&gt; 1 jam):</strong> Bukti transfer dikirim pada {{ $rental->payment_submitted_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB dan belum diverifikasi admin. Segera periksa agar jadwal pelanggan tidak tertunda.
        </div>
    @endif

    @if (in_array($rental->rental_status, [\App\Models\Rental::STATUS_PENDING, \App\Models\Rental::STATUS_CONFIRMED], true) && $rental->review_followup_at)
        <div role="alert" class="rounded-xl border border-warning-line bg-warning-surface p-4 text-xs text-warning">
            <h2 class="mb-1 text-sm font-bold">Tindak lanjut pemeriksaan</h2>
            Hubungi pelanggan segera untuk menyelesaikan pemeriksaan, menawarkan jadwal baru dengan persetujuan, atau membatalkan dengan refund penuh. Jangan gunakan status tidak hadir.
            <form method="POST" action="{{ route('admin.bookings.review-contact', $rental) }}" class="mt-3 grid gap-2 sm:grid-cols-2">
                @csrf
                <label>Waktu Kontak (WIB)
                    <input type="datetime-local" name="contacted_at" value="{{ old('contacted_at') }}" required class="block w-full rounded border border-field-line p-2">
                </label>
                <label>Metode Konfirmasi
                    <select name="confirmation_method" required class="block w-full rounded border border-field-line p-2">
                        <option value="in_person">Tatap muka</option>
                        <option value="phone">Telepon</option>
                        <option value="message">Pesan</option>
                    </select>
                </label>
                <label class="sm:col-span-2">Hasil Kontak atau Persetujuan
                    <textarea name="contact_notes" required maxlength="500" class="block w-full rounded border border-field-line p-2">{{ old('contact_notes') }}</textarea>
                </label>
                <div class="flex justify-end sm:col-span-2"><button class="rounded bg-action px-4 py-2 font-bold">Catat Kontak</button></div>
            </form>
        </div>
    @endif

    <div class="bg-surface rounded-xl border border-line shadow-sm p-4 sm:p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-line pb-4">
            <div>
                <h2 class="text-xl font-bold text-ink">{{ $rental->car?->name }} ({{ $rental->car?->plate_number }})</h2>
                <p class="text-xs text-muted mt-0.5">
                    Pelanggan: <strong>{{ $rental->user?->name }}</strong> ({{ $rental->user?->email ?? 'Tanpa akun login' }})
                    &middot; <a class="underline" href="{{ route('admin.verifications.show', $rental->user_id) }}">Identitas {{ $rental->hasVerifiedIdentity() ? 'terverifikasi' : 'belum terverifikasi' }}</a>
                    &middot; Kanal: <strong>{{ $rental->channelLabel() }}</strong>
                    @if ($rental->creator)
                        &middot; Dibuat oleh: {{ $rental->creator->name }}
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs font-semibold">
                <span class="px-3 py-1 rounded-full bg-surface-hover text-ink">{{ $rental->rentalStatusLabel() }}</span>
                <span class="px-3 py-1 rounded-full bg-warning-surface text-warning">{{ $rental->paymentStatusLabel() }}</span>
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-3 text-xs">
            <div class="rounded-lg bg-surface-raised p-3">
                <dt class="text-muted font-semibold">Pengambilan</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $rental->pickup_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd>
            </div>
            <div class="rounded-lg bg-surface-raised p-3">
                <dt class="text-muted font-semibold">Pengembalian</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $rental->return_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd>
            </div>
            <div class="col-span-2 rounded-lg bg-surface-raised p-3 lg:col-span-1">
                <dt class="text-muted font-semibold">Batas Pembayaran</dt>
                <dd class="mt-1 text-sm font-bold text-ink">{{ $rental->payment_deadline_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '-' }} WIB</dd>
            </div>
            <div class="col-span-2 rounded-lg border border-line bg-surface-raised p-3 lg:col-span-3">
                <dt class="text-muted font-semibold">Rekening Pembayaran</dt>
                <dd class="mt-1 text-sm font-bold text-ink">
                    @if ($rental->payment_account_number)
                        {{ $rental->payment_bank_name }} &middot; {{ $rental->payment_account_number }} ({{ $rental->payment_account_holder }})
                    @else
                        Belum ada rekening tercatat pada tagihan ini.
                    @endif
                </dd>
            </div>
        </dl>

        {{-- Setiap jumlah memiliki label sendiri agar urutannya tetap jelas
             saat nominal besar membungkus di layar kecil. --}}
        <dl aria-label="Ringkasan tagihan" class="grid grid-cols-3 gap-2 rounded-lg border border-line p-3 text-xs">
            <div>
                <dt class="text-muted">Total</dt>
                <dd class="mt-1 font-bold text-ink">Rp {{ number_format((float) $rental->total_amount, 0, ',', '.') }}</dd>
                @if ($rental->hasVoucherDiscount())
                    <dd class="mt-0.5 text-[11px] font-semibold text-success">
                        Subtotal Rp {{ number_format($rental->subtotalBeforeDiscount(), 0, ',', '.') }} &minus; {{ $rental->voucher_code }} (Rp {{ number_format((float) $rental->discount_amount, 0, ',', '.') }})
                    </dd>
                @endif
            </div>
            <div>
                <dt class="text-muted">Dibayar</dt>
                <dd class="mt-1 font-bold text-ink">Rp {{ number_format((float) $rental->paid_amount, 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="text-muted">Sisa tagihan</dt>
                <dd class="mt-1 font-bold text-danger">Rp {{ number_format($rental->remainingBalance(), 0, ',', '.') }}</dd>
            </div>
        </dl>

        @if ($rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN && $rental->canUploadPaymentProof())
            <form method="POST" action="{{ route('admin.bookings.payments.store', $rental) }}" enctype="multipart/form-data" class="rounded-xl border border-line bg-surface-raised p-5 space-y-3">
                @csrf
                <h3 class="text-sm font-bold text-ink">Unggah Bukti Transfer (Bantuan Walk-In)</h3>
                <label for="walk-in-payment-proof" class="block text-xs font-semibold text-ink">Bukti transfer (JPG, JPEG, PNG)</label>
                <input id="walk-in-payment-proof" name="payment_proof" type="file" accept=".jpg,.jpeg,.png" required class="block w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                <div class="flex justify-end">
                    <button type="submit" class="min-h-10 rounded-lg bg-action px-4 py-2 text-sm font-bold text-ink hover:bg-action-hover">Simpan Bukti Transfer</button>
                </div>
            </form>
        @endif

        @if ($rental->payments->isNotEmpty())
            <div class="space-y-4">
                <h3 class="text-sm font-bold text-ink">Verifikasi Pembayaran</h3>
                @foreach ($rental->payments as $payment)
                    <div class="rounded-xl border border-line bg-surface-raised p-5 space-y-4 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <span class="font-bold text-ink">{{ $payment->statusLabel() }}</span>
                                <span class="text-muted"> &middot; Dikirim {{ $payment->submitted_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
                                <p class="mt-1">Tagihan tercatat: <strong>Rp {{ number_format((float) $payment->claimed_amount, 0, ',', '.') }}</strong></p>
                                @if ($payment->verified_by)
                                    <p class="text-muted">
                                        Diverifikasi oleh {{ $payment->verifier?->name }} pada {{ $payment->verified_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB (Rp {{ number_format((float) $payment->verified_amount, 0, ',', '.') }})
                                        @if ($payment->received_at)
                                            &middot; Dana diterima: <strong class="text-ink">{{ $payment->received_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</strong>
                                        @endif
                                    </p>
                                @endif
                                @if ($payment->rejection_reason)
                                    <p class="text-danger">Alasan penolakan: {{ $payment->rejection_reason }}</p>
                                @endif
                            </div>
                            <a href="{{ route('documents.payment.show', $payment) }}" target="_blank" class="rounded-lg border border-field-line bg-surface px-3 py-1.5 font-semibold text-link hover:underline">
                                Buka Bukti Transfer
                            </a>
                        </div>

                        @if ($payment->isPendingApproval())
                            <div class="grid items-start gap-3 border-t border-line pt-3 md:grid-cols-2">
                                <form method="POST" action="{{ route('admin.payments.approve', $payment) }}" class="space-y-2 rounded-lg border border-success-line bg-success-surface/50 p-4">
                                    @csrf
                                    @method('PATCH')
                                    <label for="verified_amount_{{ $payment->id }}" class="block font-bold text-success">{{ in_array($rental->rental_status, ['cancelled', 'expired'], true) ? 'Rekonsiliasi Dana Diterima (Rp)' : 'Setujui Pembayaran Lunas (Rp)' }}</label>
                                    <input id="verified_amount_{{ $payment->id }}" name="verified_amount" type="number" min="1" value="{{ (int) $rental->remainingBalance() }}" required class="w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                                    <label for="received_at_{{ $payment->id }}" class="block font-semibold text-ink">Tanggal Dana Diterima (WIB)</label>
                                    <input id="received_at_{{ $payment->id }}" name="received_at" type="datetime-local" required class="w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                                    <div class="flex justify-end">
                                        <button type="submit" class="rounded-lg bg-success-action px-4 py-2 font-bold text-white">Catat Dana Masuk</button>
                                    </div>
                                </form>

                                <details class="rounded-xl border border-line bg-surface-raised" @if ($errors->hasAny(['rejection_reason', 'received_amount', 'received_at'])) open @endif>
                                    <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-danger">Tolak bukti atau catat dana sebagian</summary>
                                    <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="space-y-2 p-4">
                                        @csrf
                                        @method('PATCH')
                                        <label for="rejection_reason_{{ $payment->id }}" class="block font-bold text-danger">Tolak Bukti Pembayaran (Alasan Wajib)</label>
                                        <input id="rejection_reason_{{ $payment->id }}" name="rejection_reason" required minlength="5" placeholder="Contoh: Nominal transfer kurang atau foto buram" class="w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                                        <label for="received_amount_{{ $payment->id }}" class="block font-semibold text-ink">Nominal Masuk Sebagian (Opsional, 0 jika ditolak penuh)</label>
                                        <input id="received_amount_{{ $payment->id }}" name="received_amount" type="number" min="0" value="0" class="w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                                        <label for="reject_received_at_{{ $payment->id }}" class="block font-semibold text-ink">Tanggal Dana Sebagian Diterima (WIB, wajib bila &gt; 0)</label>
                                        <input id="reject_received_at_{{ $payment->id }}" name="received_at" type="datetime-local" class="w-full rounded-lg border border-field-line bg-surface p-2 text-xs">
                                        <div class="flex justify-end">
                                            <button type="submit" class="rounded-lg bg-danger-action px-4 py-2 font-bold text-white">Tolak Bukti Pembayaran</button>
                                        </div>
                                    </form>
                                </details>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if ($rental->cancellation_reason)
            <div class="rounded-lg border border-danger-line bg-danger-surface p-3 text-xs text-danger">
                <strong>Alasan Pembatalan / Kedaluwarsa:</strong> {{ $rental->cancellation_reason }}
            </div>
        @endif

        @if ($rental->cancellation_requested_at || $rental->refund_status !== \App\Models\Rental::REFUND_NONE || $rental->refund_amount > 0)
            <div class="rounded-xl border border-line bg-surface-raised p-5 space-y-3 text-xs">
                <h3 class="text-sm font-bold text-ink">Pengelolaan Pembatalan &amp; Refund</h3>
                @if ($rental->cancellation_requested_at)
                    <p class="text-warning font-semibold">Pelanggan mengajukan pembatalan pada {{ $rental->cancellation_requested_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB: "{{ $rental->cancellation_request_reason }}"</p>
                @endif
                <p>Status Refund: <strong>{{ $rental->refundStatusLabel() }}</strong> ({{ $rental->refund_percentage }}%) &middot; Total Hak Refund: <strong>Rp {{ number_format((float) $rental->refund_amount, 0, ',', '.') }}</strong> &middot; Sudah Ditransfer: <strong>Rp {{ number_format((float) $rental->refund_realized_amount, 0, ',', '.') }}</strong></p>
                @if ($rental->refund_transferred_at)
                    <p>Direalisasikan pada {{ $rental->refund_transferred_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB &middot; Referensi: <strong class="font-mono">{{ $rental->refund_reference }}</strong></p>
                @endif

                @if ($rental->refund_status === \App\Models\Rental::REFUND_PENDING && $rental->payment_status !== \App\Models\Rental::PAYMENT_PENDING_APPROVAL)
                    <form method="POST" action="{{ route('admin.bookings.refund', $rental) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 pt-3 border-t border-line items-end">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label for="transfer_amount" class="block font-semibold mb-1">Nominal Transfer (Rp)</label>
                            <input id="transfer_amount" name="transfer_amount" type="number" step="0.01" min="1" value="{{ number_format($rental->pendingRefundBalance(), 2, '.', '') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <div>
                            <label for="transferred_at" class="block font-semibold mb-1">Tanggal Transfer (WIB)</label>
                            <input id="transferred_at" name="transferred_at" type="datetime-local" value="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <div>
                            <label for="refund_reference" class="block font-semibold mb-1">Nomor Referensi</label>
                            <input id="refund_reference" name="refund_reference" required placeholder="TRX-REF-001" class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <button type="submit" class="justify-self-end rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">Catat Transfer Refund</button>
                    </form>
                @endif
            </div>
        @endif

        {{-- Opsi sekunder tetap memakai percabangan dan route lama. Summary menunda
             tampilan form hingga dipilih; atribut open membantu admin kembali ke form yang gagal. --}}
        @if ((! $rental->canBeCancelledUnpaid() || $rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN) && in_array($rental->rental_status, [\App\Models\Rental::STATUS_PENDING, \App\Models\Rental::STATUS_CONFIRMED], true))
            <details class="rounded-xl border border-line bg-surface-raised" @if ($rental->cancellation_requested_at || $errors->any()) open @endif>
                <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-danger">Batalkan Pesanan &amp; Tetapkan Refund</summary>
                <form method="POST" action="{{ route('admin.bookings.cancel-with-refund', $rental) }}" class="p-5 space-y-3 text-xs">
                    @csrf
                    @method('PATCH')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="cancellation_type" class="block font-semibold text-ink mb-1">Kategori Pembatalan</label>
                            <select id="cancellation_type" name="cancellation_type" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                <option value="customer_request">Permintaan Pelanggan (Kebijakan Bertingkat)</option>
                                <option value="rental_fault">Kesalahan / Kendala Rental (100%)</option>
                                <option value="no_show">Pelanggan Tidak Hadir &ge; 1 Jam (0%)</option>
                            </select>
                        </div>
                        <div>
                            <label for="admin_cancel_reason" class="block font-semibold text-ink mb-1">Alasan Pembatalan</label>
                            <input id="admin_cancel_reason" name="cancellation_reason" required minlength="5" placeholder="Alasan pembatalan resmi" class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                    </div>
                    @if ($rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN && $rental->cancellation_requested_at === null)
                        <p class="text-muted">Isi konfirmasi berikut untuk kategori Permintaan Pelanggan.</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @include('admin.bookings.confirmation-fields', ['confirmationRequired' => false])
                        </div>
                    @endif
                    <label class="inline-flex items-center gap-2 text-ink">
                        <input type="checkbox" name="contact_attempted" value="1" class="rounded border-field-line">
                        <span>Admin telah mencoba menghubungi pelanggan (wajib sebelum menetapkan tidak hadir / no-show)</span>
                    </label>
                    <div class="flex justify-end">
                        <button type="submit" class="rounded-lg bg-danger-action px-4 py-2 font-bold text-white">Proses Pembatalan &amp; Refund</button>
                    </div>
                </form>
            </details>
        @endif

        @php
            $adminHasOpenChange = $rental->changeRequests->contains(
                fn ($cr) => in_array($cr->status, [\App\Models\RentalChangeRequest::STATUS_PENDING_ADMIN, \App\Models\RentalChangeRequest::STATUS_PENDING_CUSTOMER], true)
            );
        @endphp

        @if ($rental->changeRequests->isNotEmpty() || in_array($rental->rental_status, [\App\Models\Rental::STATUS_PENDING, \App\Models\Rental::STATUS_CONFIRMED], true))
            <div class="space-y-4 border-t border-line pt-4">
                <h3 class="text-sm font-bold text-ink">Perubahan Jadwal &amp; Penggantian Unit</h3>

                @foreach ($rental->changeRequests as $changeRequest)
                    <div class="rounded-xl border border-line bg-surface-raised p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-ink">{{ $changeRequest->typeLabel() }} ({{ $changeRequest->initiated_by_role === 'admin' ? 'Usulan Admin' : 'Permohonan Pelanggan' }})</span>
                            <span class="rounded-full bg-surface border border-line px-2.5 py-0.5 font-semibold text-ink">{{ $changeRequest->statusLabel() }}</span>
                        </div>
                        <p class="text-muted">
                            Jadwal usulan: <strong class="text-ink">{{ $changeRequest->proposed_pickup_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</strong>
                            s.d. <strong class="text-ink">{{ $changeRequest->proposed_return_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</strong>
                            ({{ $changeRequest->proposed_total_days }} hari)
                            @if ($changeRequest->proposedCar)
                                &middot; Unit: <strong class="text-ink">{{ $changeRequest->proposedCar->name }} ({{ $changeRequest->proposedCar->plate_number }})</strong>
                            @endif
                        </p>
                        <p class="text-muted">
                            Total tagihan usulan: <strong class="text-ink">Rp {{ number_format((float) $changeRequest->proposed_total_amount, 0, ',', '.') }}</strong>
                            @if ($changeRequest->waive_price_difference)
                                <span class="font-semibold text-info">(Selisih biaya 0 / ditanggung rental)</span>
                            @endif
                        </p>
                        <p>Alasan: {{ $changeRequest->reason }}</p>
                        @if ($changeRequest->response_notes)
                            <p class="text-muted">Catatan keputusan: {{ $changeRequest->response_notes }}</p>
                        @endif

                        @if ($changeRequest->status === \App\Models\RentalChangeRequest::STATUS_PENDING_ADMIN)
                            <div class="pt-2 flex flex-col sm:flex-row gap-3">
                                <form method="POST" action="{{ route('admin.change-requests.respond', $changeRequest) }}" class="flex min-w-0 flex-1 flex-wrap justify-end gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="reject">
                                    <input aria-label="Alasan penolakan perubahan" name="response_notes" required placeholder="Alasan penolakan perubahan" class="min-w-0 flex-1 basis-40 rounded-lg border border-field-line bg-surface p-2">
                                    <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-4 py-2 font-bold text-danger shrink-0">
                                        Tolak Perubahan
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.change-requests.respond', $changeRequest) }}" class="flex shrink-0 justify-end">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="approve">
                                    <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">
                                        Setujui Perubahan
                                    </button>
                                </form>
                            </div>
                        @elseif ($rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN && $changeRequest->status === \App\Models\RentalChangeRequest::STATUS_PENDING_CUSTOMER)
                            <form method="POST" action="{{ route('admin.change-requests.walk-in-response', $changeRequest) }}" class="grid gap-2 border-t border-line pt-3 sm:grid-cols-2">
                                @csrf
                                @method('PATCH')
                                @include('admin.bookings.confirmation-fields')
                                <label>Jawaban penyewa
                                    <select name="decision" required class="mt-1 block w-full rounded border border-field-line p-2">
                                        <option value="">Pilih jawaban</option>
                                        <option value="approve">Setuju</option>
                                        <option value="reject">Menolak</option>
                                    </select>
                                </label>
                                <label>Catatan jawaban (wajib jika menolak)
                                    <input name="response_notes" maxlength="500" class="mt-1 block w-full rounded border border-field-line p-2">
                                </label>
                                <div class="flex justify-end sm:col-span-2"><button class="rounded-lg bg-action px-4 py-2 font-bold">Catat Jawaban Penyewa</button></div>
                            </form>
                        @endif
                    </div>
                @endforeach

                @if (in_array($rental->rental_status, [\App\Models\Rental::STATUS_PENDING, \App\Models\Rental::STATUS_CONFIRMED], true) && ! $adminHasOpenChange)
                    <details class="rounded-xl border border-line bg-surface-raised" @if ($rental->review_followup_at || $errors->any()) open @endif>
                        <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-ink">Usulkan perubahan jadwal atau kendaraan</summary>
                        <form method="POST" action="{{ route('admin.bookings.change-requests.propose', $rental) }}" class="p-4 space-y-3 text-xs">
                            @csrf
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="admin_request_type" class="block font-semibold text-ink mb-1">Jenis Penyesuaian</label>
                                    <select id="admin_request_type" name="request_type" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                        <option value="car_replacement">Penggantian Kendaraan</option>
                                        <option value="reschedule">Penjadwalan Ulang</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="proposed_car_id" class="block font-semibold text-ink mb-1">Kendaraan Pengganti</label>
                                    <select id="proposed_car_id" name="proposed_car_id" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                        @foreach ($availableReplacementCars as $carOption)
                                            <option value="{{ $carOption->id }}" @selected($carOption->id === $rental->car_id)>
                                                {{ $carOption->name }} ({{ $carOption->plate_number }}) &mdash; Rp {{ number_format((float) $carOption->price_per_day, 0, ',', '.') }}/hari
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="admin_proposed_pickup_at" class="block font-semibold text-ink mb-1">Waktu Ambil Usulan (WIB)</label>
                                    <input id="admin_proposed_pickup_at" name="proposed_pickup_at" type="datetime-local" value="{{ $rental->pickup_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                </div>
                                <div>
                                    <label for="admin_proposed_total_days" class="block font-semibold text-ink mb-1">Jumlah Hari Usulan</label>
                                    <input id="admin_proposed_total_days" name="proposed_total_days" type="number" min="1" max="365" value="{{ $rental->total_days }}" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                </div>
                            </div>
                            <div>
                                <label for="admin_change_reason" class="block font-semibold text-ink mb-1">Alasan Resmi Penyesuaian</label>
                                <input id="admin_change_reason" name="reason" required placeholder="Contoh: Unit sebelumnya terlambat kembali / perlu penggantian setara" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <label class="inline-flex items-center gap-2 text-ink">
                                <input type="checkbox" name="waive_price_difference" value="1" class="rounded border-field-line">
                                <span>Bebaskan selisih biaya (biaya tambahan 0 untuk pesanan terdampak kendala rental)</span>
                            </label>
                            <div class="flex justify-end">
                                <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">
                                    {{ $rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN ? 'Simpan Usulan untuk Dikonfirmasi' : 'Kirim Usulan ke Pelanggan' }}
                                </button>
                            </div>
                        </form>
                    </details>
                @endif
            </div>
        @endif

        @if ($rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN
            && in_array($rental->rental_status, [\App\Models\Rental::STATUS_CONFIRMED, \App\Models\Rental::STATUS_PICKED_UP], true)
            && ! $rental->extensions->contains(fn ($item) => in_array($item->status, ['pending_approval', 'awaiting_payment', 'payment_submitted'], true)))
            <details class="rounded-xl border border-line bg-surface-raised" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-ink">Catat Permohonan Perpanjangan Walk-in</summary>
                <form method="POST" action="{{ route('admin.bookings.walk-in-extensions.store', $rental) }}" class="p-4 text-xs space-y-3">
                    @csrf
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label>Tambahan hari
                            <input type="number" name="additional_days" min="1" max="30" required class="mt-1 block w-full rounded border border-field-line p-2">
                        </label>
                        <label>Catatan permohonan
                            <input name="notes" maxlength="500" class="mt-1 block w-full rounded border border-field-line p-2">
                        </label>
                        @include('admin.bookings.confirmation-fields')
                    </div>
                    <div class="flex justify-end"><button class="rounded-lg bg-action px-4 py-2 font-bold">Simpan Permohonan</button></div>
                </form>
            </details>
        @endif

        @if ($rental->extensions->isNotEmpty())
            <div class="space-y-4 border-t border-line pt-4">
                <h3 class="text-sm font-bold text-ink">Pengajuan Perpanjangan Sewa</h3>
                @foreach ($rental->extensions as $extension)
                    <div class="rounded-xl border border-line bg-surface-raised p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-ink">+{{ $extension->additional_days }} Hari &middot; Biaya Tambahan Rp {{ number_format((float) $extension->additional_amount, 0, ',', '.') }}</span>
                            <span class="rounded-full bg-surface border border-line px-2.5 py-0.5 font-semibold text-ink">{{ $extension->statusLabel() }}</span>
                        </div>
                        <p class="text-muted">
                            Kembali awal: {{ $extension->previous_return_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                            &rarr; Target kembali baru: <strong class="text-ink">{{ $extension->proposed_return_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</strong>
                        </p>
                        @if ($extension->notes)
                            <p>Catatan: {{ $extension->notes }}</p>
                        @endif
                        @if ($extension->payment_proof)
                            <p>
                                <a href="{{ route('documents.extension-payment.show', $extension) }}" target="_blank" class="font-semibold text-link hover:underline">
                                    Buka Bukti Pembayaran Perpanjangan (Privat)
                                </a>
                            </p>
                        @endif

                        @if ($extension->status === \App\Models\RentalExtension::STATUS_PENDING_APPROVAL)
                            <div class="pt-2 flex flex-col sm:flex-row gap-3">
                                <form method="POST" action="{{ route('admin.extensions.reject', $extension) }}" class="flex min-w-0 flex-1 flex-wrap justify-end gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <input aria-label="Alasan penolakan perpanjangan" name="rejection_reason" required placeholder="Alasan penolakan perpanjangan" class="min-w-0 flex-1 basis-40 rounded-lg border border-field-line bg-surface p-2">
                                    <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-4 py-2 font-bold text-danger shrink-0">
                                        Tolak Perpanjangan
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.extensions.approve', $extension) }}" class="flex shrink-0 justify-end">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">
                                        Setujui Perpanjangan (Tunggu Bayar)
                                    </button>
                                </form>
                            </div>
                        @elseif ($rental->booking_channel === \App\Models\Rental::CHANNEL_WALK_IN && $extension->status === \App\Models\RentalExtension::STATUS_AWAITING_PAYMENT)
                            <form method="POST" action="{{ route('admin.extensions.walk-in-payment.store', $extension) }}" enctype="multipart/form-data" class="space-y-2 border-t border-line pt-3">
                                @csrf
                                <p>Rekening {{ $extension->payment_bank_name }} {{ $extension->payment_account_number }} ({{ $extension->payment_account_holder }})</p>
                                <p>Batas unggah {{ $extension->payment_deadline_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB.</p>
                                <label>Bukti pembayaran perpanjangan (JPG/JPEG/PNG/PDF, maks 5 MB)
                                    <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.pdf" required class="mt-1 block w-full rounded border border-field-line p-2">
                                </label>
                                <div class="flex justify-end"><button class="rounded-lg bg-action px-4 py-2 font-bold">Unggah Bukti Walk-in</button></div>
                            </form>
                            <form method="POST" action="{{ route('admin.extensions.payment.reject', $extension) }}" class="grid gap-2 border-t border-line pt-3 sm:grid-cols-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="cancel_extension" value="1">
                                <label class="sm:col-span-2">Alasan pembatalan perpanjangan
                                    <input name="rejection_reason" required maxlength="500" class="mt-1 block w-full rounded border border-field-line p-2">
                                </label>
                                <label>Nominal diterima (Rp, jika ada)
                                    <input type="number" name="received_amount" min="0" step="0.01" class="mt-1 block w-full rounded border border-field-line p-2">
                                </label>
                                <label>Tanggal dana diterima (WIB, jika ada)
                                    <input type="datetime-local" name="received_at" class="mt-1 block w-full rounded border border-field-line p-2">
                                </label>
                                <div class="flex justify-end sm:col-span-2"><button class="rounded border border-danger-line px-4 py-2 font-bold text-danger">Batalkan Perpanjangan</button></div>
                            </form>
                        @elseif ($extension->status === \App\Models\RentalExtension::STATUS_PAYMENT_SUBMITTED)
                            <div class="pt-2 space-y-3 border-t border-line">
                                <p class="text-muted">
                                    Dana terverifikasi masuk perpanjangan: <strong class="text-ink">Rp {{ number_format((float) $extension->paid_amount, 0, ',', '.') }}</strong>
                                    &middot; Sisa tagihan: <strong class="text-ink">Rp {{ number_format($extension->remainingExtensionBalance(), 0, ',', '.') }}</strong>
                                </p>
                                <form method="POST" action="{{ route('admin.extensions.payment.approve', $extension) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-2 items-end">
                                    @csrf
                                    @method('PATCH')
                                    <div>
                                        <label for="ext_verified_amount_{{ $extension->id }}" class="block font-semibold text-ink mb-1">Nominal Aktual Diterima (Rp)</label>
                                        <input id="ext_verified_amount_{{ $extension->id }}" name="verified_amount" type="number" step="0.01" min="1" value="{{ number_format($extension->remainingExtensionBalance(), 2, '.', '') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                                    </div>
                                    <div>
                                        <label for="ext_received_at_{{ $extension->id }}" class="block font-semibold text-ink mb-1">Tanggal Dana Diterima (WIB)</label>
                                        <input id="ext_received_at_{{ $extension->id }}" name="received_at" type="datetime-local" value="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                                    </div>
                                    <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink shrink-0">
                                        Verifikasi Lunas &amp; Aktifkan Jadwal Baru
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.extensions.payment.reject', $extension) }}" class="space-y-2 border-t border-line pt-2">
                                    @csrf
                                    @method('PATCH')
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <div>
                                            <label for="ext_reject_reason_{{ $extension->id }}" class="block font-semibold text-ink mb-1">Alasan Penolakan / Batal</label>
                                            <input id="ext_reject_reason_{{ $extension->id }}" name="rejection_reason" required placeholder="Alasan penolakan / pembatalan perpanjangan" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                        </div>
                                        <div>
                                            <label for="ext_reject_received_{{ $extension->id }}" class="block font-semibold text-ink mb-1">Dana Masuk (Opsional, Rp)</label>
                                            <input id="ext_reject_received_{{ $extension->id }}" name="received_amount" type="number" step="0.01" min="0" placeholder="0" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                        </div>
                                        <div>
                                            <label for="ext_reject_received_at_{{ $extension->id }}" class="block font-semibold text-ink mb-1">Tanggal Dana Masuk (WIB, wajib bila &gt; 0)</label>
                                            <input id="ext_reject_received_at_{{ $extension->id }}" name="received_at" type="datetime-local" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <label class="inline-flex items-center gap-2 text-ink">
                                            <input type="checkbox" name="cancel_extension" value="1" class="rounded border-field-line">
                                            <span>Batalkan perpanjangan (jadwal bentrok/batal) &amp; tetapkan refund 100% atas dana masuk</span>
                                        </label>
                                        <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-4 py-2 font-bold text-danger shrink-0">
                                            Tolak / Batalkan Pembayaran Perpanjangan
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @elseif (in_array($extension->status, [\App\Models\RentalExtension::STATUS_REJECTED, \App\Models\RentalExtension::STATUS_EXPIRED, \App\Models\RentalExtension::STATUS_COMPLETED], true) && $extension->refund_status === \App\Models\RentalExtension::REFUND_PENDING)
                            <form method="POST" action="{{ route('admin.extensions.refund', $extension) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 pt-3 border-t border-line items-end">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label for="ext_refund_amount_{{ $extension->id }}" class="block font-semibold mb-1">Nominal Refund Perpanjangan</label>
                                    <input id="ext_refund_amount_{{ $extension->id }}" name="transfer_amount" type="number" step="0.01" min="1" value="{{ number_format((float) $extension->refund_amount, 2, '.', '') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                                </div>
                                <div>
                                    <label for="ext_refund_at_{{ $extension->id }}" class="block font-semibold mb-1">Tanggal Transfer (WIB)</label>
                                    <input id="ext_refund_at_{{ $extension->id }}" name="transferred_at" type="datetime-local" value="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                                </div>
                                <div>
                                    <label for="ext_refund_ref_{{ $extension->id }}" class="block font-semibold mb-1">Nomor Referensi</label>
                                    <input id="ext_refund_ref_{{ $extension->id }}" name="refund_reference" required placeholder="REF-EXT-001" class="w-full rounded-lg border border-field-line bg-surface p-2">
                                </div>
                                <button type="submit" class="justify-self-end rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">Catat Transfer Refund</button>
                            </form>
                        @endif
                        @if ($extension->refund_status === \App\Models\RentalExtension::REFUND_PROCESSED)
                            <p class="text-ink">
                                Refund Perpanjangan Selesai: <strong>Rp {{ number_format((float) $extension->refund_amount, 0, ',', '.') }}</strong>
                                pada {{ $extension->refund_transferred_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                (Ref: <strong class="font-mono">{{ $extension->refund_reference }}</strong>)
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if (($impactedNextBookings ?? collect())->isNotEmpty())
            <div role="alert" class="rounded-xl border border-danger-line bg-danger-surface p-4 text-xs text-danger space-y-1">
                <strong class="block">Peringatan Dampak pada Pesanan Berikutnya (SYS-10)</strong>
                @foreach ($impactedNextBookings as $impact)
                    <p><strong class="font-mono">{{ $impact['rental']->rental_code }}</strong> &mdash; {{ $impact['reason'] }}</p>
                @endforeach
            </div>
        @endif

        @if ($rental->inspections->isNotEmpty())
            <div class="space-y-3 border-t border-line pt-4">
                <h3 class="text-sm font-bold text-ink">Hasil Inspeksi Pengambilan &amp; Pengembalian</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    @foreach ($rental->inspections as $inspection)
                        <div class="rounded-xl border border-line bg-surface-raised p-4 space-y-1.5">
                            <p class="font-bold text-ink">{{ $inspection->typeLabel() }}</p>
                            <p class="text-muted">Pemeriksa: <strong class="text-ink">{{ $inspection->inspector?->name }}</strong> &middot; {{ $inspection->inspected_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</p>
                            <p>Kilometer: <strong>{{ number_format($inspection->odometer_km, 0, ',', '.') }} km</strong> &middot; BBM: <strong>{{ $inspection->fuelLevelLabel() }}</strong></p>
                            <p class="text-muted">{{ $inspection->condition_notes }}</p>
                            @if ($inspection->has_damage && $inspection->damage_description)
                                <p class="text-danger"><strong>Kerusakan:</strong> {{ $inspection->damage_description }}</p>
                            @endif
                            @if ($inspection->penalty_fee > 0)
                                <p class="text-warning"><strong>Denda Keterlambatan:</strong> Rp {{ number_format((float) $inspection->penalty_fee, 0, ',', '.') }}</p>
                            @endif
                            @if ($inspection->condition_photo)
                                <p><a href="{{ route('documents.inspection-photo.show', $inspection) }}" target="_blank" class="font-semibold text-link hover:underline">Buka Foto Kondisi (Privat)</a></p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (in_array($rental->rental_status, [\App\Models\Rental::STATUS_RETURNED, \App\Models\Rental::STATUS_COMPLETED], true))
            <div class="space-y-4 border-t border-line pt-4">
                <h3 class="text-sm font-bold text-ink">Biaya Tambahan &amp; Penyelesaian Transaksi</h3>

                <div class="rounded-xl border border-line bg-surface-raised p-4 text-xs space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-ink">Total Tagihan Tambahan: Rp {{ number_format((float) $rental->additional_charges_total, 0, ',', '.') }}</span>
                        <span class="rounded-full bg-surface border border-line px-2.5 py-0.5 font-semibold text-ink">{{ $rental->additionalChargeStatusLabel() }}</span>
                    </div>
                    <p class="text-muted">
                        Denda telat ({{ $rental->late_minutes }} menit): <strong class="text-ink">Rp {{ number_format((float) $rental->late_fee_amount, 0, ',', '.') }}</strong>
                        &middot; BBM: <strong class="text-ink">Rp {{ number_format((float) $rental->fuel_fee_amount, 0, ',', '.') }}</strong>
                        &middot; Kerusakan: <strong class="text-ink">Rp {{ number_format((float) $rental->damage_fee_amount, 0, ',', '.') }}</strong>
                    </p>
                    <p class="text-muted">
                        Sudah dibayar: <strong class="text-ink">Rp {{ number_format((float) $rental->additional_charge_paid_amount, 0, ',', '.') }}</strong>
                        &middot; Sisa tagihan tambahan: <strong class="text-ink">Rp {{ number_format($rental->remainingAdditionalChargeBalance(), 0, ',', '.') }}</strong>
                    </p>
                    @if ($rental->fuel_fee_reason)
                        <p>Alasan BBM: {{ $rental->fuel_fee_reason }}</p>
                    @endif
                    @if ($rental->damage_fee_reason)
                        <p>Alasan Kerusakan: {{ $rental->damage_fee_reason }}</p>
                    @endif
                    @if ($rental->damage_evidence_path)
                        <p><a href="{{ route('documents.damage-evidence.show', $rental) }}" target="_blank" class="font-semibold text-link hover:underline">Buka Bukti Kerusakan (Privat)</a></p>
                    @endif
                    @if ($rental->additional_charge_proof)
                        <p><a href="{{ route('documents.additional-charge-proof.show', $rental) }}" target="_blank" class="font-semibold text-link hover:underline">Buka Bukti Bayar Tagihan Tambahan (Privat)</a></p>
                    @endif
                    @if ($rental->additional_charge_payment_reference)
                        <p class="text-ink">Referensi Pelunasan Tambahan: <strong class="font-mono">{{ $rental->additional_charge_payment_reference }}</strong></p>
                    @endif
                    @if ($rental->additional_charge_rejection_reason)
                        <p class="text-danger">Alasan penolakan bukti terakhir: {{ $rental->additional_charge_rejection_reason }}</p>
                    @endif
                    @if ($rental->completed_at)
                        <p class="text-success font-semibold">Transaksi ditutup selesai pada {{ $rental->completed_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB.</p>
                    @endif
                </div>

                @if ($rental->rental_status === \App\Models\Rental::STATUS_RETURNED && ! in_array($rental->additional_charge_status, [\App\Models\Rental::ADDITIONAL_CHARGE_PAID, \App\Models\Rental::ADDITIONAL_CHARGE_PENDING_APPROVAL], true))
                    <form method="POST" action="{{ route('admin.bookings.additional-charges.assess', $rental) }}" enctype="multipart/form-data" class="rounded-xl border border-line bg-surface-raised p-4 space-y-3 text-xs">
                        @csrf
                        <h4 class="font-bold text-ink">Tetapkan / Konfirmasi Biaya Tambahan Pascapengembalian (A-09)</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="fuel_fee_amount" class="block font-semibold text-ink mb-1">Biaya Kekurangan BBM (Rp)</label>
                                <input id="fuel_fee_amount" name="fuel_fee_amount" type="number" min="0" step="1000" required value="{{ old('fuel_fee_amount', (int) $rental->fuel_fee_amount) }}" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="fuel_fee_reason" class="block font-semibold text-ink mb-1">Alasan Biaya BBM</label>
                                <input id="fuel_fee_reason" name="fuel_fee_reason" value="{{ old('fuel_fee_reason', $rental->fuel_fee_reason) }}" placeholder="Wajib jika biaya BBM > 0" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="damage_fee_amount" class="block font-semibold text-ink mb-1">Biaya Kerusakan (Rp)</label>
                                <input id="damage_fee_amount" name="damage_fee_amount" type="number" min="0" step="1000" required value="{{ old('damage_fee_amount', (int) $rental->damage_fee_amount) }}" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="damage_fee_reason" class="block font-semibold text-ink mb-1">Alasan Biaya Kerusakan</label>
                                <input id="damage_fee_reason" name="damage_fee_reason" value="{{ old('damage_fee_reason', $rental->damage_fee_reason) }}" placeholder="Wajib jika biaya kerusakan > 0" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                        </div>
                        <div>
                            <label for="damage_evidence" class="block font-semibold text-ink mb-1">Foto Bukti Kerusakan Tambahan (Opsional jika foto inspeksi akhir sudah ada)</label>
                            <input id="damage_evidence" name="damage_evidence" type="file" accept=".jpg,.jpeg,.png" class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">
                            Simpan Pemeriksaan Biaya Tambahan
                        </button>
                    </form>
                @endif

                @if ($rental->rental_status === \App\Models\Rental::STATUS_RETURNED && in_array($rental->additional_charge_status, [\App\Models\Rental::ADDITIONAL_CHARGE_UNPAID, \App\Models\Rental::ADDITIONAL_CHARGE_REJECTED], true))
                    <form method="POST" action="{{ route('admin.bookings.additional-charges.proof', $rental) }}" enctype="multipart/form-data" class="rounded-xl border border-line bg-surface-raised p-4 flex flex-col sm:flex-row items-stretch sm:items-end gap-3 text-xs">
                        @csrf
                        <div class="flex-1">
                            <label for="admin_add_charge_proof" class="block font-semibold text-ink mb-1">Unggah Bukti Bayar Tagihan Tambahan (Walk-In / Dibantu Admin)</label>
                            <input id="admin_add_charge_proof" name="additional_charge_proof" type="file" required accept=".jpg,.jpeg,.png" class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <button type="submit" class="rounded-lg border border-line bg-surface px-4 py-2 font-bold text-ink shrink-0">Kirim Bukti Tambahan</button>
                    </form>
                @endif

                @if ($rental->rental_status === \App\Models\Rental::STATUS_RETURNED && $rental->additional_charge_status === \App\Models\Rental::ADDITIONAL_CHARGE_PENDING_APPROVAL)
                    <div class="rounded-xl border border-line bg-surface-raised p-4 space-y-3 text-xs">
                        <form method="POST" action="{{ route('admin.bookings.additional-charges.approve', $rental) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="add_verified_amount" class="block font-semibold mb-1">Nominal Diterima (Rp)</label>
                                <input id="add_verified_amount" name="verified_amount" type="number" step="0.01" min="1" value="{{ number_format($rental->remainingAdditionalChargeBalance(), 2, '.', '') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="add_payment_ref" class="block font-semibold mb-1">Referensi Pembayaran</label>
                                <input id="add_payment_ref" name="payment_reference" required placeholder="TRF-ADD-001" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="add_received_at" class="block font-semibold mb-1">Tanggal Dana Diterima (WIB)</label>
                                <input id="add_received_at" name="received_at" type="datetime-local" value="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <button type="submit" class="rounded-lg bg-action hover:bg-action-hover px-4 py-2 font-bold text-ink">Verifikasi Pelunasan Tambahan</button>
                        </form>
                        <form method="POST" action="{{ route('admin.bookings.additional-charges.reject', $rental) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end border-t border-line pt-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="add_reject_reason" class="block font-semibold mb-1">Alasan Penolakan</label>
                                <input id="add_reject_reason" name="rejection_reason" required minlength="5" placeholder="Nominal transfer kurang atau bukti buram" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="add_received_amount" class="block font-semibold mb-1">Dana Masuk Parsial (Opsional)</label>
                                <input id="add_received_amount" name="received_amount" type="number" step="0.01" min="0" placeholder="0" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <div>
                                <label for="add_reject_received_at" class="block font-semibold mb-1">Tanggal Dana Masuk (WIB, wajib bila &gt; 0)</label>
                                <input id="add_reject_received_at" name="received_at" type="datetime-local" class="w-full rounded-lg border border-field-line bg-surface p-2">
                            </div>
                            <button type="submit" class="rounded-lg border border-danger-line bg-danger-surface px-4 py-2 font-bold text-danger">Tolak Bukti Tambahan</button>
                        </form>
                    </div>
                @endif

                @if ($rental->rental_status === \App\Models\Rental::STATUS_RETURNED)
                    <form method="POST" action="{{ route('admin.bookings.complete', $rental) }}" class="rounded-xl border border-line bg-surface-raised p-4 flex flex-col sm:flex-row items-stretch sm:items-end gap-3 text-xs">
                        @csrf
                        @method('PATCH')
                        <div class="flex-1">
                            <label for="completion_notes" class="block font-semibold text-ink mb-1">Catatan Penyelesaian Transaksi</label>
                            <input id="completion_notes" name="completion_notes" placeholder="Catatan penutupan transaksi (status kesiapan mobil tetap dicatat terpisah)" class="w-full rounded-lg border border-field-line bg-surface p-2">
                        </div>
                        <button type="submit" class="shrink-0 self-end rounded-lg bg-action px-5 py-2 font-bold text-ink hover:bg-action-hover">
                            Tutup &amp; Selesaikan Transaksi
                        </button>
                    </form>
                @endif
            </div>
        @endif

        @if ($rental->cashFlows->isNotEmpty())
            <div class="space-y-3 border-t border-line pt-4">
                <h3 class="text-sm font-bold text-ink">Buku Arus Kas Transaksi (Berbasis Kas WIB)</h3>
                <div role="region" aria-label="Buku arus kas transaksi" tabindex="0" class="overflow-x-auto rounded-xl border border-line">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-surface-raised text-[11px] font-semibold text-muted uppercase tracking-wider border-b border-line">
                                <th scope="col" class="py-2.5 px-4">Tanggal Kas (WIB)</th>
                                <th scope="col" class="py-2.5 px-4">Kategori</th>
                                <th scope="col" class="py-2.5 px-4">Arah</th>
                                <th scope="col" class="py-2.5 px-4">Referensi</th>
                                <th scope="col" class="py-2.5 px-4 text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rental->cashFlows as $flow)
                                <tr>
                                    <td class="py-2.5 px-4 whitespace-nowrap font-semibold text-ink">{{ $flow->occurred_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</td>
                                    <td class="py-2.5 px-4 text-ink">{{ $flow->categoryLabel() }}</td>
                                    <td class="py-2.5 px-4 text-muted">{{ $flow->directionLabel() }}</td>
                                    <td class="py-2.5 px-4 font-mono text-muted">{{ $flow->reference ?? '-' }}</td>
                                    <td class="py-2.5 px-4 text-right font-bold {{ $flow->direction === \App\Models\RentalCashFlow::DIRECTION_INFLOW ? 'text-success' : 'text-danger' }}">
                                        {{ $flow->direction === \App\Models\RentalCashFlow::DIRECTION_INFLOW ? '+' : '-' }}Rp {{ number_format((float) $flow->amount, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif


        @if ($rental->canBeCancelledUnpaid() && $rental->booking_channel !== \App\Models\Rental::CHANNEL_WALK_IN)
            <details class="rounded-xl border border-line bg-surface-raised" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-danger">Batalkan pesanan belum dibayar</summary>
                <form method="POST" action="{{ route('admin.bookings.cancel', $rental) }}" class="p-4 flex flex-col sm:flex-row items-stretch sm:items-end justify-end gap-3">
                    @csrf
                    @method('PATCH')
                    <div class="flex-1">
                        <label for="cancellation_reason" class="block text-xs font-semibold text-ink mb-1">Alasan Pembatalan (Opsional)</label>
                        <input id="cancellation_reason" name="cancellation_reason" class="w-full rounded-lg border border-field-line bg-surface-raised p-2 text-xs" placeholder="Contoh: Pelanggan membatalkan pesanan sebelum transfer">
                    </div>
                    <button type="submit" class="self-end rounded-lg border border-danger-line bg-danger-surface px-4 py-2 text-xs font-bold text-danger">
                        Batalkan Pesanan
                    </button>
                </form>
            </details>
        @endif
        @if ($rental->histories->isNotEmpty())
            {{-- Controller sudah memuat histori dan relasi actor. Array ini
                 memberi nama pada tindakan yang biasa dicatat saat membantu walk-in.
                 Hanya metode dan waktu konfirmasi yang dibaca dari metadata. --}}
            @php
                $historyLabels = [
                    'booking_created' => 'Pemesanan dibuat',
                    'identity_approved' => 'Identitas disetujui',
                    'identity_rejected' => 'Identitas ditolak',
                    'identity_resubmitted' => 'Dokumen identitas diperbarui',
                    'admin_review_followup' => 'Pemeriksaan perlu ditindaklanjuti',
                    'admin_review_contact' => 'Kontak pelanggan dicatat',
                    'payment_proof_submitted' => 'Bukti pembayaran diunggah',
                    'payment_approved' => 'Pembayaran disetujui',
                    'payment_rejected' => 'Bukti pembayaran ditolak',
                    'payment_reconciled' => 'Dana masuk direkonsiliasi',
                    'change_requested' => 'Perubahan diminta',
                    'change_proposed_by_admin' => 'Perubahan diusulkan admin',
                    'change_rejected' => 'Perubahan ditolak',
                    'change_approved' => 'Perubahan disetujui',
                    'cancellation_requested' => 'Pembatalan diminta',
                    'booking_cancelled_with_refund' => 'Pemesanan dibatalkan dengan refund',
                    'booking_cancelled_unpaid' => 'Pemesanan belum dibayar dibatalkan',
                    'booking_identity_cancelled' => 'Pemesanan dibatalkan karena identitas',
                    'booking_expired' => 'Pemesanan kedaluwarsa',
                    'refund_realized' => 'Transfer refund dicatat',
                    'extension_requested' => 'Perpanjangan diminta',
                    'extension_approved' => 'Perpanjangan disetujui',
                    'extension_rejected' => 'Perpanjangan ditolak',
                    'extension_payment_submitted' => 'Bukti bayar perpanjangan diunggah',
                    'extension_activated' => 'Perpanjangan aktif',
                    'extension_cancelled_with_refund' => 'Perpanjangan dibatalkan dengan refund',
                    'extension_payment_rejected' => 'Bukti bayar perpanjangan ditolak',
                    'extension_expired' => 'Perpanjangan kedaluwarsa',
                    'extension_expired_on_return' => 'Perpanjangan berakhir saat unit dikembalikan',
                    'extension_refund_realized' => 'Transfer refund perpanjangan dicatat',
                    'vehicle_picked_up' => 'Kendaraan diserahkan',
                    'vehicle_returned' => 'Kendaraan dikembalikan',
                    'next_booking_impacted' => 'Jadwal pemesanan terdampak',
                    'additional_charges_assessed' => 'Biaya tambahan ditetapkan',
                    'additional_charge_proof_submitted' => 'Bukti bayar biaya tambahan diunggah',
                    'additional_charge_paid' => 'Biaya tambahan lunas',
                    'additional_charge_rejected' => 'Bukti bayar biaya tambahan ditolak',
                    'rental_completed' => 'Transaksi selesai',
                ];
                $confirmationLabels = ['in_person' => 'Tatap muka', 'phone' => 'Telepon', 'message' => 'Pesan'];
            @endphp
            <details class="rounded-xl border border-line bg-surface-raised">
                <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold text-ink">Histori transaksi ({{ $rental->histories->count() }})</summary>
                <ol class="divide-y divide-line border-t border-line">
                    @foreach ($rental->histories as $entry)
                        @php
                            $confirmationMethod = $confirmationLabels[$entry->metadata['confirmation_method'] ?? ''] ?? null;
                            $confirmationTime = $entry->metadata['confirmed_at'] ?? $entry->metadata['contacted_at'] ?? $entry->metadata['terms_accepted_at'] ?? null;
                        @endphp
                        <li class="space-y-1 px-4 py-3 text-sm">
                            <p class="font-semibold text-ink">{{ $historyLabels[$entry->action] ?? \Illuminate\Support\Str::headline($entry->action) }}</p>
                            <p class="text-xs text-muted">{{ $entry->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB &middot; {{ $entry->actor?->name ?? 'Sistem' }}</p>
                            @if ($entry->reason)
                                <p class="wrap-anywhere text-muted">{{ $entry->reason }}</p>
                            @endif
                            @if ($confirmationMethod)
                                <p class="text-xs text-muted">
                                    Metode konfirmasi {{ $confirmationMethod }}
                                    @if ($confirmationTime)
                                        &middot; {{ \Illuminate\Support\Carbon::parse($confirmationTime)->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                    @endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    </div>
</div>
@endsection
