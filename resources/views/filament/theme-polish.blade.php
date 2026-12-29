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

@include('filament.dashboard-styles')
