@php
    $isEdit = isset($maintenance);
    $currentCarId = old('car_id', $isEdit ? $maintenance->car_id : ($selectedCarId ?? ''));
    $currentType = old('maintenance_type', $isEdit ? $maintenance->maintenance_type : \App\Models\CarMaintenance::TYPE_ROUTINE_SERVICE);
    $currentDate = old('maintenance_date', $isEdit ? $maintenance->maintenance_date?->format('Y-m-d') : now('Asia/Jakarta')->format('Y-m-d'));
    $currentStatus = old('status', $isEdit ? $maintenance->status : \App\Models\CarMaintenance::STATUS_SCHEDULED);
@endphp

<div class="rounded-xl border border-info-line bg-info-surface p-4 text-xs text-info">
    <strong class="block mb-0.5">Sinkronisasi Kesiapan Armada (S-05)</strong>
    <p>Memilih status <strong>Dalam Proses</strong> otomatis menahan unit pada status <strong>Perawatan</strong> dan memeriksa pesanan berikutnya yang terdampak. Saat status diubah ke <strong>Selesai</strong>, Anda dapat mencentang opsi di bawah untuk menyatakan unit layak sewa kembali.</p>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div>
        <label for="car_id" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Unit Kendaraan <span class="text-danger">*</span>
        </label>
        <select id="car_id" name="car_id" required class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('car_id') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
            <option value="">-- Pilih Kendaraan --</option>
            @foreach ($cars as $car)
                <option value="{{ $car->id }}" @selected((string) $currentCarId === (string) $car->id)>
                    {{ $car->name }} ({{ $car->plate_number }}) &mdash; {{ $car->statusLabel() }}
                </option>
            @endforeach
        </select>
        @error('car_id')
            <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="maintenance_type" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Jenis Perawatan <span class="text-danger">*</span>
        </label>
        <select id="maintenance_type" name="maintenance_type" required class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('maintenance_type') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
            @foreach ($typeLabels as $code => $label)
                <option value="{{ $code }}" @selected($currentType === $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('maintenance_type')
            <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div>
    <label for="title" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
        Judul Pekerjaan <span class="text-danger">*</span>
    </label>
    <input type="text"
           id="title"
           name="title"
           value="{{ old('title', $isEdit ? $maintenance->title : '') }}"
           required
           minlength="3"
           maxlength="150"
           placeholder="Contoh: Ganti oli mesin 40.000 km & cek kampas rem"
           class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('title') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
    @error('title')
        <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
    @enderror
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div>
        <label for="maintenance_date" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Tanggal Perawatan <span class="text-danger">*</span>
        </label>
        <input type="date"
               id="maintenance_date"
               name="maintenance_date"
               value="{{ $currentDate }}"
               required
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('maintenance_date') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
        @error('maintenance_date')
            <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="status" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Status Pengerjaan <span class="text-danger">*</span>
        </label>
        <select id="status" name="status" required class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('status') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
            @foreach ($statusLabels as $code => $label)
                <option value="{{ $code }}" @selected($currentStatus === $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')
            <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="odometer_km" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
            Odometer (km)
        </label>
        <input type="number"
               id="odometer_km"
               name="odometer_km"
               min="0"
               max="9999999"
               value="{{ old('odometer_km', $isEdit ? $maintenance->odometer_km : '') }}"
               placeholder="Contoh: 42500"
               class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('odometer_km') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
        @error('odometer_km')
            <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>

<div>
    <label for="workshop_name" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
        Nama Bengkel / Lokasi Pengerjaan (Opsional)
    </label>
    <input type="text"
           id="workshop_name"
           name="workshop_name"
           maxlength="120"
           value="{{ old('workshop_name', $isEdit ? $maintenance->workshop_name : '') }}"
           placeholder="Contoh: Bengkel Resmi Toyota / Garasi Internal"
           class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('workshop_name') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">
    @error('workshop_name')
        <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="description" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
        Rincian Keluhan / Pekerjaan <span class="text-danger">*</span>
    </label>
    <textarea id="description"
              name="description"
              rows="4"
              required
              minlength="5"
              maxlength="2000"
              placeholder="Jelaskan gejala, bagian yang diperiksa, atau tindakan servis yang diperlukan..."
              class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('description') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">{{ old('description', $isEdit ? $maintenance->description : '') }}</textarea>
    @error('description')
        <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="result_notes" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">
        Catatan Hasil Pengerjaan (Opsional)
    </label>
    <textarea id="result_notes"
              name="result_notes"
              rows="3"
              maxlength="2000"
              placeholder="Isi hasil pemeriksaan akhir atau komponen yang telah diganti setelah selesai..."
              class="w-full px-3.5 py-2.5 rounded-lg border {{ $errors->has('result_notes') ? 'border-danger-line focus:ring-danger-line' : 'border-field-line focus:border-focus focus:ring-focus' }} bg-surface-raised text-sm focus:outline-none focus:ring-2">{{ old('result_notes', $isEdit ? $maintenance->result_notes : '') }}</textarea>
    @error('result_notes')
        <p class="mt-1.5 text-xs text-danger font-medium">{{ $message }}</p>
    @enderror
</div>

<label for="mark_car_ready" class="flex items-start gap-2.5 rounded-lg border border-line bg-surface-raised p-3.5 text-xs text-ink cursor-pointer">
    <input type="checkbox"
           id="mark_car_ready"
           name="mark_car_ready"
           value="1"
           @checked(old('mark_car_ready') == '1')
           class="mt-0.5 rounded border-field-line">
    <span>
        <strong class="block">Nyatakan kendaraan layak &amp; siap sewa jika status dipilih Selesai</strong>
        <span class="text-muted">Otomatis mengembalikan status kesiapan unit ke Layak &amp; Siap Serah-Terima apabila tidak ada perawatan lain yang masih Dalam Proses.</span>
    </span>
</label>
