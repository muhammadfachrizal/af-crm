<style>
    /* CSS sendiri supaya tidak bergantung pada build Tailwind paket. */
    .crm-wa { display: grid; grid-template-columns: 22rem minmax(0, 1fr); height: calc(100vh - 7rem); min-height: 28rem; border: 1px solid var(--color-base-300); border-radius: .75rem; overflow: hidden; background: var(--color-base-100); }
    .crm-wa-list, .crm-wa-main { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
    .crm-wa-list { border-right: 1px solid var(--color-base-300); }
    .crm-wa-scroll { flex: 1; min-height: 0; overflow-y: auto; }
    .crm-wa-head { display: flex; align-items: center; gap: .5rem; padding: .6rem .75rem; border-bottom: 1px solid var(--color-base-300); }
    .crm-wa-row { display: flex; gap: .75rem; align-items: center; padding: .7rem .75rem; border-bottom: 1px solid var(--color-base-200); }
    .crm-wa-row:hover, .crm-wa-row.is-active { background: var(--color-base-200); }
    .crm-wa-empty { flex: 1; display: flex; align-items: center; justify-content: center; opacity: .6; padding: 2rem; text-align: center; }
    .crm-wa-back { display: none; }
    @media (max-width: 900px) {
        .crm-wa { grid-template-columns: minmax(0, 1fr); }
        .crm-wa.has-active .crm-wa-list, .crm-wa:not(.has-active) .crm-wa-main { display: none; }
        .crm-wa-back { display: inline-flex; }
    }
</style>
