<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use App\Services\RentalExtensionService;
use App\Services\RentalReportService;
use App\Services\RentalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly RentalScheduleService $scheduleService,
        private readonly RentalExtensionService $extensionService,
        private readonly RentalReportService $reportService,
    ) {}

    /**
     * Tampilkan rekap arus kas berbasis tanggal aktual penerimaan dana & realisasi refund WIB (A-12).
     */
    public function index(Request $request): View
    {
        ['fromWib' => $fromWib, 'toWib' => $toWib, 'rentalStatus' => $rentalStatus, 'bookingChannel' => $bookingChannel] = $this->resolveReportFilters($request);

        $report = $this->reportService->buildPeriodReport($fromWib, $toWib, $rentalStatus, $bookingChannel);

        return view('admin.reports.index', [
            'rows' => $report['rows'],
            'pendingRefundItems' => $report['pending_refund_items'],
            'summary' => $report['summary'],
            'dateFrom' => $fromWib->toDateString(),
            'dateTo' => $toWib->toDateString(),
            'rentalStatus' => (string) ($rentalStatus ?? ''),
            'bookingChannel' => (string) ($bookingChannel ?? ''),
            'statusLabels' => [
                Rental::STATUS_PENDING => 'Menunggu Pembayaran',
                Rental::STATUS_CONFIRMED => 'Terkonfirmasi',
                Rental::STATUS_PICKED_UP => 'Sedang Berjalan',
                Rental::STATUS_RETURNED => 'Sudah Kembali',
                Rental::STATUS_COMPLETED => 'Selesai',
                Rental::STATUS_CANCELLED => 'Dibatalkan',
                Rental::STATUS_EXPIRED => 'Kedaluwarsa',
            ],
        ]);
    }

    /**
     * Unduh rekap arus kas periode terpilih dalam format CSV yang siap dibuka di Excel.
     */
    public function export(Request $request): StreamedResponse
    {
        ['fromWib' => $fromWib, 'toWib' => $toWib, 'rentalStatus' => $rentalStatus, 'bookingChannel' => $bookingChannel] = $this->resolveReportFilters($request);

        $report = $this->reportService->buildPeriodReport($fromWib, $toWib, $rentalStatus, $bookingChannel);
        $fileName = sprintf('laporan-arus-kas-%s-sd-%s.csv', $fromWib->toDateString(), $toWib->toDateString());

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // Tambahkan UTF-8 BOM agar karakter dan kolom terbaca rapi di Microsoft Excel.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Tanggal Kas (WIB)',
                'Kode Pesanan',
                'Pelanggan',
                'Unit Armada',
                'Kanal',
                'Jenis Arus Kas',
                'Status Transaksi',
                'Jadwal Sewa (WIB)',
                'Referensi',
                'Kas Masuk (Rp)',
                'Kas Keluar / Refund (Rp)',
            ]);

            foreach ($report['rows'] as $row) {
                $rental = $row['rental'];

                fputcsv($handle, [
                    $row['occurred_at']?->timezone(RentalScheduleService::TIMEZONE)->format('Y-m-d H:i') ?? '-',
                    $this->sanitizeCsvCell($rental?->rental_code ?? '-'),
                    $this->sanitizeCsvCell($rental?->user?->name ?? '-'),
                    $this->sanitizeCsvCell($rental?->car?->name ?? '-'),
                    $this->sanitizeCsvCell($rental?->channelLabel() ?? '-'),
                    $this->sanitizeCsvCell($row['category_label']),
                    $this->sanitizeCsvCell($rental?->rentalStatusLabel() ?? '-'),
                    $rental?->pickup_at?->timezone(RentalScheduleService::TIMEZONE)->format('Y-m-d H:i') ?? '-',
                    $this->sanitizeCsvCell($row['reference'] ?? '-'),
                    number_format((float) $row['inflow_amount'], 2, '.', ''),
                    number_format((float) $row['outflow_amount'], 2, '.', ''),
                ]);
            }

            $summary = $report['summary'];
            fputcsv($handle, []);
            fputcsv($handle, ['Ringkasan Periode', '', '', '', '', '', '', '', '', 'Nilai (Rp)', '']);
            fputcsv($handle, ['Penerimaan Kas Kotor', '', '', '', '', '', '', '', '', number_format((float) $summary['gross_receipts'], 2, '.', ''), '']);
            fputcsv($handle, ['Refund Terealisasi', '', '', '', '', '', '', '', '', '', number_format((float) $summary['processed_refunds'], 2, '.', '')]);
            fputcsv($handle, ['Penerimaan Bersih (Kas)', '', '', '', '', '', '', '', '', number_format((float) $summary['net_receipts'], 2, '.', ''), '']);
            fputcsv($handle, ['Kewajiban Refund Tertunda', '', '', '', '', '', '', '', '', '', number_format((float) $summary['pending_refunds_liability'], 2, '.', '')]);

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Validasi filter periode laporan & selaraskan hold kedaluwarsa sebelum membaca arus kas.
     *
     * @return array{fromWib: CarbonImmutable, toWib: CarbonImmutable, rentalStatus: string|null, bookingChannel: string|null}
     */
    private function resolveReportFilters(Request $request): array
    {
        $nowWib = CarbonImmutable::now(RentalScheduleService::TIMEZONE);
        $this->scheduleService->releaseExpiredHolds(null, $nowWib);
        $this->extensionService->releaseExpiredExtensions(null, $nowWib);

        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'rental_status' => ['nullable', 'in:pending,confirmed,picked_up,returned,completed,cancelled,expired'],
            'booking_channel' => ['nullable', 'in:online,walk_in'],
        ], [
            'date_to.after_or_equal' => 'Tanggal akhir laporan tidak boleh lebih awal dari tanggal mulai.',
        ]);

        // Jika admin belum memilih rentang tanggal, tampilkan laporan bulan berjalan di zona waktu WIB.
        $fromWib = isset($validated['date_from'])
            ? CarbonImmutable::parse((string) $validated['date_from'], RentalScheduleService::TIMEZONE)->startOfDay()
            : $nowWib->startOfMonth();

        $toWib = isset($validated['date_to'])
            ? CarbonImmutable::parse((string) $validated['date_to'], RentalScheduleService::TIMEZONE)->endOfDay()
            : $nowWib->endOfMonth();

        return [
            'fromWib' => $fromWib,
            'toWib' => $toWib,
            'rentalStatus' => $validated['rental_status'] ?? null,
            'bookingChannel' => $validated['booking_channel'] ?? null,
        ];
    }

    /**
     * Cegah CSV Formula Injection saat file dibuka di Excel/Spreadsheet.
     */
    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && $value !== '-' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
