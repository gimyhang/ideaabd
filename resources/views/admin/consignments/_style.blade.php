<style>
    /* Shared by consignment, stall report, price tiers and stock alerts. Theme colours so dark mode works. */
    .cg-card { background: var(--bs-body-bg, #fff); border: 1px solid var(--bs-border-color, #e5e7eb); border-radius: 12px; }
    .cg-summary { display: flex; flex-wrap: wrap; gap: 16px 40px; padding: 18px 22px; margin-bottom: 14px; }
    .cg-summary .lbl { font-size: 13px; color: var(--bs-secondary-color, #6b7280); }
    .cg-summary .val { font-size: 24px; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--bs-emphasis-color, #111827); }
    .cg-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; }
    .cg-filter .form-control { border-radius: 8px; flex: 1 1 260px; }
    .cg-seg { display: inline-flex; background: var(--bs-tertiary-bg, #f3f4f6); border-radius: 8px; padding: 3px; }
    .cg-seg a { padding: 5px 12px; border-radius: 6px; font-size: 13px; color: var(--bs-secondary-color, #4b5563); text-decoration: none; white-space: nowrap; }
    .cg-seg a.on { background: var(--bs-body-bg, #fff); color: var(--bs-emphasis-color, #111827); font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
    .cg-table { margin: 0; --bs-table-bg: transparent; }
    .cg-table thead th { background: transparent; color: var(--bs-secondary-color, #6b7280); font-size: 12px; font-weight: 500; border-bottom: 1px solid var(--bs-border-color, #e5e7eb); padding: 10px 16px; white-space: nowrap; }
    .cg-table td { padding: 12px 16px; border-color: var(--bs-border-color-translucent, #f1f3f5); vertical-align: middle; }
    .cg-num { font-variant-numeric: tabular-nums; white-space: nowrap; text-align: right; }
    .cg-sub { font-size: 12px; color: var(--bs-secondary-color, #6b7280); }
    .cg-row { cursor: pointer; }
    .cg-row:hover td { background: var(--bs-tertiary-bg, #f9fafb); }
    .cg-name { font-weight: 600; color: var(--bs-emphasis-color, #111827); text-decoration: none; }
    .cg-pill { font-size: 11px; padding: 2px 8px; border-radius: 99px; background: var(--bs-tertiary-bg, #f3f4f6); color: var(--bs-secondary-color, #4b5563); white-space: nowrap; }
    .cg-pill.open, .cg-pill.ok { background: rgba(16, 185, 129, .12); color: #047857; }
    .cg-pill.warn { background: rgba(245, 158, 11, .15); color: #b45309; }
    .cg-pill.bad { background: rgba(239, 68, 68, .12); color: #b91c1c; }
    [data-bs-theme="dark"] .cg-pill.open, [data-bs-theme="dark"] .cg-pill.ok { color: #6ee7b7; }
    [data-bs-theme="dark"] .cg-pill.warn { color: #fcd34d; }
    [data-bs-theme="dark"] .cg-pill.bad { color: #fca5a5; }
    .cg-qty { width: 84px; text-align: right; }
    .cg-section-title { font-size: 14px; font-weight: 600; color: var(--bs-emphasis-color, #111827); margin: 0; }
    .cg-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid var(--bs-border-color, #e5e7eb); }
    .cg-edge-bad { box-shadow: inset 3px 0 0 #ef4444; }
    .cg-edge-warn { box-shadow: inset 3px 0 0 #f59e0b; }
    .cg-inline { display: flex; gap: 6px; align-items: center; margin: 0; }
    .cg-inline .form-control { width: 76px; text-align: right; }
    .cg-empty { padding: 40px 16px; text-align: center; color: var(--bs-secondary-color, #6b7280); }
    @media print { .no-print, .cg-filter, .cg-inline button { display: none !important; } .cg-card { border: 0; } }
</style>
