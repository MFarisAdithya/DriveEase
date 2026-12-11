@php
    $isEdit = isset($voucher);
    $currentType = old('discount_type', $isEdit ? $voucher->discount_type : \App\Models\Voucher::TYPE_FIXED);
    $currentStartsAt = old('starts_at', $isEdit && $voucher->starts_at ? $voucher->starts_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') : '');
    $currentExpiresAt = old('expires_at', $isEdit && $voucher->expires_at ? $voucher->expires_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') : '');
    $currentIsActive = old('is_active', $isEdit ? ($voucher->is_active ? '1' : '0') : '1');
@endphp

<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div>
        <label for="code" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Kode Voucher <span class="text-danger">*</span>
        </label>
        <input type="text"
               id="code"
               name="code"
               value="{{ old('code', $isEdit ? $voucher->code : '') }}"
               required
               minlength="3"
               maxlength="40"
               placeholder="Contoh: HEMAT50K atau AKHIRTAHUN15"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('code') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised font-mono text-sm uppercase focus:outline-none focus:ring-2">
        <p class="mt-1 text-[11px] text-muted">Otomatis diubah ke huruf kapital. Gunakan huruf, angka, tanda hubung (-), atau garis bawah (_).</p>
        @error('code')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="name" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Nama Promo <span class="text-danger">*</span>
        </label>
        <input type="text"
               id="name"
               name="name"
               value="{{ old('name', $isEdit ? $voucher->name : '') }}"
               required
               minlength="3"
               maxlength="120"
               placeholder="Contoh: Diskon Akhir Pekan 15%"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('name') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
        @error('name')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div>
        <label for="discount_type" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Jenis Potongan <span class="text-danger">*</span>
        </label>
        <select id="discount_type" name="discount_type" required class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('discount_type') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
            @foreach ($typeLabels as $code => $label)
                <option value="{{ $code }}" @selected($currentType === $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('discount_type')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="discount_value" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Nilai Potongan <span class="text-danger">*</span>
        </label>
        <input type="number"
               id="discount_value"
               name="discount_value"
               step="1"
               min="1"
               value="{{ old('discount_value', $isEdit ? (int) $voucher->discount_value : '') }}"
               required
               placeholder="50000 atau 15"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('discount_value') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        <p class="mt-1 text-[11px] text-muted">Isi nominal rupiah (untuk Rp) atau 1–99 (untuk %).</p>
        @error('discount_value')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="max_discount_amount" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Maks. Potongan (Khusus %)
        </label>
        <input type="number"
               id="max_discount_amount"
               name="max_discount_amount"
               step="1000"
               min="1"
               value="{{ old('max_discount_amount', $isEdit && $voucher->max_discount_amount !== null ? (int) $voucher->max_discount_amount : '') }}"
               placeholder="Contoh: 150000"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('max_discount_amount') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        <p class="mt-1 text-[11px] text-muted">Kosongkan bila tanpa batas atas potongan.</p>
        @error('max_discount_amount')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div>
        <label for="min_transaction_amount" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Minimal Sewa (Rp)
        </label>
        <input type="number"
               id="min_transaction_amount"
               name="min_transaction_amount"
               step="1000"
               min="0"
               value="{{ old('min_transaction_amount', $isEdit ? (int) $voucher->min_transaction_amount : 0) }}"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('min_transaction_amount') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        @error('min_transaction_amount')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="usage_limit" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Kuota Total (Opsional)
        </label>
        <input type="number"
               id="usage_limit"
               name="usage_limit"
               min="1"
               value="{{ old('usage_limit', $isEdit ? $voucher->usage_limit : '') }}"
               placeholder="Kosong = tanpa batas"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('usage_limit') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        @error('usage_limit')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="usage_limit_per_user" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Batas per Pelanggan <span class="text-danger">*</span>
        </label>
        <input type="number"
               id="usage_limit_per_user"
               name="usage_limit_per_user"
               min="1"
               max="100"
               required
               value="{{ old('usage_limit_per_user', $isEdit ? $voucher->usage_limit_per_user : 1) }}"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('usage_limit_per_user') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        @error('usage_limit_per_user')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div>
        <label for="starts_at" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Berlaku Mulai (WIB, Opsional)
        </label>
        <input type="datetime-local"
               id="starts_at"
               name="starts_at"
               value="{{ $currentStartsAt }}"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('starts_at') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        @error('starts_at')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="expires_at" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Berakhir Pada (WIB, Opsional)
        </label>
        <input type="datetime-local"
               id="expires_at"
               name="expires_at"
               value="{{ $currentExpiresAt }}"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('expires_at') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">
        @error('expires_at')
            <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div>
    <label for="description" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
        Keterangan / Syarat Singkat (Opsional)
    </label>
    <textarea id="description"
              name="description"
              rows="3"
              placeholder="Contoh: Berlaku untuk pemesanan minimal Rp 300.000."
              class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('description') ? 'border-danger-line' : 'border-field-line' }} bg-surface-raised text-sm">{{ old('description', $isEdit ? $voucher->description : '') }}</textarea>
    @error('description')
        <p class="mt-1 text-xs text-danger font-medium">{{ $message }}</p>
    @enderror
</div>

<label for="is_active" class="flex items-center gap-2.5 rounded-lg border border-line bg-surface-raised p-3.5 text-xs font-semibold text-ink cursor-pointer">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox"
           id="is_active"
           name="is_active"
           value="1"
           @checked((string) $currentIsActive === '1')
           class="rounded border-field-line">
    <span>Aktifkan voucher ini agar dapat digunakan saat pemesanan</span>
</label>
