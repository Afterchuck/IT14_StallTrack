{{-- Styles shared by every receipt layout (page, pop-up, PDF and image). --}}
<style>
    .receipt-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin: 0 auto 10px; max-width: 440px; }
    .receipt-back-row { display: flex; justify-content: flex-start; margin: 0 auto 16px; max-width: 1216px; }
    .receipt-back { color: #065f46; font: 600 14px/1.4 Arial, Helvetica, sans-serif; text-decoration: none; }
    .receipt-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
    .receipt-button { display: inline-flex; align-items: center; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #334155; cursor: pointer; font: 600 12px/1.2 Arial, Helvetica, sans-serif; padding: 7px 12px; text-decoration: none; }
    .receipt-button.primary { background: #065f46; border-color: #065f46; color: #fff; }
    .receipt-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; color: #1e293b; font-family: "DejaVu Sans", Arial, Helvetica, sans-serif; margin: 0 auto; max-width: 440px; padding: 20px; }
    .receipt-header { border-bottom: 2px solid #065f46; border-collapse: collapse; width: 100%; }
    .receipt-header td { padding: 0 0 12px; vertical-align: middle; }
    .receipt-header-title { text-align: right; }
    .receipt-logo { display: inline-block; height: 32px; vertical-align: middle; width: 32px; }
    .receipt-brand-text { display: inline-block; margin-left: 8px; vertical-align: middle; }
    .receipt-brand { color: #08295e; display: block; font-size: 17px; font-weight: 800; }
    .receipt-subtitle { color: #64748b; display: block; font-size: 8px; font-weight: 700; letter-spacing: .1em; margin-top: 2px; text-transform: uppercase; }
    .receipt-title { color: #0f172a; font-size: 12px; font-weight: 800; margin: 0; }
    .receipt-number { color: #475569; font-family: "DejaVu Sans Mono", "Courier New", monospace; font-size: 9px; margin: 4px 0 0; word-break: break-all; }
    .receipt-amount { margin: 14px 0; text-align: center; }
    .receipt-amount small { color: #64748b; display: block; font-size: 9px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
    .receipt-amount strong { color: #064e3b; display: block; font-size: 24px; margin-top: 2px; }
    .receipt-status { background: #d1fae5; border-radius: 999px; color: #065f46; display: inline-block; font-size: 9px; font-weight: 800; letter-spacing: .08em; margin-top: 6px; padding: 4px 10px; }
    .receipt-status.receipt-status-pending { background: #fef3c7; color: #92400e; }
    .receipt-details { border: 1px solid #e2e8f0; border-collapse: collapse; font-size: 11px; width: 100%; }
    .receipt-details th, .receipt-details td { border-bottom: 1px solid #e2e8f0; padding: 6px 9px; vertical-align: top; }
    .receipt-details th { background: #f8fafc; color: #475569; font-weight: 600; text-align: left; width: 44%; }
    .receipt-details td { color: #0f172a; font-weight: 700; text-align: right; word-break: break-word; }
    .receipt-details td.receipt-status-text { color: #065f46; }
    .receipt-footer { color: #64748b; font-size: 9px; line-height: 1.5; margin: 12px 0 0; text-align: center; }
    .receipt-dialog { border: 0; border-radius: 16px; inset: 0; margin: auto; max-height: 92vh; max-width: min(480px, calc(100% - 2rem)); overflow-y: auto; padding: 0; position: fixed; width: 100%; }
    .receipt-dialog:not([open]) { display: none; }
    .receipt-dialog::backdrop { background: rgba(2, 6, 23, .6); }
    .receipt-dialog-body { background: #f1f5f9; padding: 12px; text-align: center; }
    .receipt-dialog-body .receipt-card { text-align: left; }
    .receipt-dialog-body .receipt-toolbar { justify-content: center; }
    .receipt-dialog-notice { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px; color: #065f46; font: 600 12px/1.45 Arial, Helvetica, sans-serif; margin: 0 auto 10px; max-width: 440px; padding: 8px 10px; }
    @media (max-width: 560px) {
        .receipt-card { padding: 16px; }
        .receipt-header td { display: block; text-align: left; }
        .receipt-amount strong { font-size: 22px; }
    }
    @media print {
        body { background: #fff !important; }
        .receipt-toolbar, .no-print, .vendor-portal > div > aside, main > header, main > nav { display: none !important; }
        .receipt-card { border: 0; max-width: none; padding: 0; }
    }
</style>
