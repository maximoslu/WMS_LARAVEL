<style>
    .billing{display:grid;grid-template-columns:minmax(0,1fr);gap:1rem}
    .billing .surface-card{padding:clamp(.85rem,2vw,1.5rem)}
    .billing h1,.billing h2,.billing h3{margin:0 0 .45rem}
    .billing p{margin:.25rem 0 .75rem}
    .billing-hero{background:#102e41;color:#fff;border-radius:14px;padding:clamp(1rem,3vw,2rem)}
    .billing-hero a{color:#d3fbff}.billing-hero h1{font-size:clamp(1.55rem,3vw,2.25rem)}
    .billing-filter,.billing-actions,.billing-fields{display:flex;flex-wrap:wrap;gap:.8rem;align-items:end}
    .billing label{display:grid;gap:.25rem;font-weight:600;min-width:0}
    .billing input,.billing select,.billing textarea{min-height:42px;width:100%;max-width:100%;font:inherit;border:1px solid #acbac4;border-radius:7px;padding:.42rem .58rem;color:#153342;background:#fff}
    .billing textarea{resize:vertical;min-height:72px}
    .billing button,.billing .bill-button{min-height:42px;display:inline-flex;align-items:center;justify-content:center;padding:.5rem .85rem;border:1px solid #116b70;border-radius:7px;background:#116b70;color:#fff;font-weight:650;cursor:pointer;text-decoration:none}
    .billing button:disabled{opacity:.55;cursor:default}
    .bill-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:.75rem;margin:0}
    .bill-metrics div{background:#edf5f6;padding:.8rem 1rem;border-radius:9px}
    .bill-metrics dd{margin:.15rem 0 0;font-size:1.55rem;color:#103e46;font-weight:720}
    .bill-scroller{overflow-x:auto}.bill-table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
    .bill-table th,.bill-table td{padding:.62rem .5rem;border-bottom:1px solid #dfe7ed;text-align:left;vertical-align:top}
    .bill-table th{color:#244656}.bill-table small{display:block;color:#546a75;overflow-wrap:anywhere}
    .bill-table .money{text-align:right;white-space:nowrap}.bill-warning{color:#8f2f28}.bill-note{color:#546a75}
    .billing details>summary{cursor:pointer;font-weight:700;color:#19495b;padding:.35rem 0}
    .bill-admin{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(360px,100%),1fr));gap:1rem}.bill-admin form{display:grid;gap:.6rem;align-content:start}
    .bill-admin form button{justify-self:start}.billing .surface-card[role="status"],.billing .surface-card[role="alert"]{padding:.7rem 1rem}
    .billing-review-form{display:grid;gap:.55rem;min-width:12rem}
    .billing-review-form button{justify-self:start}
</style>
