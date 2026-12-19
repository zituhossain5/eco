<style>
    body { background: var(--spice-section); }
    .order-index-shell {
        padding: 8px 0 28px;
        padding-left: max(12px, env(safe-area-inset-left));
        padding-right: max(12px, env(safe-area-inset-right));
    }
    .oi-page-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 16px;
    }
    .oi-page-header h4 { margin: 0; font-weight: 700; color: var(--spice-text); font-size: 1.35rem; }
    .oi-header-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .oi-card {
        background: var(--spice-surface);
        border-radius: 14px;
        border: 1px solid rgba(148, 163, 184, 0.28);
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        overflow: hidden;
        margin-bottom: 16px;
    }
    .oi-card-head {
        padding: 14px 18px;
        border-bottom: 1px solid var(--spice-border);
        background: linear-gradient(180deg, var(--spice-page) 0%, #fff 100%);
    }
    .oi-card-head h6 { margin: 0; font-size: 14px; font-weight: 700; color: var(--spice-text); }
    .oi-card-head h6 i { color: var(--spice-primary); margin-right: 6px; }
    .oi-status-nav { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
    .oi-status-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 34px;
        padding: 4px 10px;
        border: 1px solid var(--spice-border);
        border-radius: 8px;
        background: var(--spice-surface);
        color: var(--spice-text-secondary);
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        overflow-wrap: anywhere;
    }
    .oi-status-link:hover, .oi-status-link:focus-visible { border-color: var(--spice-primary); color: var(--spice-hover); }
    .oi-status-link.active { background: var(--spice-hover); border-color: var(--spice-hover); color: #fff; }
    .oi-status-count {
        border-radius: 5px;
        background: var(--spice-page);
        padding: 1px 5px;
        color: var(--spice-text-secondary);
        font-size: 11px;
        font-variant-numeric: tabular-nums;
    }
    .oi-card-body { padding: 16px 18px; }
    .oi-toolbar {
        display: flex;
        flex-direction: column;
        gap: 14px;
        margin-bottom: 16px;
    }
    @media (min-width: 992px) {
        .oi-toolbar { flex-direction: row; align-items: flex-start; justify-content: space-between; }
        .oi-toolbar-search { max-width: 440px; flex-shrink: 0; }
    }
    .oi-action-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .oi-action-grid > li { flex: 1 1 auto; }
    @media (min-width: 576px) { .oi-action-grid > li { flex: 0 1 auto; } }
    .oi-btn-tool {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        width: 100%;
        padding: 8px 14px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 999px;
        border: 1px solid transparent;
        white-space: nowrap;
        text-decoration: none;
        cursor: pointer;
    }
    @media (min-width: 576px) { .oi-btn-tool { width: auto; } }
    .oi-btn-tool:hover { text-decoration: none; opacity: .92; }
    .oi-btn-assign { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    .oi-btn-status { background: var(--spice-selected); color: var(--spice-hover); border-color: #c7d2fe; }
    .oi-btn-delete { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
    .oi-btn-print { background: #ecfeff; color: #0e7490; border-color: #a5f3fc; }
    .oi-btn-label { background: var(--spice-page); color: var(--spice-muted); border-color: var(--spice-border); }
    .oi-btn-courier { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
    .oi-btn-pathao { background: #fef9c3; color: #a16207; border-color: #fde047; }
    .oi-btn-redx { background: #fff7ed; color: #ea580c; border-color: #fdba74; }
    .oi-btn-primary {
        background: linear-gradient(135deg, var(--spice-hover), var(--spice-primary));
        border: none;
        color: #fff !important;
        font-weight: 600;
        padding: 9px 20px;
        border-radius: 999px;
        box-shadow: 0 8px 18px rgba(79, 70, 229, 0.3);
    }
    .oi-search-form .oi-search-inner {
        display: flex;
        flex-direction: column;
        gap: 8px;
        width: 100%;
    }
    @media (min-width: 576px) {
        .oi-search-form .oi-search-inner { flex-direction: row; align-items: stretch; }
        .oi-search-form .oi-search-inner .form-control { flex: 1 1 auto; min-width: 0; }
        .oi-search-form .oi-search-inner .form-select { flex: 0 1 180px; }
    }
    .oi-search-form .form-control,
    .oi-search-form .form-select {
        border-radius: 10px;
        border-color: var(--spice-border);
        font-size: 13px;
    }
    .oi-table-rail, .order-table-rail {
        width: 100%;
        overflow-x: auto;
        overflow-y: visible;
        -webkit-overflow-scrolling: touch;
        /* Keep horizontal table swipes inside the rail, but let mouse-wheel scrolling reach the page. */
        overscroll-behavior-x: contain;
        overscroll-behavior-y: auto;
        border-radius: 10px;
        border: 1px solid var(--spice-border);
        position: relative;
        z-index: 1;
    }
    .oi-table, .order-index-table {
        margin-bottom: 0;
        width: 100%;
        max-width: 100%;
        table-layout: auto;
        vertical-align: middle;
    }
    /* মোবাইলে কলাম ভিড় এড়াতে স্ক্রল — ডেস্কটপে অপ্রয়োজনীয় গেপ নেই */
    @media (max-width: 991.98px) {
        .order-index-page .oi-table,
        .order-index-page .order-index-table {
            min-width: 860px;
        }
    }
    .oi-table thead, .order-index-table thead { background: var(--spice-page); }
    .oi-table th, .order-index-table th {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--spice-muted);
        font-weight: 600;
        border-bottom: 1px solid var(--spice-border);
        padding: 10px 12px;
        white-space: nowrap;
    }
    .oi-table td, .order-index-table td {
        padding: 10px 12px;
        font-size: 13px;
        color: var(--spice-text);
        vertical-align: middle;
        border-bottom: 1px solid var(--spice-section);
    }
    .oi-table tbody tr:hover, .order-index-table tbody tr:hover { background: var(--spice-page); }
    .oi-actions-cell { white-space: nowrap; }
    .oi-row-actions {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .oi-act-delete-form {
        display: inline-flex;
        margin: 0;
    }
    .oi-act-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        min-height: 34px;
        padding: 0 12px;
        font-size: 12px;
        font-weight: 600;
        line-height: 1;
        border-radius: 999px;
        border: 1px solid transparent;
        cursor: pointer;
        transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease, transform 0.15s ease;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
    }
    .oi-act-btn i { font-size: 13px; }
    .oi-act-btn:focus {
        outline: none;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.25);
    }
    .oi-act-btn:active { transform: scale(0.97); }
    .oi-act-view {
        background: linear-gradient(135deg, var(--spice-selected) 0%, var(--spice-selected) 100%);
        color: var(--spice-hover);
        border-color: #c7d2fe;
    }
    .oi-act-view:hover {
        background: linear-gradient(135deg, var(--spice-hover) 0%, var(--spice-primary) 100%);
        color: #fff;
        border-color: var(--spice-hover);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
    }
    .oi-act-delete {
        background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%);
        color: #be123c;
        border-color: #fecdd3;
    }
    .oi-act-delete:hover {
        background: linear-gradient(135deg, #e11d48 0%, #f43f5e 100%);
        color: #fff;
        border-color: #e11d48;
        box-shadow: 0 4px 12px rgba(225, 29, 72, 0.3);
    }
    .oi-act-delete:focus {
        box-shadow: 0 0 0 3px rgba(244, 63, 94, 0.28);
    }
    @media (max-width: 575.98px) {
        .oi-act-label { display: none; }
        .oi-act-btn {
            width: 34px;
            padding: 0;
        }
    }
    .oi-invoice-link { font-weight: 700; color: var(--spice-hover); text-decoration: none; }
    .oi-invoice-link:hover { color: #3730a3; text-decoration: underline; }
    .oi-amount { font-weight: 700; color: var(--spice-text); }
    .oi-status-pill {
        display: inline-block;
        font-size: 11px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 999px;
        background: #fef3c7;
        color: #b45309;
    }
    .oi-scroll-hint { font-size: 12px; color: var(--spice-muted); margin-bottom: 10px; }
    .oi-paginate .pagination { flex-wrap: wrap; justify-content: center; gap: 4px; margin-bottom: 0; }
    .oi-paginate .page-link { border-radius: 8px; min-width: 38px; text-align: center; }
    .oi-modal .modal-content { border-radius: 14px; border: none; overflow: hidden; }
    /* admin-brand.css forces every .modal-header to the light theme surface, so titles and
       the close button stay dark (white text / inverted close icon were invisible). */
    .oi-modal .modal-header {
        border: none;
    }
    #orderQuickViewModal .modal-header .modal-title,
    #orderQuickViewModal .modal-header .modal-title i,
    #noteModal .modal-header .modal-title,
    #noteModal .modal-header .modal-title i {
        color: var(--bilai-admin-heading, var(--spice-text)) !important;
    }
    .oqv-notes-row {
        margin-bottom: 1.25rem;
    }
    .oqv-note-section .oqv-note-text {
        margin-bottom: 14px;
    }
    .oqv-note-section .oqv-section-title {
        margin-bottom: 10px;
    }
    /* কুইক ভিউ মডাল — শুধু খোলা থাকলে স্ক্রিনের মাঝখানে */
    #orderQuickViewModal.oqv-modal-center:not(.show) {
        display: none !important;
        pointer-events: none !important;
    }
    #orderQuickViewModal.oqv-modal-center.show {
        display: flex !important;
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }
    #orderQuickViewModal.oqv-modal-center.show .modal-dialog {
        margin: 0;
        width: 100%;
        max-width: 920px;
        max-height: calc(100vh - 2rem);
        min-height: auto;
        display: flex;
        flex-direction: column;
    }
    #orderQuickViewModal .modal-content {
        max-height: calc(100vh - 2rem);
        width: 100%;
        display: flex;
        flex-direction: column;
    }
    #orderQuickViewModal.show .modal-body {
        max-height: calc(100vh - 10rem);
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
    }
    .oqv-loading { text-align: center; padding: 48px 20px; color: var(--spice-muted); }
    .oqv-section {
        background: var(--spice-page);
        border: 1px solid var(--spice-border);
        border-radius: 12px;
        padding: 14px 16px;
        margin-bottom: 14px;
    }
    .oqv-section-title {
        font-size: 13px;
        font-weight: 700;
        color: var(--spice-text);
        margin: 0 0 12px;
    }
    .oqv-section-title i { color: var(--spice-primary); margin-right: 6px; }
    .oqv-customer-card { display: flex; gap: 14px; align-items: flex-start; }
    .oqv-avatar {
        width: 72px;
        height: 72px;
        border-radius: 12px;
        object-fit: cover;
        border: 2px solid var(--spice-border);
        flex-shrink: 0;
    }
    .oqv-customer-name { font-size: 16px; font-weight: 700; color: var(--spice-text); }
    .oqv-customer-phone, .oqv-customer-email { font-size: 13px; color: var(--spice-muted); }
    .oqv-label {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--spice-muted);
        font-weight: 700;
    }
    .oqv-ip-code { font-size: 12px; background: var(--spice-surface); padding: 4px 8px; border-radius: 6px; }
    .oqv-status-badge { background: #fef3c7; color: #b45309; font-weight: 600; }
    .oqv-tag-admin { background: var(--spice-selected); color: var(--spice-hover); }
    .oqv-tag-vendor { background: #ecfeff; color: #0e7490; }
    .oqv-tag-reseller { background: #fff7ed; color: #c2410c; }
    .oqv-courier-info { font-size: 12px; color: var(--spice-muted); }
    /* Row selection: the whole first cell is the click target */
    .oi-table td.oi-select-cell, .oi-table th.oi-select-cell { cursor: pointer; width: 44px; text-align: center; }
    .oi-select-cell .form-check-input { width: 18px; height: 18px; margin: 0; cursor: pointer; float: none; }
    @media (max-width: 767.98px) {
        .oi-select-cell .form-check-input { width: 22px; height: 22px; }
    }
    .oi-table tbody tr.oi-row-selected { background: #eef4ff; }
    .oi-selection-bar {
        display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px;
        margin: 0 0 10px; padding: 8px 14px; border-radius: 8px;
        background: #eef4ff; border: 1px solid #c7d7fe; color: #1e3a8a; font-size: 13px;
    }
    .oi-selection-bar[hidden] { display: none; }
    .oi-sel-clear { font-size: 13px; text-decoration: underline; }
    .oi-courier-confirm { text-align: left; font-size: 13px; }
    .oi-courier-confirm table { width: 100%; border-collapse: collapse; margin: 6px 0 10px; }
    .oi-courier-confirm th, .oi-courier-confirm td { border-bottom: 1px solid var(--spice-border); padding: 5px 6px; text-align: left; }
    .oi-courier-confirm th { background: var(--spice-page); font-weight: 600; }
    .oi-courier-confirm .oi-skip { color: #b45309; }
    .oi-courier-confirm .oi-ok { color: #047857; }
    .oi-courier-confirm .oi-err { color: #b91c1c; }
    /* Steadfast send dialog: weight / packages per order */
    .oi-sf-wrap { overflow-x: auto; }
    .oi-sf-table td { vertical-align: top; }
    .oi-sf-weight { width: 78px; padding: 3px 6px; border: 1px solid var(--spice-muted); border-radius: 6px; font-size: 13px; }
    .oi-sf-weight:focus, .oi-sf-lot:focus { outline: 2px solid #2563eb; outline-offset: 1px; border-color: #2563eb; }
    .oi-sf-weight.is-bad { border-color: #dc2626; background: #fef2f2; }
    .oi-sf-lot { width: 56px; padding: 3px 6px; border: 1px solid var(--spice-muted); border-radius: 6px; font-size: 13px; }
    .oi-sf-picks { display: flex; gap: 3px; margin-top: 4px; flex-wrap: wrap; }
    .oi-sf-picks button { border: 1px solid var(--spice-border); background: var(--spice-page); border-radius: 5px; font-size: 11.5px; padding: 1px 6px; color: var(--spice-text); }
    .oi-sf-picks button:hover { background: var(--spice-border); }
    .oi-sf-err { color: #b91c1c; font-size: 11.5px; margin-top: 2px; }
    .oi-sf-info { background: var(--spice-page); border: 1px solid var(--spice-border); border-radius: 8px; padding: 8px 10px; font-size: 12.5px; color: var(--spice-muted); margin-top: 8px; }
    .oi-pickup { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 8px 10px; margin-top: 10px; color: #1e3a8a; }

    /* Courier tracking box (quick view) */
    .cpt-box { font-size: 13px; }
    .cpt-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-bottom: 6px; }
    .cpt-courier { font-weight: 600; color: var(--spice-text); }
    .cpt-row { margin-bottom: 4px; display: flex; flex-wrap: wrap; align-items: center; gap: 4px; }
    .cpt-code { font-size: 12px; color: var(--spice-text); background: var(--spice-section); padding: 1px 6px; border-radius: 4px; }
    .cpt-msg { background: var(--spice-page); border-left: 3px solid var(--spice-muted); padding: 6px 10px; margin: 6px 0; border-radius: 4px; }
    .cpt-warn { color: #b45309; font-size: 12px; margin: 4px 0; }
    .cpt-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .cpt-link-result .alert { padding: 8px 10px; margin-bottom: 6px; font-size: 12px; }
    .oqv-note-text { font-size: 13px; color: var(--spice-text); min-height: 2em; }
    .oqv-items-table thead { background: var(--spice-surface); }
    .oqv-items-table th {
        font-size: 10px;
        text-transform: uppercase;
        color: var(--spice-muted);
        font-weight: 600;
    }
    .oqv-variant {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        font-weight: 600;
        color: var(--spice-text);
    }
    .oqv-color-swatch {
        width: 14px;
        height: 14px;
        border-radius: 50%;
        border: 1px solid rgba(15, 23, 42, 0.15);
        flex-shrink: 0;
    }
    .oqv-variant-size {
        padding: 2px 8px;
        background: var(--spice-section);
        border-radius: 6px;
        border: 1px solid var(--spice-border);
    }
    .oqv-product-thumb {
        width: 36px;
        height: 36px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid var(--spice-border);
    }
    .oqv-total-row td { font-weight: 700; color: var(--spice-hover); }
    .oqv-fraud-badge { font-size: 12px; padding: 6px 12px; }
    .oqv-fraud-btn { border-radius: 999px; font-weight: 600; }
    .oqv-fraud-report {
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px dashed var(--spice-border);
    }
    .oqv-fraud-report:empty { display: none !important; margin: 0; padding: 0; border: none; }
    .oqv-fraud-report .container-fluid { padding: 0; }
    .oqv-fraud-report .table { font-size: 12px; margin-bottom: 0; }
    .oqv-fraud-report .table th,
    .oqv-fraud-report .table td { padding: 8px 10px; vertical-align: middle; }
    .oqv-fraud-report h5 { font-size: 15px; }
    .oqv-fraud-report h3 { font-size: 1.25rem; }
    .oqv-fraud-report .row.text-center .col-md-3 { flex: 1 1 50%; max-width: 50%; }
    @media (min-width: 768px) {
        .oqv-fraud-report .row.text-center .col-md-3 { max-width: 25%; flex: 0 0 25%; }
    }
    .oqv-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        padding-top: 8px;
        border-top: 1px solid var(--spice-border);
    }
    .oqv-actions .btn { border-radius: 999px; font-size: 12px; font-weight: 600; }
    .oqv-act-invoice { background: var(--spice-selected); color: var(--spice-hover); border: 1px solid #c7d2fe; }
    .oqv-act-process { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .oqv-act-edit { background: var(--spice-page); color: var(--spice-muted); border: 1px solid var(--spice-border); }
    .oqv-act-courier { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    @media (max-width: 991.98px) {
        .oi-table, .order-index-table { font-size: 12px; }
        .oi-table th, .oi-table td, .order-index-table th, .order-index-table td { padding: 8px !important; }
        .order-ip-wrap { flex-direction: column !important; align-items: flex-start !important; }
        #fraudCheckModal.modal .modal-dialog {
            max-height: calc(100vh - 1rem - env(safe-area-inset-top) - env(safe-area-inset-bottom));
        }
        #orderQuickViewModal.oqv-modal-center.show {
            padding: 0.5rem;
            align-items: center;
        }
        #orderQuickViewModal.oqv-modal-center.show .modal-dialog {
            max-height: calc(100vh - 1rem);
            max-width: calc(100vw - 1rem);
        }
    }
</style>
