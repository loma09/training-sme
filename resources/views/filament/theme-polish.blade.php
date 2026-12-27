<style>
    /* Modern Otsuka Enterprise Theme Polish for Filament 5 */
    .fi-body {
        background-color: #f5f8fc;
        background-image: radial-gradient(ellipse 65% 40% at 15% 0%, rgba(0, 87, 155, 0.06), transparent 60%);
    }
    .dark .fi-body {
        background-color: #09111f;
        background-image: radial-gradient(ellipse 60% 40% at 20% 0%, rgba(12, 116, 201, 0.12), transparent 60%);
    }

    /* Frosted Sticky Topbar */
    .fi-topbar > nav {
        background-color: rgba(255, 255, 255, 0.84) !important;
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border-bottom: 1px solid rgba(225, 233, 243, 0.9);
        box-shadow: 0 1px 2px rgba(11, 27, 46, 0.03);
    }
    .dark .fi-topbar > nav {
        background-color: rgba(15, 23, 42, 0.82) !important;
        border-bottom-color: rgba(51, 65, 85, 0.65);
    }

    /* Clean Sidebar */
    .fi-sidebar {
        background-color: #ffffff;
        border-right: 1px solid #e1e9f3;
    }
    .dark .fi-sidebar {
        background-color: #0f172a;
        border-right-color: rgba(51, 65, 85, 0.65);
    }
    .fi-sidebar-item-button {
        border-radius: 10px !important;
        transition: background-color 150ms ease, color 150ms ease;
    }
    .fi-sidebar-item-active .fi-sidebar-item-button {
        background-color: #edf5ff !important;
        color: #00579b !important;
        font-weight: 650;
    }
    .dark .fi-sidebar-item-active .fi-sidebar-item-button {
        background-color: rgba(12, 116, 201, 0.2) !important;
        color: #7cc4ff !important;
    }

    /* Elevated Cards, Sections, Stats & Tables */
    .fi-section,
    .fi-ta-ctn,
    .fi-wi-stats-overview-stat {
        border-radius: 16px !important;
        border: 1px solid #e1e9f3 !important;
        box-shadow: 0 1px 2px rgba(11, 27, 46, 0.04), 0 10px 26px -14px rgba(7, 34, 67, 0.1) !important;
    }
    .dark .fi-section,
    .dark .fi-ta-ctn,
    .dark .fi-wi-stats-overview-stat {
        border-color: rgba(51, 65, 85, 0.7) !important;
        box-shadow: 0 10px 28px -14px rgba(0, 0, 0, 0.45) !important;
    }
    .fi-wi-stats-overview-stat {
        transition: transform 160ms ease, border-color 160ms ease;
    }
    .fi-wi-stats-overview-stat:hover {
        transform: translateY(-2px);
        border-color: #a9c9e9 !important;
    }
    .dark .fi-wi-stats-overview-stat:hover {
        border-color: rgba(56, 163, 255, 0.45) !important;
    }

    /* Headings & Buttons */
    .fi-header-heading {
        letter-spacing: -0.03em;
        font-weight: 750 !important;
    }
    .fi-btn {
        border-radius: 10px !important;
    }
    .fi-ta-header-cell-label {
        font-size: 0.78rem;
        letter-spacing: 0.01em;
    }
    .fi-ta-actions {
        gap: 0.5rem !important;
        flex-wrap: nowrap;
        justify-content: flex-end;
    }

    /* Table Row Action Buttons (Uiverse Mhyar-nsi style) */
    .fi-ta-actions .fi-btn {
        background-color: #f3f7fe !important;
        color: #3b82f6 !important;
        border: none !important;
        --tw-ring-shadow: 0 0 #0000 !important;
        cursor: pointer;
        border-radius: 8px !important;
        min-width: 100px;
        height: 38px;
        padding-inline: 0.9rem !important;
        font-weight: 600;
        box-shadow: none !important;
        transition: 0.3s !important;
    }
    .fi-ta-actions .fi-btn svg {
        color: currentColor !important;
    }
    .fi-ta-actions .fi-btn:hover {
        background-color: #3b82f6 !important;
        box-shadow: 0 0 0 5px #3b83f65f !important;
        color: #ffffff !important;
    }
    .fi-ta-actions .fi-btn.fi-color-danger {
        background-color: #fef2f2 !important;
        color: #ef4444 !important;
    }
    .fi-ta-actions .fi-btn.fi-color-danger:hover {
        background-color: #ef4444 !important;
        box-shadow: 0 0 0 5px #ef44445f !important;
        color: #ffffff !important;
    }
    .fi-ta-actions .fi-btn.fi-color-success {
        background-color: #ecfdf5 !important;
        color: #10b981 !important;
    }
    .fi-ta-actions .fi-btn.fi-color-success:hover {
        background-color: #10b981 !important;
        box-shadow: 0 0 0 5px #10b9815f !important;
        color: #ffffff !important;
    }
    .dark .fi-ta-actions .fi-btn {
        background-color: rgba(59, 130, 246, 0.14) !important;
        color: #60a5fa !important;
    }
    .dark .fi-ta-actions .fi-btn:hover {
        background-color: #3b82f6 !important;
        box-shadow: 0 0 0 5px #3b83f65f !important;
        color: #ffffff !important;
    }
    .dark .fi-ta-actions .fi-btn.fi-color-danger {
        background-color: rgba(239, 68, 68, 0.16) !important;
        color: #f87171 !important;
    }
    .dark .fi-ta-actions .fi-btn.fi-color-danger:hover {
        background-color: #ef4444 !important;
        box-shadow: 0 0 0 5px #ef44445f !important;
        color: #ffffff !important;
    }
    .dark .fi-ta-actions .fi-btn.fi-color-success {
        background-color: rgba(16, 185, 129, 0.16) !important;
        color: #34d399 !important;
    }
    .dark .fi-ta-actions .fi-btn.fi-color-success:hover {
        background-color: #10b981 !important;
        box-shadow: 0 0 0 5px #10b9815f !important;
        color: #ffffff !important;
    }

    /* Modern Auth Card */
    .fi-simple-main {
        border-radius: 22px !important;
        border: 1px solid rgba(225, 233, 243, 0.95) !important;
        box-shadow: 0 24px 56px -18px rgba(7, 34, 67, 0.16), 0 2px 8px rgba(7, 34, 67, 0.04) !important;
    }
    .dark .fi-simple-main {
        border-color: rgba(51, 65, 85, 0.7) !important;
    }
    .org-department { max-inline-size: 32rem; padding: 0.5rem 0.75rem; white-space: normal; }
    .org-department > summary { cursor: pointer; font-weight: 600; padding-block: 0.3rem; }
    .org-department > summary:hover { text-decoration: underline; }
    .org-department > summary:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
    .org-department-content { margin-block-start: 0.35rem; padding: 0.2rem 0.25rem 0.35rem; }
    .org-tree { margin: 0; padding: 0; list-style: none; }
    .org-tree .org-tree { margin-inline-start: 0.6rem; padding-inline-start: 1rem; border-inline-start: 1px solid color-mix(in srgb, currentColor 20%, transparent); }
    .org-tree-row { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0.2rem 0.8rem; padding-block: 0.38rem; font-size: 0.875rem; }
    .org-tree-row span, .org-empty { font-size: 0.82rem; opacity: 0.75; }

    /* Operations Dashboard: Unified Command Bar & Action Queue */
    .tsme-command,
    .tsme-queue {
        background: #ffffff;
        border: 1px solid #e1e9f3;
        border-radius: 16px;
        box-shadow: 0 1px 2px rgba(11, 27, 46, 0.04), 0 12px 28px -16px rgba(7, 34, 67, 0.12);
        overflow: hidden;
    }
    .dark .tsme-command,
    .dark .tsme-queue {
        background: #0f172a;
        border-color: rgba(51, 65, 85, 0.75);
        box-shadow: 0 12px 28px -16px rgba(0, 0, 0, 0.5);
    }
    .tsme-command-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem 1.5rem;
        padding: 1.35rem 1.5rem;
        border-bottom: 1px solid #e8eef6;
    }
    .dark .tsme-command-head {
        border-bottom-color: rgba(51, 65, 85, 0.7);
    }
    .tsme-command-title {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 700;
        letter-spacing: -0.025em;
        color: #0b1b2e;
    }
    .dark .tsme-command-title {
        color: #f1f5f9;
    }
    .tsme-command-summary {
        margin: 0.25rem 0 0;
        font-size: 0.9rem;
        color: #4e627a;
        max-width: 62ch;
    }
    .dark .tsme-command-summary {
        color: #94a3b8;
    }
    .tsme-command-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .tsme-cmd-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 0.45rem 1rem;
        border-radius: 10px;
        font-size: 0.86rem;
        font-weight: 650;
        text-decoration: none;
        transition: background-color 160ms ease, border-color 160ms ease, color 160ms ease;
    }
    .tsme-cmd-btn.is-primary {
        background: #00579b;
        color: #ffffff;
        border: 1px solid #00579b;
    }
    .tsme-cmd-btn.is-primary:hover {
        background: #073a6b;
        border-color: #073a6b;
    }
    .tsme-cmd-btn.is-secondary {
        background: #f5f8fc;
        color: #0b1b2e;
        border: 1px solid #d5e1ef;
    }
    .tsme-cmd-btn.is-secondary:hover {
        background: #e9f2fc;
        border-color: #00579b;
        color: #00579b;
    }
    .dark .tsme-cmd-btn.is-secondary {
        background: rgba(30, 41, 59, 0.9);
        color: #e2e8f0;
        border-color: rgba(71, 85, 105, 0.8);
    }
    .dark .tsme-cmd-btn.is-secondary:hover {
        border-color: #38bdf8;
        color: #7dd3fc;
    }
    .tsme-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
    .tsme-metric {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        padding: 1.15rem 1.5rem;
        text-decoration: none;
        border-right: 1px solid #e8eef6;
        transition: background-color 150ms ease;
    }
    .tsme-metric:last-child {
        border-right: none;
    }
    .tsme-metric:hover {
        background: #f7faff;
    }
    .dark .tsme-metric {
        border-right-color: rgba(51, 65, 85, 0.7);
    }
    .dark .tsme-metric:hover {
        background: rgba(30, 41, 59, 0.55);
    }
    .tsme-metric-label {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        font-size: 0.82rem;
        font-weight: 600;
        color: #5b7088;
    }
    .dark .tsme-metric-label {
        color: #94a3b8;
    }
    .tsme-metric-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        background: #94a3b8;
        flex-shrink: 0;
    }
    .tsme-metric.is-success .tsme-metric-dot { background: #10b981; }
    .tsme-metric.is-warning .tsme-metric-dot { background: #d97706; }
    .tsme-metric.is-danger .tsme-metric-dot { background: #e11d48; }
    .tsme-metric-value {
        font-size: 1.95rem;
        line-height: 1.1;
        font-weight: 750;
        letter-spacing: -0.035em;
        font-variant-numeric: tabular-nums;
        color: #0b1b2e;
    }
    .dark .tsme-metric-value {
        color: #f8fafc;
    }
    .tsme-metric.is-danger .tsme-metric-value { color: #be123c; }
    .tsme-metric.is-warning .tsme-metric-value { color: #b45309; }
    .dark .tsme-metric.is-danger .tsme-metric-value { color: #fb7185; }
    .dark .tsme-metric.is-warning .tsme-metric-value { color: #fbbf24; }
    .tsme-metric-detail {
        font-size: 0.8rem;
        color: #6b7f96;
    }
    .dark .tsme-metric-detail {
        color: #94a3b8;
    }

    /* Action Queue Panel */
    .tsme-queue {
        height: 100%;
        display: flex;
        flex-direction: column;
    }
    .tsme-queue-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1.2rem 1.35rem 1rem;
        border-bottom: 1px solid #e8eef6;
    }
    .dark .tsme-queue-head {
        border-bottom-color: rgba(51, 65, 85, 0.7);
    }
    .tsme-queue-title {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: #0b1b2e;
    }
    .dark .tsme-queue-title {
        color: #f1f5f9;
    }
    .tsme-queue-sub {
        margin: 0.2rem 0 0;
        font-size: 0.82rem;
        color: #64748b;
    }
    .dark .tsme-queue-sub {
        color: #94a3b8;
    }
    .tsme-queue-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 26px;
        height: 26px;
        padding: 0 0.5rem;
        border-radius: 999px;
        background: #edf5ff;
        color: #00579b;
        font-size: 0.8rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    .dark .tsme-queue-count {
        background: rgba(12, 116, 201, 0.24);
        color: #7dd3fc;
    }
    .tsme-queue-list {
        max-height: min(32rem, 65vh);
        overflow-y: auto;
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .tsme-queue-list li + li {
        border-top: 1px solid #eef3f9;
    }
    .dark .tsme-queue-list li + li {
        border-top-color: rgba(51, 65, 85, 0.6);
    }
    .tsme-queue-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.9rem 1.35rem;
        text-decoration: none;
        transition: background-color 150ms ease;
    }
    .tsme-queue-item:hover {
        background: #f7faff;
    }
    .dark .tsme-queue-item:hover {
        background: rgba(30, 41, 59, 0.55);
    }
    .tsme-queue-body {
        display: flex;
        flex-direction: column;
        gap: 0.18rem;
        min-width: 0;
    }
    .tsme-queue-item-title {
        font-size: 0.88rem;
        font-weight: 650;
        color: #0b1b2e;
    }
    .dark .tsme-queue-item-title {
        color: #f1f5f9;
    }
    .tsme-queue-item-meta {
        font-size: 0.8rem;
        color: #64748b;
        line-height: 1.4;
    }
    .dark .tsme-queue-item-meta {
        color: #94a3b8;
    }
    .tsme-queue-badge {
        flex-shrink: 0;
        padding: 0.2rem 0.6rem;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 650;
        white-space: nowrap;
    }
    .tsme-queue-badge.is-danger { background: #fef2f2; color: #be123c; }
    .tsme-queue-badge.is-warning { background: #fffbeb; color: #b45309; }
    .tsme-queue-badge.is-info { background: #edf5ff; color: #00579b; }
    .dark .tsme-queue-badge.is-danger { background: rgba(225, 29, 72, 0.18); color: #fda4af; }
    .dark .tsme-queue-badge.is-warning { background: rgba(217, 119, 6, 0.2); color: #fcd34d; }
    .dark .tsme-queue-badge.is-info { background: rgba(12, 116, 201, 0.24); color: #7dd3fc; }
    .tsme-queue-empty {
        margin: auto;
        padding: 2.25rem 1.5rem;
        text-align: center;
    }
    .tsme-queue-empty-title {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
        color: #0f766e;
    }
    .dark .tsme-queue-empty-title {
        color: #34d399;
    }
    .tsme-queue-empty-text {
        margin: 0.35rem 0 0;
        font-size: 0.84rem;
        color: #64748b;
    }
    .dark .tsme-queue-empty-text {
        color: #94a3b8;
    }

    @media (max-width: 1024px) {
        .tsme-metrics {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .tsme-metric {
            border-bottom: 1px solid #e8eef6;
        }
        .tsme-metric:nth-child(2n) {
            border-right: none;
        }
        .tsme-metric:nth-last-child(-n+2) {
            border-bottom: none;
        }
        .dark .tsme-metric {
            border-bottom-color: rgba(51, 65, 85, 0.7);
        }
    }
    @media (max-width: 600px) {
        .tsme-metrics {
            grid-template-columns: 1fr;
        }
        .tsme-metric {
            border-right: none;
            border-bottom: 1px solid #e8eef6;
        }
        .tsme-metric:last-child {
            border-bottom: none;
        }
    }
    @media (max-width: 639px) {
        .fi-header .fi-breadcrumbs:has(a[href*="/batch-training"]) {
            display: block;
            overflow-wrap: anywhere;
        }
        .fi-header .fi-breadcrumbs:has(a[href*="/batch-training"]) li:last-child {
            display: none;
        }
        .fi-header:has(a[href*="/batch-training"]) .fi-header-heading {
            overflow-wrap: anywhere;
        }
    }
</style>
