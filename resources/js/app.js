//
// Receipt download addresses that are converted to PNG, and the 5 MB upload limit they must stay under.
const receiptDownloadPath = /^\/(vendor-payments\/\d+\/receipt|payment-receipts\/\d+)\/download$/;
const maxReceiptBytes = 5 * 1024 * 1024;

/**
 * Draw the StallTrack SVG receipt onto a canvas and return it as a PNG blob.
 */
const renderReceiptPng = async (svgText, scale) => {
    const svgUrl = URL.createObjectURL(new Blob([svgText], { type: 'image/svg+xml' }));

    try {
        const image = new Image();
        await new Promise((resolve, reject) => {
            image.onload = resolve;
            image.onerror = reject;
            image.src = svgUrl;
        });

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.naturalWidth * scale);
        canvas.height = Math.round(image.naturalHeight * scale);
        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);

        return await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
    } finally {
        URL.revokeObjectURL(svgUrl);
    }
};

/**
 * Receipt downloads are saved as PNG images under 5 MB, so a vendor can upload them as proof.
 * If the conversion fails, the browser falls back to the original download.
 */
document.addEventListener('click', async (event) => {
    const link = event.target.closest('a[href]');

    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const url = new URL(link.href, window.location.href);

    if (url.origin !== window.location.origin || !receiptDownloadPath.test(url.pathname)) {
        return;
    }

    event.preventDefault();

    try {
        const response = await fetch(url, { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error('Receipt could not be downloaded.');
        }

        const svgText = await response.text();
        const svgFilename = response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1] || 'stalltrack-receipt.svg';
        let png = await renderReceiptPng(svgText, 2);

        if (png && png.size > maxReceiptBytes) {
            png = await renderReceiptPng(svgText, 1);
        }

        if (!png || png.size > maxReceiptBytes) {
            throw new Error('Receipt image could not be created.');
        }

        const pngUrl = URL.createObjectURL(png);
        const downloadLink = document.createElement('a');
        downloadLink.href = pngUrl;
        downloadLink.download = svgFilename.replace(/\.svg$/i, '.png');
        document.body.append(downloadLink);
        downloadLink.click();
        downloadLink.remove();
        window.setTimeout(() => URL.revokeObjectURL(pngUrl), 1000);
    } catch {
        window.location.href = link.href;
    }
});

