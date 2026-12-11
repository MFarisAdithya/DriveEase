<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VoucherController extends Controller
{
    // Tampilkan daftar semua voucher (terbaru di atas)
    public function index(): View
    {
        $vouchers = Voucher::latest()->get();

        return view('admin.vouchers.index', compact('vouchers'));
    }

    // Simpan voucher baru dari form admin
    public function store(Request $request): RedirectResponse
    {
        // Ubah kode jadi HURUF BESAR dan hapus spasi sebelum divalidasi
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        $maxValue = $request->input('discount_type') === 'percent' ? 99 : 10000000;

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:30', 'unique:vouchers,code'],
            'discount_type' => ['required', 'in:fixed,percent'],
            'discount_value' => ['required', 'integer', 'min:1', 'max:'.$maxValue],
            'quota' => ['required', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
        ], [
            'code.unique' => 'Kode voucher sudah digunakan.',
            'discount_value.max' => 'Untuk tipe persen maksimal 99%.',
        ]);

        Voucher::create($validated + ['is_active' => true]);

        return back()->with('success', 'Voucher '.$validated['code'].' berhasil dibuat.');
    }

    // Aktifkan atau nonaktifkan voucher
    public function toggle(Voucher $voucher): RedirectResponse
    {
        $voucher->update(['is_active' => ! $voucher->is_active]);

        return back()->with('success', 'Status voucher '.$voucher->code.' berhasil diubah.');
    }

    // Hapus voucher
    public function destroy(Voucher $voucher): RedirectResponse
    {
        $code = $voucher->code;
        $voucher->delete();

        return back()->with('success', 'Voucher '.$code.' berhasil dihapus.');
    }
}