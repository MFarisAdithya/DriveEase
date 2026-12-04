<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\CarMaintenance;
use App\Models\Rental;
use App\Models\User;
use App\Services\RentalOperationService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    /**
     * Suntikkan layanan operasional armada melalui constructor property promotion PHP 8.
     */
    public function __construct(
        private readonly RentalOperationService $operationService,
    ) {}

    /**
     * Tampilkan daftar riwayat perawatan dan servis armada beserta filter serta ringkasan status.
     */
    public function index(Request $request): View
    {
        // Eager loading with() memuat relasi kendaraan, kategori, dan nama petugas sekaligus
        // dalam satu rangkaian query agar daftar tabel tidak mengalami masalah N+1 query.
        $query = CarMaintenance::query()->with([
            'car.carType',
            'recorder:id,name',
            'updater:id,name',
        ]);

        // SqlSearch::containsPattern() meng-escape karakter wildcard SQL LIKE (%, _, \)
        // sehingga pencarian yang mengandung simbol tersebut dicocokkan secara literal di PostgreSQL.
        if ($request->filled('search')) {
            $pattern = SqlSearch::containsPattern((string) $request->input('search'));
            $query->where(function ($builder) use ($pattern): void {
                $builder->where('title', 'ilike', $pattern)
                    ->orWhere('description', 'ilike', $pattern)
                    ->orWhere('workshop_name', 'ilike', $pattern)
                    ->orWhereHas('car', function ($carQuery) use ($pattern): void {
                        $carQuery->where('name', 'ilike', $pattern)
                            ->orWhere('plate_number', 'ilike', $pattern);
                    });
            });
        }

        // is_numeric() menjaga parameter query car_id tetap aman sebelum dikirim ke kolom integer PostgreSQL.
        if ($request->filled('car_id') && is_numeric($request->input('car_id'))) {
            $query->where('car_id', (int) $request->input('car_id'));
        }

        if ($request->filled('status') && array_key_exists((string) $request->input('status'), CarMaintenance::STATUS_LABELS)) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('maintenance_type') && array_key_exists((string) $request->input('maintenance_type'), CarMaintenance::TYPE_LABELS)) {
            $query->where('maintenance_type', (string) $request->input('maintenance_type'));
        }

        // Urutkan catatan terbaru berdasarkan tanggal perawatan lalu ID menurun, dan pertahankan query filter saat berpindah halaman.
        $maintenances = $query
            ->orderByDesc('maintenance_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        // Hitung ringkasan jumlah catatan per status dalam satu query agregat GROUP BY.
        $statusCounts = CarMaintenance::query()
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        $stats = [
            'total' => (int) $statusCounts->sum(),
            'scheduled' => (int) ($statusCounts[CarMaintenance::STATUS_SCHEDULED] ?? 0),
            'in_progress' => (int) ($statusCounts[CarMaintenance::STATUS_IN_PROGRESS] ?? 0),
            'completed' => (int) ($statusCounts[CarMaintenance::STATUS_COMPLETED] ?? 0),
        ];

        $cars = Car::activeInventory()->orderBy('name')->get();
        $typeLabels = CarMaintenance::TYPE_LABELS;
        $statusLabels = CarMaintenance::STATUS_LABELS;

        return view('staff.maintenances.index', compact(
            'maintenances',
            'cars',
            'stats',
            'typeLabels',
            'statusLabels'
        ));
    }

    /**
     * Tampilkan formulir penambahan catatan perawatan atau servis kendaraan baru.
     */
    public function create(Request $request): View
    {
        $cars = Car::activeInventory()->with('carType')->orderBy('name')->get();
        $selectedCarId = is_numeric($request->query('car_id')) ? (int) $request->query('car_id') : null;
        $typeLabels = CarMaintenance::TYPE_LABELS;
        $statusLabels = CarMaintenance::STATUS_LABELS;

        return view('staff.maintenances.create', compact(
            'cars',
            'selectedCarId',
            'typeLabels',
            'statusLabels'
        ));
    }

    /**
     * Simpan catatan perawatan kendaraan baru dan sinkronkan status kesiapan unit bila perlu.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateMaintenance($request);
        $actor = $request->user();
        $markCarReady = (bool) ($validated['mark_car_ready'] ?? false);
        unset($validated['mark_car_ready']);

        $holdWarning = null;

        // DB::transaction() memastikan penyimpanan log perawatan dan perubahan status kesiapan mobil
        // berjalan atomik; jika salah satu gagal, seluruh perubahan dibatalkan otomatis.
        DB::transaction(function () use ($validated, $actor, $markCarReady, &$holdWarning): void {
            // Ikuti urutan kunci global: Car -> Rental -> CarMaintenance agar bebas deadlock.
            $car = Car::query()->lockForUpdate()->findOrFail((int) $validated['car_id']);

            if ($car->isArchived()) {
                throw ValidationException::withMessages([
                    'car_id' => 'Kendaraan yang sudah diarsipkan tidak dapat menerima catatan perawatan baru.',
                ]);
            }

            $hasActiveTrip = Rental::query()
                ->where('car_id', $car->id)
                ->where('rental_status', Rental::STATUS_PICKED_UP)
                ->lockForUpdate()
                ->exists();

            if ($validated['status'] === CarMaintenance::STATUS_IN_PROGRESS && ($hasActiveTrip || $car->status === 'rented')) {
                throw ValidationException::withMessages([
                    'status' => 'Status Dalam Proses tidak dapat dipilih karena kendaraan masih digunakan penyewa. Gunakan status Dijadwalkan untuk rencana servis mendatang.',
                ]);
            }

            $maintenance = new CarMaintenance;
            $maintenance->fill($validated);
            $maintenance->completed_at = $validated['status'] === CarMaintenance::STATUS_COMPLETED
                ? now('Asia/Jakarta')
                : null;
            // Tetapkan recorded_by dan updated_by langsung dari pengguna sesi terautentikasi di server.
            $maintenance->recorded_by = $actor->id;
            $maintenance->updated_by = $actor->id;
            $maintenance->saveOrFail();

            $holdWarning = $this->syncVehicleReadiness($car, $maintenance, $actor, $hasActiveTrip, $markCarReady);
        });

        $message = 'Catatan perawatan "'.$validated['title'].'" berhasil ditambahkan.';
        if ($holdWarning !== null) {
            $message .= ' '.$holdWarning;
        }

        return redirect()->route('staff.maintenances.index')->with('success', $message);
    }

    /**
     * Tampilkan rincian lengkap satu catatan perawatan kendaraan.
     */
    public function show(CarMaintenance $maintenance): View
    {
        $maintenance->load(['car.carType', 'recorder:id,name', 'updater:id,name']);

        return view('staff.maintenances.show', compact('maintenance'));
    }

    /**
     * Tampilkan formulir pembaruan catatan perawatan kendaraan.
     */
    public function edit(CarMaintenance $maintenance): View
    {
        $maintenance->load('car.carType');
        $cars = Car::activeInventory()->with('carType')->orderBy('name')->get();

        // Jika unit terkait sudah diarsipkan setelah catatan dibuat, sertakan sementara
        // agar opsi kendaraan pada formulir edit tetap menampilkan unit aslinya.
        if ($maintenance->car !== null && ! $cars->contains('id', $maintenance->car_id)) {
            $cars = $cars->prepend($maintenance->car);
        }

        $typeLabels = CarMaintenance::TYPE_LABELS;
        $statusLabels = CarMaintenance::STATUS_LABELS;

        return view('staff.maintenances.edit', compact(
            'maintenance',
            'cars',
            'typeLabels',
            'statusLabels'
        ));
    }

    /**
     * Perbarui catatan perawatan kendaraan dan sinkronkan status kesiapan unit.
     */
    public function update(Request $request, CarMaintenance $maintenance): RedirectResponse
    {
        $validated = $this->validateMaintenance($request, $maintenance);
        $actor = $request->user();
        $markCarReady = (bool) ($validated['mark_car_ready'] ?? false);
        unset($validated['mark_car_ready']);

        $holdWarning = null;

        DB::transaction(function () use ($maintenance, $validated, $actor, $markCarReady, &$holdWarning): void {
            $targetCarId = (int) $validated['car_id'];
            $carIdsToLock = array_values(array_unique([$maintenance->car_id, $targetCarId]));
            sort($carIdsToLock);

            // Kunci seluruh baris Car terkait dalam urutan ID menaik sebelum mengunci CarMaintenance.
            $lockedCars = Car::query()
                ->whereIn('id', $carIdsToLock)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Car $targetCar */
            $targetCar = $lockedCars->get($targetCarId) ?? Car::query()->lockForUpdate()->findOrFail($targetCarId);
            $lockedMaintenance = CarMaintenance::query()->lockForUpdate()->findOrFail($maintenance->id);

            if ($targetCar->isArchived() && $targetCarId !== (int) $lockedMaintenance->car_id) {
                throw ValidationException::withMessages([
                    'car_id' => 'Catatan perawatan tidak dapat dipindahkan ke kendaraan yang sudah diarsipkan.',
                ]);
            }

            if ($targetCar->isArchived() && $validated['status'] === CarMaintenance::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'status' => 'Kendaraan arsip tidak dapat diubah ke status perawatan Dalam Proses.',
                ]);
            }

            $hasActiveTrip = Rental::query()
                ->where('car_id', $targetCar->id)
                ->where('rental_status', Rental::STATUS_PICKED_UP)
                ->lockForUpdate()
                ->exists();

            if ($validated['status'] === CarMaintenance::STATUS_IN_PROGRESS && ($hasActiveTrip || $targetCar->status === 'rented')) {
                throw ValidationException::withMessages([
                    'status' => 'Status Dalam Proses tidak dapat dipilih karena kendaraan masih digunakan penyewa.',
                ]);
            }

            $lockedMaintenance->fill($validated);
            // Pertahankan waktu selesai awal apabila catatan sudah berstatus selesai sebelumnya.
            $lockedMaintenance->completed_at = $validated['status'] === CarMaintenance::STATUS_COMPLETED
                ? ($lockedMaintenance->completed_at ?? now('Asia/Jakarta'))
                : null;
            // Catat pelaku pembaruan terakhir tanpa menimpa recorded_by asli.
            $lockedMaintenance->updated_by = $actor->id;
            $lockedMaintenance->saveOrFail();

            if (! $targetCar->isArchived()) {
                $holdWarning = $this->syncVehicleReadiness($targetCar, $lockedMaintenance, $actor, $hasActiveTrip, $markCarReady);
            }
        });

        $message = 'Catatan perawatan "'.$validated['title'].'" berhasil diperbarui.';
        if ($holdWarning !== null) {
            $message .= ' '.$holdWarning;
        }

        return redirect()->route('staff.maintenances.index')->with('success', $message);
    }

    /**
     * Hapus catatan perawatan kendaraan yang salah input atau dibatalkan.
     */
    public function destroy(CarMaintenance $maintenance): RedirectResponse
    {
        // Penghapusan hanya membuang log perawatan di car_maintenances tanpa otomatis
        // membuka status perawatan mobil agar keamanan serah-terima (S-05) tetap terjaga.
        $deletedTitle = DB::transaction(function () use ($maintenance): string {
            $lockedMaintenance = CarMaintenance::query()->lockForUpdate()->findOrFail($maintenance->id);
            $title = $lockedMaintenance->title;
            $lockedMaintenance->delete();

            return $title;
        });

        return redirect()->route('staff.maintenances.index')
            ->with('success', 'Catatan perawatan "'.$deletedTitle.'" berhasil dihapus.');
    }

    /**
     * Validasi input formulir tambah dan ubah catatan perawatan dengan pesan berbahasa Indonesia.
     *
     * @return array<string, mixed>
     */
    private function validateMaintenance(Request $request, ?CarMaintenance $maintenance = null): array
    {
        $carRule = Rule::exists('cars', 'id');
        if ($maintenance === null) {
            $carRule->whereNull('archived_at');
        }

        return $request->validate([
            'car_id' => ['required', 'integer', $carRule],
            'maintenance_type' => ['required', Rule::in(array_keys(CarMaintenance::TYPE_LABELS))],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:5', 'max:2000'],
            'maintenance_date' => ['required', 'date'],
            'status' => ['required', Rule::in(array_keys(CarMaintenance::STATUS_LABELS))],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'workshop_name' => ['nullable', 'string', 'max:120'],
            'result_notes' => ['nullable', 'string', 'max:2000'],
            'mark_car_ready' => ['nullable', 'boolean'],
        ], [
            'car_id.required' => 'Unit kendaraan wajib dipilih.',
            'car_id.exists' => 'Unit kendaraan yang dipilih tidak valid atau sudah diarsipkan.',
            'maintenance_type.required' => 'Jenis perawatan wajib dipilih.',
            'maintenance_type.in' => 'Jenis perawatan yang dipilih tidak valid.',
            'title.required' => 'Judul atau ringkasan pekerjaan wajib diisi.',
            'title.min' => 'Judul pekerjaan minimal 3 karakter.',
            'title.max' => 'Judul pekerjaan maksimal 150 karakter.',
            'description.required' => 'Rincian keluhan atau tindakan perawatan wajib diisi.',
            'description.min' => 'Rincian perawatan minimal 5 karakter.',
            'description.max' => 'Rincian perawatan maksimal 2000 karakter.',
            'maintenance_date.required' => 'Tanggal perawatan wajib diisi.',
            'maintenance_date.date' => 'Format tanggal perawatan tidak valid.',
            'status.required' => 'Status pengerjaan wajib dipilih.',
            'status.in' => 'Status pengerjaan tidak valid.',
            'odometer_km.integer' => 'Angka kilometer harus berupa bilangan bulat.',
            'odometer_km.min' => 'Angka kilometer tidak boleh bernilai negatif.',
            'odometer_km.max' => 'Angka kilometer melebihi batas maksimum.',
            'workshop_name.max' => 'Nama bengkel atau lokasi pengerjaan maksimal 120 karakter.',
            'result_notes.max' => 'Catatan hasil pengerjaan maksimal 2000 karakter.',
        ]);
    }

    /**
     * Sinkronkan status kesiapan fisik mobil berdasarkan status log perawatan yang disimpan.
     */
    private function syncVehicleReadiness(
        Car $car,
        CarMaintenance $maintenance,
        User $actor,
        bool $hasActiveTrip,
        bool $markCarReady
    ): ?string {
        // Ketika perawatan berstatus Dalam Proses, tahan unit dalam status perawatan
        // dan picu deteksi pesanan berikutnya yang terdampak (SYS-10, S-05).
        if ($maintenance->status === CarMaintenance::STATUS_IN_PROGRESS) {
            $reason = '['.$maintenance->typeLabel().'] '.$maintenance->title;
            $this->operationService->reportVehicleDamage($car, $actor, $reason);

            return null;
        }

        // Jika staf mencentang penandaan unit layak setelah perawatan selesai, pastikan
        // tidak ada perjalanan aktif maupun log perawatan lain yang masih Dalam Proses.
        if ($maintenance->status === CarMaintenance::STATUS_COMPLETED && $markCarReady && ! $hasActiveTrip) {
            $hasOtherInProgress = CarMaintenance::query()
                ->where('car_id', $car->id)
                ->where('id', '!=', $maintenance->id)
                ->where('status', CarMaintenance::STATUS_IN_PROGRESS)
                ->exists();

            if ($hasOtherInProgress) {
                return 'Unit masih ditahan pada status perawatan karena terdapat pekerjaan perawatan lain yang masih dalam proses.';
            }

            $notes = trim((string) ($maintenance->result_notes ?? '')) !== ''
                ? $maintenance->result_notes
                : 'Perawatan selesai: '.$maintenance->title;

            $this->operationService->markVehicleReady($car, $actor, $notes);
        }

        return null;
    }
}