// Page features that run on every page once it has loaded.
document.addEventListener('DOMContentLoaded', () => {
    // Payment Methods: the Enabled/Disabled switch updates its label and the vendor preview card.
    document.querySelectorAll('[data-channel-toggle]').forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const provider = toggle.dataset.channelToggle;
            const state = document.querySelector(`[data-channel-state="${provider}"]`);
            const previewCard = document.querySelector(`[data-channel-preview-card="${provider}"]`);

            if (state) {
                state.textContent = toggle.checked ? 'Enabled' : 'Disabled';
            }

            if (previewCard) {
                previewCard.hidden = !toggle.checked;
            }
        });
    });

    // Payment Methods: typing the account name or number updates the previews live.
    document.querySelectorAll('[data-account-input], [data-number-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const provider = input.dataset.accountInput || input.dataset.numberInput;
            const selector = input.matches('[data-account-input]') ? '[data-preview-account]' : '[data-preview-number]';
            const value = input.value.trim() || (selector === '[data-preview-account]' ? 'Account name' : 'Receiving number');

            document.querySelectorAll(`${selector}[data-preview-${selector === '[data-preview-account]' ? 'account' : 'number'}="${provider}"]`).forEach((preview) => {
                preview.textContent = value;
            });
        });
    });

    // Payment Methods: show the chosen QR image right away, before saving.
    document.querySelectorAll('[data-qr-upload]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            const preview = document.querySelector(`[data-qr-preview="${input.dataset.qrUpload}"]`);
            const placeholder = document.querySelector(`[data-qr-placeholder="${input.dataset.qrUpload}"]`);

            if (!file || !preview) {
                return;
            }

            preview.src = URL.createObjectURL(file);
            preview.classList.remove('hidden');
            placeholder?.classList.add('hidden');
        });
    });

    // Payment Methods: Copy Number copies the receiving number.
    document.querySelectorAll('[data-copy-number]').forEach((button) => {
        button.addEventListener('click', async () => {
            const number = document.querySelector(`[data-preview-number="${button.dataset.copyNumber}"]`)?.textContent?.trim();

            if (!number || number === 'Receiving number') {
                return;
            }

            await navigator.clipboard.writeText(number);
            const originalLabel = button.textContent;
            button.textContent = 'Copied';
            window.setTimeout(() => {
                button.textContent = originalLabel;
            }, 1200);
        });
    });

    // Export a table on the page as a CSV file.
    document.querySelectorAll('[data-export-table]').forEach((button) => {
        button.addEventListener('click', () => {
            const table = document.getElementById(button.dataset.exportTable);

            if (!table) {
                return;
            }

            const csvRows = [...table.querySelectorAll('tr')].map((row) => [...row.querySelectorAll('th, td')]
                .map((cell) => `"${cell.innerText.trim().replace(/"/g, '""')}"`)
                .join(','));
            const file = new Blob([csvRows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
            const downloadUrl = URL.createObjectURL(file);
            const downloadLink = document.createElement('a');
            downloadLink.href = downloadUrl;
            downloadLink.download = 'stalltrack-collections.csv';
            downloadLink.click();
            URL.revokeObjectURL(downloadUrl);
        });
    });

    // Reports page: draw the collections chart from the daily totals, by week, month or year.
    const reportChart = document.querySelector('[data-report-chart]');

    if (reportChart) {
        const reportData = JSON.parse(reportChart.dataset.dailyCollections || '{}');
        const fromInput = document.querySelector('input[name="from"]');
        const toInput = document.querySelector('input[name="to"]');
        const totalElement = document.querySelector('[data-report-total]')
            || document.querySelector('[aria-label="Report summary"] article:last-child strong');
        const emptyElement = document.querySelector('[data-report-empty]');
        const chartTitle = document.querySelector('[data-report-chart-title]');
        const periodButtons = document.querySelectorAll('[data-report-period]');
        const formatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
        let activePeriod = 'month';

        // Date helpers for grouping payments into periods.
        const formatDate = (date) => {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');

            return `${year}-${month}-${day}`;
        };

        const periodStart = (period, today) => {
            const start = new Date(today);

            if (period === 'week') {
                start.setDate(start.getDate() - 6);
            } else if (period === 'month') {
                start.setMonth(start.getMonth() - 5, 1);
            } else {
                start.setFullYear(start.getFullYear() - 4, 0, 1);
            }

            return start;
        };

        const bucketForDate = (date, period) => {
            if (period === 'week') {
                return date.toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
            }

            if (period === 'month') {
                return date.toLocaleDateString('en-PH', { month: 'short', year: '2-digit' });
            }

            return String(date.getFullYear());
        };

        // Draw the bars and update the totals for the chosen period and dates.
        const renderReportChart = () => {
            const today = new Date();
            const defaultFrom = periodStart(activePeriod, today);
            const startDate = fromInput?.value ? new Date(`${fromInput.value}T00:00:00`) : defaultFrom;
            const endDate = toInput?.value ? new Date(`${toInput.value}T23:59:59`) : today;
            const buckets = new Map();
            let total = 0;
            let cashTotal = 0;
            let digitalTotal = 0;
            let otherTotal = 0;

            Object.entries(reportData).forEach(([dateValue, amounts]) => {
                const date = new Date(`${dateValue}T12:00:00`);

                if (date < startDate || date > endDate) {
                    return;
                }

                const cashAmount = Number(amounts.cash || 0);
                const digitalAmount = Number(amounts.digital || 0);
                const otherAmount = Number(amounts.other || 0);
                const amount = cashAmount + digitalAmount + otherAmount;
                const bucket = bucketForDate(date, activePeriod);
                buckets.set(bucket, (buckets.get(bucket) || 0) + Number(amount));
                total += amount;
                cashTotal += cashAmount;
                digitalTotal += digitalAmount;
                otherTotal += otherAmount;
            });

            reportChart.replaceChildren();
            const chartEntries = [...buckets.entries()];
            const maxAmount = Math.max(1, ...chartEntries.map(([, amount]) => amount));
            chartEntries.forEach(([label, amount]) => {
                const column = document.createElement('div');
                column.className = 'flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2';
                const value = document.createElement('span');
                value.className = 'text-center text-[10px] font-medium text-slate-500';
                value.textContent = `${Math.round(amount / 1000)}k`;
                const bar = document.createElement('div');
                bar.className = 'w-5/12 max-w-10 rounded-t-md bg-emerald-700';
                bar.style.height = `${Math.max(5, amount / maxAmount * 72)}%`;
                bar.title = `${label}: ${formatter.format(amount)}`;
                const caption = document.createElement('span');
                caption.className = 'whitespace-nowrap text-xs text-slate-500';
                caption.textContent = label;
                column.append(value, bar, caption);
                reportChart.append(column);
            });

            if (totalElement) {
                totalElement.textContent = formatter.format(total);
            }

            const financialTotal = document.querySelector('[aria-label="Financial balances"] article:first-child strong');

            if (financialTotal) {
                financialTotal.textContent = formatter.format(total);
            }

            [
                ['[data-collection-total]', total],
                ['[data-collection-cash]', cashTotal],
                ['[data-collection-digital]', digitalTotal],
                ['[data-collection-other]', otherTotal],
            ].forEach(([selector, amount]) => {
                const element = document.querySelector(selector);

                if (element) {
                    element.textContent = formatter.format(amount);
                }
            });

            if (emptyElement) {
                emptyElement.classList.toggle('hidden', chartEntries.length > 0);
                reportChart.classList.toggle('hidden', chartEntries.length === 0);
            }

            if (chartTitle) {
                chartTitle.textContent = `Paid income by ${activePeriod === 'week' ? 'day' : activePeriod === 'month' ? 'month' : 'year'}`;
            }
        };

        // Period buttons switch the chart grouping.
        periodButtons.forEach((button) => {
            button.addEventListener('click', () => {
                activePeriod = button.dataset.reportPeriod;
                const today = new Date();

                if (fromInput) {
                    fromInput.value = formatDate(periodStart(activePeriod, today));
                }

                if (toInput) {
                    toInput.value = formatDate(today);
                }

                periodButtons.forEach((periodButton) => {
                    const isActive = periodButton === button;
                    periodButton.classList.toggle('bg-emerald-700', isActive);
                    periodButton.classList.toggle('font-semibold', isActive);
                    periodButton.classList.toggle('text-white', isActive);
                    periodButton.classList.toggle('text-slate-500', !isActive);
                    periodButton.setAttribute('aria-pressed', String(isActive));
                });

                renderReportChart();
            });
        });

        // Redraw when the date range changes, and draw once on load.
        [fromInput, toInput].forEach((input) => input?.addEventListener('change', renderReportChart));
        renderReportChart();
    }

    // Mobile number fields accept digits only.
    document.querySelectorAll('input[name="mobile_number"]').forEach((input) => {
        const keepDigitsOnly = () => {
            input.value = input.value.replace(/\D/g, '').slice(0, 10);
        };

        input.addEventListener('input', keepDigitsOnly);
        keepDigitsOnly();
    });

    // Show/hide password buttons.
    document.querySelectorAll('.password-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.target);

            if (!input) {
                return;
            }

            const isHidden = input.type === 'password';

            input.type = isHidden ? 'text' : 'password';
            button.textContent = isHidden ? 'Hide' : 'Show';
            button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            button.setAttribute('aria-pressed', String(isHidden));
        });
    });
});
