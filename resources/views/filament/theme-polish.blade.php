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

    .fi-body:has(.training-dashboard) { background-image: none; }
    .training-dashboard {
        --paper: #fff;
        --ink: #11253c;
        --secondary: #50637b;
        --line: #dce5ef;
        --link: #005a9c;
        --hover: #f5faff;
        --late: #bc3544;
        --waiting: #985006;
        --gutter: clamp(1rem, 2vw, 1.5rem);
        font-variant-numeric: tabular-nums;
        color: var(--ink);
    }
    .dark .training-dashboard {
        --paper: #101b2e;
        --ink: #ecf3fc;
        --secondary: #acbed4;
        --line: #28394e;
        --link: #80c6ff;
        --hover: #16263d;
        --late: #ff949b;
        --waiting: #ffd082;
    }
    .training-dashboard .fi-header-subheading { color: var(--secondary); font-size: .9rem; }
    .training-dashboard .fi-page-header-main-ctn { gap: 1.25rem; }
    .training-dashboard .fi-wi-widget { min-width: 0; }
    .training-dashboard :is(.fi-ta-ctn, .dash-panel, .dash-metrics) {
        background: var(--paper);
        border: 1px solid var(--line) !important;
        border-radius: .75rem !important;
        box-shadow: none !important;
    }
    .training-dashboard :is(.dash-panel h2, .fi-ta-header-heading) {
        font-size: 1.05rem;
        line-height: 1.4;
        font-weight: 650;
        letter-spacing: -.02em;
        color: var(--ink);
    }
    .training-dashboard a:focus-visible { outline: 2px solid var(--link); outline-offset: -3px; }
    .dash-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        overflow: hidden;
    }
    .dash-metric {
        display: grid;
        align-content: start;
        padding: 1.15rem var(--gutter);
        color: var(--ink);
        font-size: .875rem;
        font-weight: 550;
        overflow-wrap: anywhere;
    }
    .dash-metric + .dash-metric { border-inline-start: 1px solid var(--line); }
    .dash-metric strong {
        font-size: 2rem;
        font-weight: 650;
        letter-spacing: -.04em;
        line-height: 1.2;
        margin-block: .35rem;
    }
    .dash-metric small, .dash-task small, .dash-row-label span, .dash-clear {
        color: var(--secondary);
        font-size: .8125rem;
        line-height: 1.5;
        font-weight: 400;
    }
    .dash-metric:last-child strong, .dash-task span { color: var(--link); }
    .dash-metric.is-warning strong, .dash-task.is-warning span { color: var(--waiting); }
    .dash-metric.is-danger strong, .dash-task.is-danger span { color: var(--late); }
    .dash-metric:hover, .dash-task:hover { background: var(--hover); }
    .dash-metric:hover > span, .dash-task:hover strong { text-decoration: underline; text-underline-offset: 3px; }

    .dash-panel { display: flex; flex-direction: column; height: 100%; overflow: hidden; }
    .dash-panel h2 { padding: 1.1rem var(--gutter); border-bottom: 1px solid var(--line); }
    .dash-row { padding: 1rem var(--gutter); }
    .dash-row + .dash-row, .dash-queue li + li { border-top: 1px solid var(--line); }
    .dash-row-label { display: flex; justify-content: space-between; gap: .75rem; align-items: baseline; }
    .dash-row-label strong, .dash-task strong { font-size: .9rem; font-weight: 600; overflow-wrap: anywhere; }
    .dash-row-label span { flex: none; }
    .dash-bar { display: flex; height: .625rem; overflow: hidden; border-radius: 3px; margin-block: .7rem; }
    .dash-progress .is-passed { --segment: #0869af; }
    .dash-progress .is-progress { --segment: #52b8c0; }
    .dash-progress .is-scheduled { --segment: #98a9c0; }
    .dash-progress .is-overdue { --segment: #e25452; }
    .dash-bar span, .dash-progress dt::before { background: var(--segment); }
    .dash-progress { container: progress / inline-size; }
    .dash-progress dl { display: flex; flex-wrap: wrap; gap: .35rem 1.15rem; font-size: .8rem; }
    .dash-progress dl div, .dash-progress dt { display: flex; align-items: center; gap: .375rem; }
    .dash-progress dt { color: var(--secondary); }
    .dash-progress dt::before { content: ""; width: .55rem; height: .55rem; border-radius: 2px; }
    .dash-progress dd { font-weight: 650; }
    @container progress (max-width: 29rem) {
        .dash-progress dl { display: grid; grid-template-columns: 1fr 1fr; }
        .dash-progress dd { margin-inline-start: auto; }
    }
    .dash-clear {
        display: flex;
        flex: 1;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 1.5rem;
        gap: .5rem;
    }
    .dash-clear svg { width: 1.25rem; flex: none; }
    .dash-queue ul { max-height: 24rem; overflow-y: auto; }
    .dash-task {
        display: grid;
        grid-template-columns: minmax(0,1fr) auto;
        column-gap: .75rem;
        row-gap: .2rem;
        padding: .95rem var(--gutter);
        overflow-wrap: anywhere;
    }
    .dash-task time { color: var(--link); }
    .dash-task time, .dash-task span { font-size: .78rem; font-weight: 650; }
    .dash-task svg { width: 1.125rem; grid-column: 2; grid-row: 1 / 4; align-self: center; color: var(--secondary); }
    .training-dashboard .fi-ta-header { padding-block: 1rem; }
    .training-dashboard .fi-ta-text-item { font-variant-numeric: tabular-nums; }
    .training-dashboard .fi-ta { container: batches / inline-size; }
    .training-dashboard .fi-ta .fi-ta-header { flex-direction: row; align-items: center; justify-content: space-between; }
    .training-dashboard .fi-ta .fi-ta-header .fi-ac { width: auto; }
    .training-dashboard .fi-ta .fi-ta-cell .fi-ta-text { padding-block: .75rem; }
    .training-dashboard .fi-ta .fi-ta-actions .fi-btn {
        background: transparent !important;
        color: var(--link) !important;
        min-width: 0;
        padding-inline: .5rem;
        transition: none !important;
    }
    .training-dashboard .fi-ta .fi-ta-actions .fi-btn:hover {
        background: var(--hover) !important;
        box-shadow: none !important;
        text-decoration: underline;
    }
    @container batches (max-width: 48rem) {
        .training-dashboard .fi-ta-table, .training-dashboard .fi-ta-table tbody { display: block; }
        .training-dashboard .fi-ta-table thead {
            position: absolute;
            inline-size: 1px;
            block-size: 1px;
            clip-path: inset(50%);
            overflow: hidden;
        }
        .training-dashboard .fi-ta-table .fi-ta-row {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .85rem .5rem;
            padding: 1rem var(--gutter);
            align-items: start;
        }
        .training-dashboard .fi-ta-table .fi-ta-cell {
            padding: 0;
            border: 0;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .training-dashboard .fi-ta-cell-title, .training-dashboard .fi-ta-cell:has(.fi-ta-actions) { grid-column: 1 / -1; }
        .training-dashboard .fi-ta-cell-scheduled-on::before { content: "Jadwal"; }
        .training-dashboard .fi-ta-cell-materials-summary::before { content: "Materi"; }
        .training-dashboard .fi-ta-cell-pass-summary::before { content: "Kelulusan"; }
        .training-dashboard .fi-ta-cell::before {
            display: block;
            margin-bottom: .18rem;
            font-size: .78rem;
            color: var(--secondary);
        }
        .training-dashboard .fi-ta .fi-ta-cell .fi-ta-text { padding: 0; white-space: normal; font-size: .82rem; }
        .training-dashboard .fi-ta .fi-ta-cell-title .fi-ta-text { font-size: .92rem; }
        .training-dashboard .fi-ta .fi-ta-actions { justify-content: start; gap: 1rem !important; }
        .training-dashboard .fi-ta .fi-ta-actions .fi-btn { padding-inline: 0; }
    }
    @container batches (max-width: 23rem) {
        .training-dashboard .fi-ta .fi-ta-header { padding-inline: var(--gutter); }
        .training-dashboard .fi-ta .fi-ta-header .fi-link { font-size: .8rem; }
        .training-dashboard .fi-ta .fi-ta-header-heading { font-size: .95rem; }
        .training-dashboard .fi-ta-table .fi-ta-row { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; }
        .training-dashboard .fi-ta-cell-scheduled-on { grid-column: 1 / -1; }
        .training-dashboard .fi-ta .fi-ta-cell-scheduled-on .fi-ta-text { display: flex; flex-wrap: wrap; gap: .5rem; align-items: baseline; }
    }
    @media (max-width: 760px) {
        .dash-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dash-metric { padding: .9rem; font-size: .8125rem; }
        .dash-metric:nth-child(odd) { border-inline-start: 0; }
        .dash-metric:nth-child(n+3) { border-top: 1px solid var(--line); }
        .dash-metric strong { font-size: 1.65rem; }
    }
    @media (max-width: 480px) {
        .training-dashboard .fi-header .fi-ac { gap: .5rem; }
        .training-dashboard .fi-header .fi-btn { font-size: .8rem; padding-inline: .65rem; }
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
