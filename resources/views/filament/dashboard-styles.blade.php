<style>
/* Dashboard: local palette for the Filament panels that share these widgets. */
.fi-body:has(.training-dashboard) {
    background: #f6f8fb;
}
.training-dashboard {
    --paper: #fff;
    --ink: #15243a;
    --secondary: #57677d;
    --line: #e1e6ed;
    --hover: #f4f8fe;
    --link: #075eb1;
    --gutter: clamp(1rem, 1.55vw, 1.4rem);
    --gap: 1.125rem;
    --pass: #146bda;
    --ongoing: #45bdb3;
    --future: #b8c8df;
    --late: #e86b5a;
    color: var(--ink);
    font-variant-numeric: tabular-nums;
    container: dashboard / inline-size;
}
.dark .fi-body:has(.training-dashboard) { background: #0c1320; }
.dark .training-dashboard {
    --paper: #131e2e;
    --ink: #f1f5fb;
    --secondary: #afc0d4;
    --line: #2a394f;
    --hover: #1a2a41;
    --link: #86c6ff;
    --pass: #579cf8;
    --ongoing: #51cabe;
    --future: #7184a1;
    --late: #fa8474;
}

.training-dashboard .fi-page-header-main-ctn,
.training-dashboard .fi-sc:has(.dash-metrics) { gap: var(--gap); }
.training-dashboard .fi-header-heading { font-size: 1.8rem; line-height: 1.2; }
.training-dashboard .fi-header-subheading { font-size: .88rem; color: var(--secondary); margin-top: .28rem; }
.training-dashboard .fi-header .fi-btn { min-height: 2.45rem; padding-inline: .9rem; }
.training-dashboard .fi-wi-widget { min-width: 0; }
.training-dashboard :is(.dash-metric, .dash-panel, .fi-ta-ctn) {
    background: var(--paper);
    border: 1px solid var(--line) !important;
    border-radius: 14px !important;
    box-shadow: 0 1px 3px #10263c06, 0 2px 5px #10263c03 !important;
}
.training-dashboard :is(a, button):focus-visible { outline: 2px solid var(--link); outline-offset: -3px; }
.training-dashboard :is(.dash-panel h2, .fi-ta-header-heading) {
    font-size: 1.04rem;
    font-weight: 650;
    line-height: 1.4;
    letter-spacing: -.025em;
    color: var(--ink);
}
.training-dashboard :is(.dash-metric, .dash-task, .dash-switch button) {
    transition: background-color .15s, border-color .15s, color .15s;
}
.dash-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: var(--gap);
}
.dash-metric {
    --accent: var(--link);
    padding: 1.05rem var(--gutter) 1.15rem;
    display: flex;
    flex-direction: column;
    align-items: start;
    gap: .36rem;
    font-size: .88rem;
    min-width: 0;
    color: var(--ink);
}
.dash-metric:nth-child(2), .dash-task.is-warning { --accent: #a45b07; }
.dash-metric:nth-child(3), .dash-task.is-danger { --accent: #c53846; }
.dash-metric:nth-child(4) { --accent: #007c6e; }
.dark :is(.dash-metric:nth-child(2), .dash-task.is-warning) { --accent: #f3b76e; }
.dark :is(.dash-metric:nth-child(3), .dash-task.is-danger) { --accent: #ff98a4; }
.dark .dash-metric:nth-child(4) { --accent: #73ddca; }
.dash-metric-name {
    display: flex;
    align-items: center;
    width: 100%;
    gap: .6rem;
    font-weight: 550;
    line-height: 1.3;
}
.dash-metric-name svg:first-child {
    width: 2rem; height: 2rem; flex: none; padding: .36rem;
    border-radius: .55rem;
    color: var(--accent);
    background: color-mix(in srgb, var(--accent) 9%, transparent);
}
.dash-metric-name svg:last-child {
    margin-inline-start: auto;
    width: .96rem;
    flex: none;
    color: var(--secondary);
}
.dash-metric strong {
    margin-top: auto;
    padding-top: .26rem;
    font-size: 2.08rem;
    line-height: 1.15;
    font-weight: 660;
    letter-spacing: -.045em;
}
.dash-metric small, .dash-task small, .dash-row-label span, .dash-clear {
    color: var(--secondary);
    font-size: .8rem;
    line-height: 1.45;
}
.training-dashboard .dash-metric:hover {
    border-color: color-mix(in srgb, var(--accent) 48%, var(--line)) !important;
}
.dash-metric:hover svg:last-child { color: var(--accent); }

.dash-panel { display: flex; flex-direction: column; min-width: 0; height: 100%; overflow: hidden; }
.dash-panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .7rem;
    padding: .86rem var(--gutter);
    min-height: 4rem;
}
.dash-switch {
    flex: none;
    display: flex;
    background: var(--hover);
    padding: 3px;
    border: 1px solid var(--line);
    border-radius: 9px;
}
.dash-switch button {
    cursor: pointer;
    padding: .42rem .56rem;
    border-radius: 6px;
    color: var(--secondary);
}
.dash-switch button:hover { color: var(--link); }
.dash-switch button[aria-pressed="true"] {
    color: var(--link);
    background: var(--paper);
    box-shadow: 0 1px 4px #15243a26;
}
.dash-switch svg { width: 1.06rem; height: 1.06rem; }
.dash-progress { container: progress / inline-size; }
.dash-progress .is-passed { --segment: var(--pass); }
.dash-progress .is-progress { --segment: var(--ongoing); }
.dash-progress .is-scheduled { --segment: var(--future); }
.dash-progress .is-overdue { --segment: var(--late); }
.dash-legend {
    display: flex;
    flex-wrap: wrap;
    gap: .45rem 1rem;
    padding: 0 var(--gutter) .95rem;
    color: var(--secondary);
    font-size: .78rem;
}
.dash-legend li, .dash-progress dt { display: flex; align-items: center; gap: .38rem; }
.dash-legend li::before, .dash-progress dt::before {
    content: "";
    border-radius: 3px;
    width: .6rem;
    height: .6rem;
    background: var(--segment);
    flex: none;
}
.dash-series { padding: .25rem var(--gutter) 1rem; }
.dash-row { padding-block: .6rem; }
.dash-row-label {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: .8rem;
    margin-bottom: .45rem;
}
.dash-row-label strong, .dash-task strong { font-size: .875rem; font-weight: 600; line-height: 1.4; overflow-wrap: anywhere; }
.dash-row-label span { flex: none; }
.dash-bar { display: flex; height: .76rem; gap: 2px; }
.dash-bar > span { flex-basis: 0; min-width: 1px; background: var(--segment); border-radius: 3px; }
.dash-progress:not([data-mode="detail"]) dl {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
}
.dash-progress[data-mode="detail"] :is(.dash-legend, .dash-bar) { display: none; }
.dash-progress[data-mode="detail"] .dash-row + .dash-row { border-top: 1px solid var(--line); }
.dash-progress[data-mode="detail"] dl { display: grid; grid-template-columns: repeat(4, 1fr); gap: .5rem; }
.dash-progress dt { font-size: .76rem; color: var(--secondary); }
.dash-progress dd { font-size: .97rem; font-weight: 600; }
@container progress (max-width: 28rem) {
    .dash-progress[data-mode="detail"] dl, .dash-legend { display: grid; grid-template-columns: repeat(2, 1fr); }
    .dash-progress dl div { display: flex; align-items: baseline; justify-content: space-between; gap: .25rem; }
    .dash-progress dd { font-size: .81rem; }
    .dash-row-label { flex-wrap: wrap; gap: .15rem .6rem; }
}
.dash-queue .dash-panel-head { border-bottom: 1px solid var(--line); }
.dash-count {
    background: var(--hover);
    border: 1px solid var(--line);
    color: var(--secondary);
    border-radius: 7px;
    font-size: .8rem;
    font-weight: 600;
    padding: .08rem .52rem;
}
.dash-clear { flex: 1; display: grid; align-content: center; justify-items: center; gap: .65rem; text-align: center; min-height: 11rem; padding: 1.5rem; }
.dash-clear svg { width: 2.2rem; color: var(--secondary); }
.dash-queue ul { max-height: 27rem; overflow-y: auto; }
.dash-queue li + li { border-top: 1px solid var(--line); }
.dash-task {
    --accent: var(--link);
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    padding: .96rem var(--gutter);
    gap: .24rem 1rem;
    align-items: start;
}
.dash-task small { overflow-wrap: anywhere; }
.dash-task > svg { width: 1.08rem; grid-column: 2; grid-row: 1 / 4; align-self: center; color: var(--secondary); }
.dash-task:hover { background: var(--hover); }
.dash-task:hover :is(strong,svg) { color: var(--link); }
.dash-task time, .dash-task span {
    color: var(--accent);
    font-size: .76rem;
    font-weight: 650;
    width: fit-content;
}
.dash-task span {
    background: color-mix(in srgb, var(--accent) 9%, transparent);
    border-radius: 6px;
    padding: .13rem .45rem;
    margin-bottom: .14rem;
}
.dash-task span::before {
    content: "";
    display: inline-block;
    width: .4rem;
    height: .4rem;
    margin-right: .35rem;
    vertical-align: .09rem;
    border-radius: 50%;
    background: currentColor;
}
.training-dashboard .fi-ta { container: batches / inline-size; }
.training-dashboard .fi-ta .fi-ta-header { flex-direction: row; align-items: center; justify-content: space-between; padding-block: 1rem; }
.training-dashboard .fi-ta .fi-ta-header .fi-ac { width: auto; }
.training-dashboard .fi-ta .fi-ta-cell .fi-ta-text { padding-block: .85rem; font-variant-numeric: tabular-nums; }
.training-dashboard .fi-ta .fi-ta-table thead { background: var(--hover); }
.training-dashboard .fi-ta .fi-ta-header-cell-label { color: var(--secondary); font-weight: 550; }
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
@container dashboard (min-width: 51.01rem) and (max-width: 61rem) {
    .dash-metrics { gap: .85rem; }
    .dash-metric { padding: 1rem; }
    .dash-metric-name { gap: .5rem; font-size: .83rem; }
    .dash-metric-name svg:last-child { display: none; }
}
@container dashboard (max-width: 51rem) {
    .dash-metrics { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .dash-metric { padding: 1rem; }
}
@container dashboard (max-width: 33rem) {
    .training-dashboard .fi-page-header-main-ctn { gap: .75rem; }
    .dash-metrics { gap: .75rem; }
    .dash-metric { padding: .85rem; gap: .3rem; }
    .dash-metric-name { font-size: .82rem; flex-wrap: wrap; gap: .4rem; }
    .dash-metric-name span { flex: 1 1 5rem; overflow-wrap: anywhere; }
    .dash-metric-name svg:first-child { width: 1.65rem; height: 1.65rem; padding: .28rem; }
    .dash-metric-name svg:last-child { display: none; }
    .dash-metric strong { font-size: 1.7rem; padding-top: .12rem; }
    .dash-metric small { font-size: .76rem; }
    .training-dashboard .fi-header .fi-btn { font-size: .81rem; padding-inline: .75rem; }
    .training-dashboard .fi-header .fi-ac { gap: .5rem; flex-wrap: wrap; }
}
@container dashboard (max-width: 19.5rem) {
    .dash-metric-name svg:first-child { display: none; }
}
@media (prefers-reduced-motion: reduce) {
    .training-dashboard :is(.dash-metric, .dash-task, .dash-switch button) { transition: none; }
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
        padding: .86rem var(--gutter);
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
</style>
