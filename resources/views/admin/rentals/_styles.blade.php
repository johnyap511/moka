@push('styles')
<style>
.rt-sub{font-size:12px;color:var(--text-secondary)}
.rt-pad{padding:18px 20px}
.rt-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
@media (max-width:1000px){.rt-two{grid-template-columns:minmax(0,1fr)}}
.rt-bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.rt-bar .form-input,.rt-bar .form-select{width:auto}
.rt-list{width:100%;border-collapse:collapse;font-size:13px}
/* The two lists on top sit side by side: they must fit their card, so the Record button is never pushed out of sight. */
.rt-two .rt-list{min-width:0!important}
.rt-two .rt-list th,.rt-two .rt-list td{padding-left:10px;padding-right:10px}
.rt-two .rt-list th:first-child,.rt-two .rt-list td:first-child{padding-left:20px}
.rt-list th{white-space:nowrap}
.rt-list td{padding:9px 14px;border-bottom:1px solid var(--border);vertical-align:top}
.rt-list tr:last-child td{border-bottom:none}
.rt-num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
.rt-name{font-weight:600;color:var(--text);text-decoration:none}
.rt-name:hover{text-decoration:underline}
.rt-none{padding:18px 20px;font-size:13px;color:var(--text-secondary)}
/* The month grid: one row per tenancy, January to December. Each cell says its state in words, not by colour alone. */
.rt-grid{width:100%;min-width:940px!important;border-collapse:separate;border-spacing:0;font-size:12px}
.rt-grid th,.rt-grid td{padding:6px 3px;border-bottom:1px solid var(--border);text-align:center;white-space:nowrap}
.rt-grid th:first-child,.rt-grid td:first-child{text-align:left;position:sticky;left:0;background:var(--surface);z-index:1;min-width:170px;max-width:240px;white-space:normal;padding-left:14px}
.rt-grid td.rt-num,.rt-grid th.rt-num{text-align:right;padding-right:8px}
.rt-grid th:last-child,.rt-grid td:last-child{padding-right:12px}
.rt-cell{display:block;border-radius:6px;padding:5px 2px;min-width:52px;line-height:1.25;text-decoration:none;font-weight:600}
.rt-cell small{display:block;font-weight:500;font-size:10.5px}
.rt-paid{background:#d1fae5;color:#065f46}
.rt-overdue{background:#fee2e2;color:#991b1b}
.rt-soon{background:#fff7ed;color:#c2410c}
.rt-later{background:#fff;color:#6b7280;border:1px dashed var(--border);font-weight:500}
.rt-extra{background:#eff6ff;color:#1d4ed8}
.rt-out{background:#f3f4f6;color:#9ca3af;font-weight:400}
.rt-key{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:12px;color:var(--text-secondary)}
.rt-key .rt-cell{display:inline-block;min-width:0;padding:2px 8px}
.rt-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px 20px}
.rt-facts div span{display:block;font-size:11.5px;color:var(--text-secondary);margin-bottom:2px}
.rt-facts div b{font-size:14px;font-weight:600;word-break:break-word}
.rt-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 18px}
.rt-form .rt-wide{grid-column:1 / -1}
@media (max-width:760px){.rt-form{grid-template-columns:minmax(0,1fr)}}
.rt-hint{font-size:12px;color:var(--text-secondary);margin-top:4px}
.rt-void{color:#9ca3af;text-decoration:line-through}
details.rt-more summary{cursor:pointer;font-size:12px;color:var(--text-secondary)}
details.rt-more[open] summary{margin-bottom:8px}
</style>
@endpush
