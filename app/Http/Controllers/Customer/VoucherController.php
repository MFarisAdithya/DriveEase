<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Services\RentalScheduleService;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class VoucherController extends Controller
{
    /**
     * Hitung pratinjau potongan voucher untuk formulir pemesanan online pelanggan.
     */
    public function preview(
        Request $request,
        RentalScheduleService $scheduleService,
        VoucherService $voucherService
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'pickup_at' => ['required', 'date'],
            'total_days' => ['required', 'integer', 'min:1', 'max:'.RentalScheduleService::MAX_DAYS],
            'voucher_code' => ['required', 'string', 'max:40'],
        ], [
            'car_id.required' => 'Pilih kendaraan terlebih dahulu sebelum memakai voucher.',
            'voucher_code.required' => 'Masukkan kode voucher terlebih dahulu.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $car = Car::query()->findOrFail((int) $validated['car_id']);

        try {
            $pickupAt = $scheduleService->parsePickupAt((string) $validated['pickup_at']);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'pickup_at' => 'Format waktu pengambilan tidak valid.',
            ]);
        }

        $pricing = $scheduleService->calculatePricing($car, $pickupAt, (int) $validated['total_days']);
        $result = $voucherService->previewForBooking(
            (string) $validated['voucher_code'],
            $request->user(),
            $pricing['total_amount']
        );

        return response()->json([
            'valid' => true,
            'voucher_code' => $result['voucher']->code,
            'voucher_name' => $result['voucher']->name,
            'discount_summary' => $result['voucher']->discountSummary(),
            'subtotal_amount' => $result['subtotal_amount'],
            'discount_amount' => $result['discount_amount'],
            'total_amount' => $result['total_amount'],
        ]);
    }
}
