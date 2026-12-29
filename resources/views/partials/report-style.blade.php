<style>
    .db { --line: var(--gray-200); --card: #fff; --text: var(--gray-950); --muted: var(--gray-600); --bar: var(--primary-600); --danger: var(--danger-600); color: var(--text); min-width: 0; }
    .dark .db { --line: var(--gray-700); --card: var(--gray-900); --text: #fff; --muted: var(--gray-400); --danger: var(--danger-400); }
    .db a { color: inherit; }
    .db a:hover { text-decoration: underline; }
    .db .db-note a, .db a.db-note { text-decoration: underline; text-underline-offset: 3px; text-decoration-color: color-mix(in srgb, currentColor 40%, transparent); }
    .db .db-note a:hover, .db a.db-note:hover { color: var(--text); text-decoration-color: currentColor; }
    .db a:focus-visible, .db-col:focus-visible { outline: 2px solid var(--bar); outline-offset: 2px; border-radius: .25rem; }
    .db-filters { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
    .db-filters > * { flex: 0 1 14rem; }
    .db-body { display: grid; gap: 1rem; transition: opacity .15s; }
    .db-busy { opacity: .55; }
    .db-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 1rem; }
    .db-pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 1rem; }
    .db-card { background: var(--card); border: 1px solid var(--line); border-radius: .75rem; padding: 1.125rem 1.25rem; min-width: 0; }
    .db-label, .db-note { font-size: .8125rem; color: var(--muted); }
    .db-value { margin: .25rem 0; font-size: 1.5rem; line-height: 1.3; font-weight: 600; overflow-wrap: anywhere; }
    /* Mengecil mengikuti lebar kartu, supaya "Rp 404.000.000" tidak patah menjadi dua baris. */
    .db-tiles > .db-card { container-type: inline-size; }
    .db-tiles .db-value { font-size: clamp(1.125rem, 11.5cqi, 1.5rem); }
    .db-late { color: var(--danger); }
    .db-card h2 { margin: 0; font-size: .9375rem; font-weight: 600; }
    .db-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .25rem 1rem; margin-bottom: 1rem; }
    .db-stages { display: grid; gap: .875rem; }
    .db-row { display: flex; justify-content: space-between; gap: 1rem; font-size: .875rem; }
    .db-row > :first-child { overflow-wrap: anywhere; }
    .db-row > :last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .db-hbar { height: .625rem; margin-top: .3rem; background: var(--bar); border-radius: 0 4px 4px 0; min-width: 2px; }
    .db-hbar-none { visibility: hidden; }
    .db-trend { display: grid; }
    .db-col { position: relative; text-align: center; font-size: .75rem; }
    .db-plot { height: 10rem; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: .25rem; border-bottom: 1px solid var(--line); }
    .db-plot i { display: block; flex-shrink: 0; width: 1.5rem; background: var(--bar); border-radius: 4px 4px 0 0; }
    .db-col:hover i, .db-col:focus i { filter: brightness(1.12); }
    .db-month { padding-top: .375rem; font-weight: 500; }
    .db-tip { position: absolute; z-index: 5; bottom: calc(100% - 1rem); left: 50%; translate: -50% 0; padding: .375rem .625rem; white-space: nowrap; background: var(--gray-950); color: #fff; border-radius: .375rem; visibility: hidden; pointer-events: none; }
    .dark .db-tip { background: var(--gray-700); }
    .db-tip b { display: block; font-weight: 600; }
    .db-col:hover .db-tip, .db-col:focus .db-tip { visibility: visible; }
    .db-col:first-child .db-tip { left: 0; translate: none; }
    .db-col:last-child .db-tip { left: auto; right: 0; translate: none; }
    .db-scroll { overflow-x: auto; margin: 0 -1.25rem -1.125rem; }
    .db table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .db th, .db td { padding: .625rem .5rem; border-top: 1px solid var(--line); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .db th { font-size: .8125rem; font-weight: 500; color: var(--muted); white-space: normal; vertical-align: bottom; }
    .db th:first-child { text-align: left; padding-left: 1.25rem; }
    .db :is(th, td):last-child { padding-right: 1.25rem; }
    .db tbody th { font-size: .875rem; color: var(--text); min-width: 7rem; }
    .db-list > * { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .125rem 1rem; padding: .625rem 0; border-top: 1px solid var(--line); font-size: .875rem; }
    .db-list > :last-child { padding-bottom: 0; }
    .db-list > * > :first-child { flex: 1 1 14rem; min-width: 0; overflow-wrap: anywhere; }
    .db-start { padding: 2.5rem 1.25rem; text-align: center; }
    .db-start p { margin: .375rem 0 1.25rem; color: var(--muted); font-size: .875rem; }
    .db-start div { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
    .db-meter { height: .5rem; margin: .5rem 0; background: var(--line); border-radius: 4px; overflow: hidden; }
    .db-meter > i { display: block; height: 100%; background: var(--bar); border-radius: 4px; }
    .db tfoot :is(th, td) { font-weight: 600; color: var(--text); font-size: .875rem; }
</style>
