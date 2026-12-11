const idrFormatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

document.querySelectorAll('[data-voucher-box]').forEach((box) => {
    const form = box.closest('form');
    if (!form) return;

    const input = box.querySelector('[data-voucher-input]');
    const applyButton = box.querySelector('[data-voucher-apply]');
    const feedback = box.querySelector('[data-voucher-feedback]');
    const previewUrl = box.dataset.voucherPreviewUrl;
    if (!input || !applyButton || !feedback || !previewUrl) return;

    const carField = form.elements.namedItem('car_id');
    const pickupField = form.elements.namedItem('pickup_at');
    const daysField = form.elements.namedItem('total_days');
    const customerField = form.elements.namedItem('customer_id');
    const csrfField = form.elements.namedItem('_token');

    let activeController = null;

    const showFeedback = (html, state) => {
        feedback.hidden = false;
        feedback.className = 'rounded-lg border p-3 text-xs space-y-1 ' + (
            state === 'valid'
                ? 'border-success-line bg-success-surface text-success'
                : state === 'error'
                    ? 'border-danger-line bg-danger-surface text-danger'
                    : 'border-info-line bg-info-surface text-info'
        );
        feedback.innerHTML = html;
    };

    const clearFeedback = () => {
        feedback.hidden = true;
        feedback.textContent = '';
    };

    const checkVoucher = async () => {
        const code = input.value.trim();
        if (!code) {
            activeController?.abort();
            clearFeedback();
            return;
        }

        const payload = {
            voucher_code: code,
            car_id: carField?.value ?? '',
            pickup_at: pickupField?.value ?? '',
            total_days: daysField?.value ?? '',
        };
        if (customerField) {
            payload.customer_id = customerField.value ?? '';
        }

        activeController?.abort();
        activeController = new AbortController();
        showFeedback('Memeriksa kode voucher…', 'loading');

        try {
            const response = await fetch(previewUrl, {
                method: 'POST',
                signal: activeController.signal,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfField?.value ?? '',
                },
                body: JSON.stringify(payload),
            });

            const data = await response.json();
            if (!response.ok) {
                const [firstError] = Object.values(data.errors ?? {}).flat();
                showFeedback(`<strong>Voucher tidak dapat digunakan:</strong> ${firstError ?? data.message ?? 'Periksa kembali kode voucher.'}`, 'error');
                return;
            }

            showFeedback(
                `<p><strong>Voucher ${data.voucher_code} (${data.voucher_name})</strong> &middot; ${data.discount_summary}</p>` +
                `<p>Subtotal Rp ${idrFormatter.format(data.subtotal_amount)} &minus; Potongan <strong>Rp ${idrFormatter.format(data.discount_amount)}</strong> = <strong>Total Rp ${idrFormatter.format(data.total_amount)}</strong></p>`,
                'valid'
            );
        } catch (error) {
            if (error?.name === 'AbortError') return;
            showFeedback('Gagal memeriksa pratinjau voucher. Kode tetap akan diperiksa saat pesanan disimpan.', 'error');
        }
    };

    applyButton.addEventListener('click', () => {
        checkVoucher();
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            checkVoucher();
        }
    });

    [carField, pickupField, daysField, customerField].forEach((field) => {
        field?.addEventListener('change', () => {
            if (input.value.trim() !== '') {
                checkVoucher();
            }
        });
    });
});
