<style>
    /* BilaiGhor Inventory Admin Start */
    .card { border: none; border-radius: 10px; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.1); }
    .card-header { background-color: #fff8f0; border-bottom: 1px solid var(--bilai-admin-border-subtle, var(--spice-border)); padding: 1rem 1.35rem; font-weight: 700; color: var(--bilai-admin-orange, var(--spice-primary)); border-radius: 10px 10px 0 0 !important; }
    .stats-card { display: flex; align-items: center; padding: 1.25rem 1.5rem; }
    .stats-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px; margin-right: 1rem; flex-shrink: 0; }
    .bg-soft-primary { background-color: #fff3df; color: var(--bilai-admin-orange-dark, var(--spice-hover)); }
    .bg-soft-success { background-color: rgba(28, 200, 138, 0.1); color: #1cc88a; }
    .bg-soft-info    { background-color: #f4eadc; color: var(--bilai-admin-brown-soft, var(--spice-text)); }
    .bg-soft-warning { background-color: rgba(246, 194, 62, 0.12); color: #b98a00; }
    .bg-soft-danger  { background-color: rgba(231, 74, 59, 0.1); color: #e74a3b; }
    .stats-label { font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 0.25rem; }
    .stats-value { font-size: 1.45rem; font-weight: 700; color: #5a5c69; margin-bottom: 0; }
    .stats-sub   { font-size: 0.75rem; color: #858796; }
    .form-label { font-weight: 600; font-size: 0.85rem; color: #5a5c69; margin-bottom: 0.3rem; }
    .table thead th { background-color: #fff3df; color: var(--bilai-admin-brown-soft, var(--spice-text)); font-size: 0.82rem; font-weight: 700; text-transform: uppercase; border-bottom: 2px solid #ecdcc0; padding: 0.85rem 0.75rem; white-space: nowrap; }
    .table tbody td { font-size: 0.9rem; vertical-align: middle; padding: 0.7rem 0.75rem; color: #5a5c69; }
    .table-hover tbody tr:hover { background-color: var(--spice-page); }
    .inv-badge { font-size: 0.72rem; font-weight: 700; padding: 4px 10px; border-radius: 100px; }
    .inv-badge-in   { background: rgba(28, 200, 138, 0.12); color: #14855f; }
    .inv-badge-low  { background: rgba(246, 194, 62, 0.16); color: #9c7400; }
    .inv-badge-out  { background: rgba(231, 74, 59, 0.12); color: #c0392b; }
    .inv-qty-in  { color: #1cc88a; font-weight: 700; }
    .inv-qty-out { color: #e74a3b; font-weight: 700; }
    .inv-num { font-variant-numeric: tabular-nums; }
    .inv-threshold-input { width: 74px; font-size: 0.82rem; border-radius: 4px; border: 1px solid #d1d3e2; padding: 3px 6px; }
    .btn-action { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; }
    /* BilaiGhor Inventory Admin End */
</style>
