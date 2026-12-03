<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class IdentityDocuments
{
    public function diskName(): string
    {
        // config('filesystems.private_disk') membaca nama disk privat aktif ('local' atau 's3').
        return (string) config('filesystems.private_disk', 'local');
    }

    public function exists(?string $path): bool
    {
        return $path && Storage::disk($this->diskName())->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path) {
            try {
                if (! Storage::disk($this->diskName())->delete($path)) {
                    report(new RuntimeException('Gagal membersihkan berkas identitas.'));
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $numbers
     * @param  array<string, UploadedFile|null>  $files  Foto langsung dari formulir admin.
     */
    public function submit(User $user, array $numbers, ?User $admin = null, array $files = []): void
    {
        $created = [];
        try {
            DB::transaction(function () use ($user, $numbers, $admin, $files, &$created): void {
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($locked->isVerified()) {
                    throw new RuntimeException('Identitas sudah disetujui.');
                }
                app(RentalIdentityService::class)->recordSubmission(
                    $locked, $admin ?? $locked, CarbonImmutable::now(RentalScheduleService::TIMEZONE)
                );
                $old = [];
                foreach (['ktp', 'sim'] as $type) {
                    $temporary = session("temp_{$type}_image");
                    $field = "{$type}_image";
                    if (($file = $files[$field] ?? null) !== null) {
                        // Unggahan admin langsung ke disk privat, terpisah dari
                        // berkas sementara pada sesi portal pelanggan.
                        $destination = $file->store('identities', $this->diskName());
                        if ($destination === false) {
                            throw new RuntimeException('Gagal menyimpan dokumen identitas.');
                        }
                        $created[] = $destination;
                        $old[] = $locked->{$field};
                        $locked->{$field} = $destination;
                    } elseif ($admin === null && $this->exists($temporary)) {
                        $destination = 'identities/'.Str::uuid().'.'.pathinfo($temporary, PATHINFO_EXTENSION);
                        $created[] = $destination;
                        if (! $this->copyTemporaryFile($temporary, $destination) || ! $this->exists($destination)) {
                            throw new RuntimeException('Gagal menyimpan dokumen identitas.');
                        }
                        $old[] = $locked->{$field};
                        $locked->{$field} = $destination;
                    }
                    if (! $this->exists($locked->{$field})) {
                        throw new RuntimeException('Dokumen identitas tidak tersedia.');
                    }
                }
                $locked->fill([
                    'ktp_number' => $numbers['ktp_number'] ?? $locked->ktp_number,
                    'sim_number' => $numbers['sim_number'] ?? $locked->sim_number, 'verification_status' => 'pending',
                    'rejection_reason' => null, 'verified_at' => null, 'verified_by' => null,
                ])->saveOrFail();
                DB::afterCommit(function () use ($old): void {
                    foreach ($old as $path) {
                        $this->delete($path);
                    }
                });
            });
        } catch (Throwable $exception) {
            foreach ($created as $path) {
                $this->delete($path);
            }
            throw $exception;
        }
        if ($admin !== null) {
            return;
        }

        foreach (['ktp', 'sim'] as $type) {
            $this->delete(session("temp_{$type}_image"));
            session()->forget(["temp_{$type}_image", "temp_{$type}_image_name"]);
        }
    }

    /**
     * Salin berkas unggahan sementara ke lokasi permanen menggunakan stream agar
     * kompatibel dengan driver S3 seperti Supabase Storage tanpa panggilan GetObjectAcl.
     */
    private function copyTemporaryFile(string $temporary, string $destination): bool
    {
        // Storage::disk() mengambil adapter disk privat aktif ('local' atau 's3').
        // readStream() membuka aliran baca berkas sementara dari disk privat tanpa
        // memuat seluruh isi berkas ke memori dan tanpa membaca metadata ACL objek.
        $disk = Storage::disk($this->diskName());
        $stream = $disk->readStream($temporary);

        // Jika stream gagal dibuka (tidak berupa resource), hentikan proses salin
        // dan kembalikan false agar transaksi database melakukan rollback dengan aman.
        if (! is_resource($stream)) {
            return false;
        }

        // Blok try/finally menjamin resource stream selalu ditutup meskipun writeStream()
        // gagal atau melempar exception, sehingga tidak terjadi kebocoran file descriptor.
        try {
            return (bool) $disk->writeStream($destination, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
