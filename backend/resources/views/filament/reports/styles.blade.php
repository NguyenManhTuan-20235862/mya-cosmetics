<style>
    .mya-reports {
        --mya-ink: #302b31;
        --mya-muted: #746b73;
        --mya-line: #e9e0e2;
        --mya-input-border: #897780;
        --mya-amber: #986817;
        --mya-surface: #fffefd;
        --mya-soft: #faf5f3;
        --mya-rose: #9e4656;
        --mya-rose-soft: #f8e9eb;
        color: var(--mya-ink);
        display: grid;
        gap: 1.5rem;
    }
    .dark .mya-reports {
        --mya-ink: #f7f1f3;
        --mya-muted: #bdaeb5;
        --mya-line: #44363e;
        --mya-input-border: #a58f9b;
        --mya-amber: #d9a356;
        --mya-surface: #252027;
        --mya-soft: #30262d;
        --mya-rose: #f3a7b5;
        --mya-rose-soft: #453039;
    }
    .mya-reports *, .mya-reports *::before, .mya-reports *::after { box-sizing: border-box; }
    .mya-reports__sr-only {
        position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
        overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0;
    }
    .mya-reports__hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        padding: clamp(1.5rem, 3vw, 2.4rem);
        border-radius: 1.3rem;
        background: linear-gradient(118deg, #41212d 0%, #623641 56%, #8b5760 100%);
        color: #fff9f5;
        box-shadow: 0 16px 34px rgba(74, 35, 48, .13);
    }
    .mya-reports__hero::after {
        content: '';
        position: absolute;
        width: 22rem;
        height: 22rem;
        border: 1px solid rgba(255,255,255,.19);
        border-radius: 50%;
        right: -5rem;
        top: -13rem;
        box-shadow: 0 0 0 3.4rem rgba(255,255,255,.035), 0 0 0 6.8rem rgba(255,255,255,.025);
        z-index: -1;
        pointer-events: none;
    }
    .mya-reports__hero-inner { display: flex; align-items: end; justify-content: space-between; gap: 1.5rem; flex-wrap: wrap; }
    .mya-reports__eyebrow { display: block; font-size: .69rem; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; }
    .mya-reports__hero .mya-reports__eyebrow { color: #f1c5cc; }
    .mya-reports__hero :is(h1, h2) { margin: .55rem 0 .5rem; font-family: inherit; font-size: clamp(1.65rem, 3vw, 2.45rem); font-weight: 650; line-height: 1.35; letter-spacing: normal; }
    .mya-reports__hero p { max-width: 38rem; color: #f3dfe3; font-size: .91rem; line-height: 1.65; }
    .mya-reports__hero-link {
        display: inline-flex; align-items: center; gap: .55rem; flex: none;
        padding: .72rem 1rem; border: 1px solid rgba(255,255,255,.46); border-radius: .65rem;
        color: white; font-size: .84rem; font-weight: 700; text-decoration: none;
        background: rgba(255,255,255,.08); transition: background .18s, transform .18s;
    }
    .mya-reports__hero-link:hover { background: rgba(255,255,255,.18); transform: translateY(-1px); }
    .mya-reports__section { display: grid; gap: 1rem; }
    .mya-reports__section-heading { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
    .mya-reports__section-heading h2 { margin: 0; font-family: inherit; font-size: 1.45rem; font-weight: 600; line-height: 1.4; letter-spacing: normal; }
    .mya-reports__section-heading p, .mya-reports__hint { margin: 0; color: var(--mya-muted); font-size: .8rem; line-height: 1.5; }
    .mya-reports__grid { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: .8rem; }
    .mya-reports__grid--three { grid-template-columns: repeat(3, minmax(0,1fr)); }
    .mya-reports__grid--two { grid-template-columns: repeat(2, minmax(0,1fr)); }
    .mya-reports__card, .mya-reports__stat, .mya-reports__panel {
        background: var(--mya-surface); border: 1px solid var(--mya-line); border-radius: 1rem;
        box-shadow: 0 4px 18px rgba(66, 32, 45, .035);
    }
    .mya-reports__stat { display: grid; gap: .6rem; padding: 1.05rem 1.15rem; text-decoration: none; color: var(--mya-ink); min-width: 0; transition: border-color .18s, transform .18s, box-shadow .18s; }
    a.mya-reports__stat:hover { border-color: var(--mya-rose); transform: translateY(-2px); box-shadow: 0 8px 22px rgba(66, 32, 45, .09); }
    .mya-reports__stat-top { display: flex; align-items: center; justify-content: space-between; gap: .6rem; }
    .mya-reports__stat-label { color: var(--mya-muted); font-size: .82rem; line-height: 1.35; }
    .mya-reports__stat-value { font-family: inherit; font-size: clamp(1.55rem, 2.7vw, 2rem); font-weight: 600; line-height: 1.3; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .mya-reports__stat-foot { color: var(--mya-muted); font-size: .73rem; }
    .mya-reports__dot { width: .52rem; height: .52rem; flex: none; border-radius: 50%; background: #bb8a6d; }
    .mya-reports__dot--rose { background: #c86c78; }
    .mya-reports__dot--green { background: #6c9b82; }
    .mya-reports__dot--amber { background: #d4a24e; }
    .mya-reports__card { padding: 1.2rem; }
    .mya-reports__card-title { margin: 0 0 .85rem; font-weight: 750; font-size: .86rem; }
    .mya-reports__status-list { display: grid; gap: .7rem; }
    .mya-reports__status-list a { display: flex; justify-content: space-between; gap: .75rem; color: var(--mya-muted); font-size: .85rem; text-decoration: none; }
    .mya-reports__status-list a:hover { color: var(--mya-rose); }
    .mya-reports__status-list a, a.mya-reports__rank-row { min-height: 2.75rem; align-items: center; }
    .mya-reports__status-list strong { color: var(--mya-ink); font-variant-numeric: tabular-nums; }
    .mya-reports__filter { display: flex; align-items: end; flex-wrap: wrap; gap: .8rem; padding: 1rem 1.1rem; border: 1px solid var(--mya-line); border-radius: .95rem; background: var(--mya-soft); }
    .mya-reports__field { display: grid; gap: .35rem; min-width: 0; color: var(--mya-ink); font-size: .81rem; font-weight: 650; }
    .mya-reports__field input, .mya-reports__field select, .mya-reports__field textarea {
        width: 100%; min-height: 2.6rem; padding: .55rem .75rem;
        border: 1px solid var(--mya-input-border); border-radius: .6rem;
        background: var(--mya-surface); color: var(--mya-ink); font-family: inherit; font-size: .88rem; font-weight: 400; line-height: 1.4;
    }
    .mya-reports__field textarea { min-height: 5.5rem; resize: vertical; }
    .mya-reports__field input:focus, .mya-reports__field select:focus, .mya-reports__field textarea:focus { border-color: var(--mya-rose); box-shadow: 0 0 0 3px var(--mya-rose-soft); }
    .mya-reports__field :is(input, select, textarea):focus-visible { outline: 2px solid var(--mya-rose); outline-offset: 2px; }
    .mya-reports__filter-scope { flex-basis: 100%; }
    .mya-reports__quick-ranges { display: flex; flex-wrap: wrap; gap: .5rem; }
    .mya-reports__quick-ranges button, .mya-reports__filter button, .mya-reports__form button { min-height: 2.75rem; }
    .mya-reports__field--date { width: min(100%, 11.5rem); }
    .mya-reports__field--wide { width: 100%; }
    .mya-reports__error { color: #b32638; font-size: .8rem; font-weight: 650; }
    .dark .mya-reports__error { color: #ffadb9; }
    .mya-reports__finance { padding: 1.25rem 1.35rem; border: 1px solid #d9a7ae; border-radius: 1rem; background: linear-gradient(135deg, #f9e7e8, #fff8f4); }
    .dark .mya-reports__finance { background: linear-gradient(135deg, #412b35, #35272f); border-color: #66424e; }
    .mya-reports__finance .mya-reports__stat-value { display: block; margin: .55rem 0; color: #7d3545; font-size: clamp(2rem, 4vw, 2.8rem); }
    .dark .mya-reports__finance .mya-reports__stat-value { color: #ffbcc5; }
    .mya-reports__finance p { margin: 0; color: var(--mya-muted); font-size: .78rem; line-height: 1.45; }
    .mya-reports__pill { display: inline-flex; align-items: center; gap: .4rem; padding: .37rem .6rem; border-radius: 999px; background: var(--mya-rose-soft); color: var(--mya-rose); font-size: .73rem; font-weight: 750; }
    .mya-reports__pill--error { background: #fae5e7; color: #a2273b; }
    .dark .mya-reports__pill--error { background: #4b3039; color: #ffbac5; }
    .mya-reports__panel { padding: 1.15rem 1.2rem; min-width: 0; }
    .mya-reports__table-wrap { overflow-x: auto; }
    .mya-reports__table { width: 100%; border-collapse: collapse; text-align: left; font-size: .83rem; }
    .mya-reports__table th { padding: .7rem .45rem; color: var(--mya-muted); font-size: .7rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; white-space: nowrap; }
    .mya-reports__table td { padding: .75rem .45rem; border-top: 1px solid var(--mya-line); font-variant-numeric: tabular-nums; }
    .mya-reports__table td:last-child, .mya-reports__table th:last-child { text-align: right; }
    .mya-reports__bar { display: block; width: min(10rem,100%); height: .28rem; margin-top: .45rem; overflow: hidden; border-radius: 999px; background: var(--mya-rose-soft); }
    .mya-reports__bar-fill { display: block; height: 100%; border-radius: inherit; background: var(--mya-rose); }
    .mya-reports__chart-head { display: flex; align-items: baseline; justify-content: space-between; gap: .6rem 1rem; flex-wrap: wrap; margin-bottom: .8rem; }
    .mya-reports__chart-head .mya-reports__card-title { margin: 0; }
    .mya-reports__legend { display: flex; flex-wrap: wrap; gap: .55rem 1rem; margin-bottom: 1rem; }
    .mya-reports__legend-item { display: inline-flex; align-items: center; gap: .35rem; color: var(--mya-muted); font-size: .75rem; }
    .mya-reports__legend-item i { width: .65rem; height: .65rem; border-radius: .18rem; }
    .mya-reports__key--new, .mya-reports__column--new { background: #a84b61; }
    .mya-reports__key--confirmed, .mya-reports__column--confirmed { background: var(--mya-amber); }
    .mya-reports__key--delivered, .mya-reports__column--delivered { background: #57967e; }
    .mya-reports__key--returned, .mya-reports__column--returned { background: #7c85ad; }
    .mya-reports__chart-scroll { overflow-x: auto; padding-bottom: .45rem; scrollbar-width: thin; }
    .mya-reports__column-chart {
        display: grid; grid-template-columns: repeat(var(--mya-chart-columns), minmax(2.65rem,1fr));
        width: 100%;
        height: 12.5rem; gap: .2rem;
        background: repeating-linear-gradient(to top, var(--mya-line) 0 1px, transparent 1px 25%);
    }
    .mya-reports__column-group { display: grid; grid-template-rows: minmax(0,1fr) 1.6rem; justify-items: center; min-width: 0; }
    .mya-reports__column-set { display: flex; align-items: end; justify-content: center; width: 100%; gap: 2px; border-bottom: 1px solid var(--mya-line); }
    .mya-reports__column { width: min(22%, .72rem); min-height: 0; border-radius: .2rem .2rem 0 0; }
    .mya-reports__chart-tick { align-self: center; color: var(--mya-muted); font-size: .75rem; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .mya-reports__line-scale { margin-bottom: .25rem; color: var(--mya-muted); font-size: .72rem; font-variant-numeric: tabular-nums; }
    .mya-reports__line-chart { min-width: 100%; }
    .mya-reports__line-chart svg { display: block; width: 100%; height: auto; }
    .mya-reports__gridline { stroke: var(--mya-line); stroke-width: 1; stroke-dasharray: 3 4; }
    .mya-reports__area { fill: var(--mya-rose-soft); opacity: .9; }
    .mya-reports__line { fill: none; stroke: var(--mya-rose); stroke-width: 2.5; stroke-linejoin: round; stroke-linecap: round; }
    .mya-reports__point { fill: var(--mya-surface); stroke: var(--mya-rose); stroke-width: 2; }
    .mya-reports__line-labels { display: grid; margin-top: -.1rem; }
    .mya-reports__line-labels span { overflow: hidden; color: var(--mya-muted); font-size: .75rem; text-align: center; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .mya-reports__rank-chart { display: grid; gap: .65rem; margin: .4rem 0 1rem; }
    .mya-reports__rank-chart--expiry { margin-top: 1.3rem; }
    .mya-reports__rank-row { display: grid; grid-template-columns: minmax(5.5rem, 8.5rem) minmax(3rem,1fr) minmax(1.5rem,auto); align-items: center; gap: .65rem; color: var(--mya-ink); font-size: .78rem; text-decoration: none; }
    a.mya-reports__rank-row:hover .mya-reports__rank-name { color: var(--mya-rose); text-decoration: underline; }
    .mya-reports__rank-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mya-reports__rank-track { display: block; height: .68rem; overflow: hidden; border-radius: 999px; background: var(--mya-rose-soft); }
    .mya-reports__rank-fill { display: block; height: 100%; border-radius: inherit; background: var(--mya-rose); }
    .mya-reports__rank-fill--amber { background: var(--mya-amber); }
    .mya-reports__rank-fill--rose { background: #a84b61; }
    .mya-reports__rank-row strong { min-width: 1.5rem; text-align: right; font-variant-numeric: tabular-nums; }
    .mya-reports__empty { padding: 1.4rem; border: 1px dashed var(--mya-line); border-radius: .8rem; background: var(--mya-soft); color: var(--mya-muted); text-align: center; font-size: .85rem; }
    .mya-reports__form-grid { display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(15rem, .8fr); gap: 1.2rem; align-items: start; }
    .mya-reports__form { display: grid; gap: 1.2rem; }
    .mya-reports__form-step { display: grid; gap: .75rem; }
    .mya-reports__step-head { display: flex; align-items: center; gap: .7rem; font-size: .9rem; font-weight: 750; }
    .mya-reports__step-number { display: inline-grid; place-items: center; flex: none; width: 1.7rem; height: 1.7rem; border-radius: 50%; background: var(--mya-rose-soft); color: var(--mya-rose); font-size: .7rem; }
    .mya-reports__form-row { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .8rem; }
    .mya-reports__divider { border-top: 1px solid var(--mya-line); }
    .mya-reports__aside { background: var(--mya-soft); }
    .mya-reports__aside ul { margin: .6rem 0 0; padding-left: 1.1rem; color: var(--mya-muted); font-size: .81rem; line-height: 1.75; }
    .mya-reports__file-list { display: grid; gap: .7rem; }
    .mya-reports__file { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .85rem; padding: .9rem 1rem; border: 1px solid var(--mya-line); border-radius: .8rem; background: var(--mya-surface); }
    .mya-reports__file-info { min-width: 0; display: grid; gap: .3rem; }
    .mya-reports__file-info strong { font-size: .87rem; }
    .mya-reports__file-info small { color: var(--mya-muted); font-size: .75rem; }
    .mya-reports__download { display: inline-flex; align-items: center; gap: .4rem; padding: .52rem .75rem; border-radius: .55rem; background: var(--mya-rose); color: white; font-size: .78rem; font-weight: 750; text-decoration: none; }
    .mya-reports__download:hover { filter: brightness(1.08); }
    .dark .mya-reports__download { color: #33232a; }
    .mya-reports a:focus-visible, .mya-reports button:focus-visible { outline: 3px solid var(--mya-rose); outline-offset: 3px; }
    @media (max-width: 1050px) { .mya-reports__grid { grid-template-columns: repeat(2,minmax(0,1fr)); } .mya-reports__form-grid { grid-template-columns: 1fr; } }
    @media (max-width: 620px) { .mya-reports__grid, .mya-reports__grid--two, .mya-reports__grid--three, .mya-reports__form-row { grid-template-columns: 1fr; } .mya-reports__hero { padding: 1.4rem; } .mya-reports__field--date { width: 100%; } .mya-reports__filter .mya-reports__field { flex: 1 1 100%; } .mya-reports__rank-row { grid-template-columns: minmax(4.5rem,6.5rem) minmax(2rem,1fr) auto; gap: .4rem; } }
    @media (prefers-reduced-motion: reduce) { .mya-reports a { transition: none; } }
</style>
