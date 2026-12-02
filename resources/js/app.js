//
document.addEventListener('DOMContentLoaded', () => {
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

    document.querySelectorAll('input[name="default_channel"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            document.querySelectorAll('[data-default-preview]').forEach((preview) => {
                preview.textContent = radio.value;
            });
            document.querySelectorAll('[data-default-badge]').forEach((badge) => {
                badge.hidden = badge.dataset.defaultBadge !== radio.value;
            });
        });
    });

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

        [fromInput, toInput].forEach((input) => input?.addEventListener('change', renderReportChart));
        renderReportChart();
    }

    document.querySelectorAll('input[name="mobile_number"]').forEach((input) => {
        const keepDigitsOnly = () => {
            input.value = input.value.replace(/\D/g, '').slice(0, 10);
        };

        input.addEventListener('input', keepDigitsOnly);
        keepDigitsOnly();
    });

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

    const receiptDialog = document.getElementById('payment-receipt-dialog');

    if (receiptDialog) {
        let currentReceipt = null;
        const receiptFields = {
            'receipt-reference': 'receiptNumber',
            'receipt-vendor': 'vendorName',
            'receipt-bill': 'billNumber',
            'receipt-stall': 'stallNumber',
            'receipt-method': 'paymentMethod',
            'receipt-date': 'confirmedDate',
            'receipt-start': 'billingStart',
            'receipt-end': 'billingEnd',
        };

        document.querySelectorAll('[data-open-receipt]').forEach((button) => {
            button.addEventListener('click', () => {
                currentReceipt = button.dataset;
                document.getElementById('receipt-amount').textContent = `₱${currentReceipt.amount}`;

                Object.entries(receiptFields).forEach(([elementId, property]) => {
                    document.getElementById(elementId).textContent = currentReceipt[property];
                });

                receiptDialog.showModal();
            });
        });

        document.getElementById('close-payment-receipt').addEventListener('click', () => receiptDialog.close());
        receiptDialog.addEventListener('click', (event) => {
            if (event.target === receiptDialog) {
                receiptDialog.close();
            }
        });

        document.getElementById('download-payment-receipt').addEventListener('click', () => {
            if (!currentReceipt) {
                return;
            }

            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');

            if (!context) {
                return;
            }

            canvas.width = 1000;
            canvas.height = 1370;
            context.fillStyle = '#f7f9fc';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.fillStyle = '#ffffff';
            context.strokeStyle = '#dce4ef';
            context.lineWidth = 3;
            context.beginPath();
            context.roundRect(40, 40, 920, 1290, 42);
            context.fill();
            context.stroke();

            context.textAlign = 'center';
            context.fillStyle = '#08295e';
            context.font = '800 68px Arial, sans-serif';
            context.fillText('StallTrack', 500, 160);
            context.fillStyle = '#94a3b8';
            context.font = '700 28px Arial, sans-serif';
            context.fillText('PUBLIC MARKET', 500, 215);
            context.font = '800 27px Arial, sans-serif';
            context.fillText('VENDOR PAYMENT RECEIPT', 500, 280);
            context.fillStyle = '#08295e';
            context.font = '800 64px Arial, sans-serif';
            context.fillText(`₱${currentReceipt.amount}`, 500, 385);

            const details = [
                ['REFERENCE ID', currentReceipt.receiptNumber],
                ['VENDOR', currentReceipt.vendorName],
                ['BILL', currentReceipt.billNumber],
                ['STALL', currentReceipt.stallNumber],
                ['PAYMENT METHOD', currentReceipt.paymentMethod],
                ['PAID DATE', currentReceipt.confirmedDate],
                ['BILLING START', currentReceipt.billingStart],
                ['BILLING END', currentReceipt.billingEnd],
                ['PAYMENT STATUS', 'Confirmed'],
            ];
            const labelX = 95;
            const valueX = 905;
            const firstRowY = 500;
            const rowHeight = 82;

            details.forEach(([label, value], index) => {
                const rowY = firstRowY + index * rowHeight;

                if (index === 6) {
                    context.strokeStyle = '#dce4ef';
                    context.lineWidth = 2;
                    context.beginPath();
                    context.moveTo(labelX, rowY - 38);
                    context.lineTo(valueX, rowY - 38);
                    context.stroke();
                }

                context.textAlign = 'left';
                context.fillStyle = '#64748b';
                context.font = '800 21px Arial, sans-serif';
                context.fillText(label, labelX, rowY);
                context.textAlign = 'right';
                context.fillStyle = '#344256';
                let valueFontSize = 26;

                while (valueFontSize > 17) {
                    context.font = `800 ${valueFontSize}px Arial, sans-serif`;
                    if (context.measureText(value).width <= 490) {
                        break;
                    }
                    valueFontSize -= 1;
                }

                context.fillText(value, valueX, rowY);
            });

            context.textAlign = 'center';
            context.fillStyle = '#94a3b8';
            context.font = '700 20px Arial, sans-serif';
            context.fillText('Generated from StallTrack vendor billing history', 500, 1260);

            const downloadLink = document.createElement('a');
            const safeReceiptNumber = currentReceipt.receiptNumber.replace(/[^a-zA-Z0-9_-]/g, '-');
            downloadLink.download = `stalltrack-receipt-${safeReceiptNumber}.png`;
            downloadLink.href = canvas.toDataURL('image/png');
            downloadLink.click();
        });
    }
});
