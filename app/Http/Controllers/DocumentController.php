<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\Rental;
use App\Models\RentalExtension;
use App\Models\RentalPayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    private function privateDiskName(): string
    {
        return (string) config('filesystems.private_disk', 'local');
    }

    /**
     * Securely serve customer identity document from private storage.
     */
    public function showIdentity(Request $request, User $user, string $type): StreamedResponse|BinaryFileResponse|Response
    {
        // Must be authenticated
        $currentUser = $request->user();
        if (! $currentUser) {
            abort(403, 'Akses ditolak.');
        }

        // Authorization: Admin can view any customer document, customer can only view their own
        $isOwner = $currentUser->id === $user->id;
        $isAdmin = $currentUser->isAdmin();

        if (! $isAdmin && ! $isOwner) {
            abort(403, 'Akses ditolak. Anda tidak berhak melihat dokumen ini.');
        }

        // Validate document type
        if (! in_array($type, ['ktp', 'sim'], true)) {
            abort(404, 'Tipe dokumen tidak valid.');
        }

        $imageField = $type === 'ktp' ? 'ktp_image' : 'sim_image';
        $path = $user->{$imageField};

        $disk = Storage::disk($this->privateDiskName());

        if ((! $path || ! $disk->exists($path)) && $isOwner && session("temp_{$type}_image")) {
            $path = session("temp_{$type}_image");
        }

        if (! $path || ! $disk->exists($path)) {
            abort(404, 'Dokumen identitas tidak ditemukan atau belum diunggah.');
        }

        return $this->streamPrivateFile($path);
    }

    /**
     * Securely serve a booking payment proof from private local storage (NFR-01).
     */
    public function showPaymentProof(Request $request, RentalPayment $payment): StreamedResponse|BinaryFileResponse|Response
    {
        $payment->loadMissing('rental');

        return $this->streamPrivateDocumentForOwnerOrAdmin(
            $request,
            (int) $payment->rental?->user_id,
            $payment->proof_path,
            'Bukti pembayaran tidak ditemukan.'
        );
    }

    /**
     * Securely serve an extension payment proof from private local storage (NFR-01).
     */
    public function showExtensionPaymentProof(Request $request, RentalExtension $extension): StreamedResponse|BinaryFileResponse|Response
    {
        $extension->loadMissing('rental');

        return $this->streamPrivateDocumentForOwnerOrAdmin(
            $request,
            (int) $extension->rental?->user_id,
            $extension->payment_proof,
            'Bukti pembayaran perpanjangan tidak ditemukan.'
        );
    }

    /**
     * Sajikan foto bukti pembayaran tagihan tambahan secara privat hanya untuk pemilik atau admin (NFR-01, C-10, A-09).
     */
    public function showAdditionalChargeProof(Request $request, Rental $rental): StreamedResponse|BinaryFileResponse|Response
    {
        return $this->streamPrivateDocumentForOwnerOrAdmin(
            $request,
            (int) $rental->user_id,
            $rental->additional_charge_proof,
            'Bukti pembayaran tagihan tambahan tidak ditemukan.'
        );
    }

    /**
     * Sajikan foto kondisi inspeksi awal/akhir secara privat untuk admin, staf operasional, atau pemilik transaksi (NFR-01, S-03, S-04).
     */
    public function showInspectionPhoto(Request $request, Inspection $inspection): StreamedResponse|BinaryFileResponse|Response
    {
        $inspection->loadMissing('rental');

        return $this->streamPrivateDocumentForOwnerOrStaffOrAdmin(
            $request,
            (int) $inspection->rental?->user_id,
            $inspection->condition_photo,
            'Foto kondisi inspeksi kendaraan tidak ditemukan.'
        );
    }

    /**
     * Sajikan bukti pendukung kerusakan kendaraan secara privat untuk admin, staf operasional, atau pemilik transaksi (NFR-01, A-09).
     */
    public function showDamageEvidence(Request $request, Rental $rental): StreamedResponse|BinaryFileResponse|Response
    {
        return $this->streamPrivateDocumentForOwnerOrStaffOrAdmin(
            $request,
            (int) $rental->user_id,
            $rental->damage_evidence_path,
            'Foto bukti kerusakan kendaraan tidak ditemukan.'
        );
    }

    /**
     * Enforce owner-or-admin authorization and stream a file with no-store cache headers.
     */
    private function streamPrivateDocumentForOwnerOrAdmin(
        Request $request,
        int $ownerUserId,
        ?string $path,
        string $missingMessage
    ): StreamedResponse|BinaryFileResponse|Response {
        $currentUser = $request->user();
        if (! $currentUser) {
            abort(403, 'Akses ditolak.');
        }

        // Hanya pemilik transaksi dan admin berwenang yang diizinkan membaca bukti pembayaran.
        // Staf lapangan maupun pelanggan lain langsung ditolak dengan HTTP 403.
        $isOwner = $currentUser->id === $ownerUserId;
        $isAdmin = $currentUser->isAdmin();

        if (! $isAdmin && ! $isOwner) {
            abort(403, 'Akses ditolak. Anda tidak berhak melihat dokumen pembayaran ini.');
        }

        if (! $path || ! Storage::disk($this->privateDiskName())->exists($path)) {
            abort(404, $missingMessage);
        }

        return $this->streamPrivateFile($path);
    }

    /**
     * Terapkan otorisasi foto fisik operasional untuk pemilik pesanan, staf lapangan, dan admin.
     */
    private function streamPrivateDocumentForOwnerOrStaffOrAdmin(
        Request $request,
        int $ownerUserId,
        ?string $path,
        string $missingMessage
    ): StreamedResponse|BinaryFileResponse|Response {
        $currentUser = $request->user();
        if (! $currentUser) {
            abort(403, 'Akses ditolak.');
        }

        $authorized = $currentUser->isAdmin()
            || $currentUser->isStaff()
            || $currentUser->id === $ownerUserId;

        if (! $authorized) {
            abort(403, 'Akses ditolak. Anda tidak berhak melihat dokumen inspeksi ini.');
        }

        if (! $path || ! Storage::disk($this->privateDiskName())->exists($path)) {
            abort(404, $missingMessage);
        }

        return $this->streamPrivateFile($path);
    }

    /**
     * Alirkan berkas privat dengan header no-store agar peramban tidak menyimpan salinan cache.
     */
    private function streamPrivateFile(string $path): StreamedResponse|BinaryFileResponse|Response
    {
        // Storage::disk() memilih driver disk privat sesuai konfigurasi ('local' atau 's3').
        // Method response() mengalirkan isi berkas langsung dari stream penyimpanan sehingga
        // tetap bekerja pada penyimpanan objek cloud (Supabase Storage S3) tanpa membutuhkan
        // path berkas lokal di server.
        $disk = Storage::disk($this->privateDiskName());
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

        $response = $disk->response($path, null, [
            'Content-Type' => $mimeType,
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }
}
