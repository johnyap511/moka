{{-- Shared top of the three Loyalty pages: styles, the on/off notice and the tabs. --}}
@push('styles')
<style>
.ly-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.ly-off{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.ly-dots{display:inline-flex;gap:4px;vertical-align:middle}
.ly-dot{width:14px;height:14px;border-radius:50%;border:1.5px dashed #cbd5e1;background:#fff}
.ly-dot.on{border:0;background:#0f766e}
.ly-dot.gift{border-radius:4px;border-color:#F36523}.ly-dot.gift.on{background:#F36523}
.ly-table{width:100%;border-collapse:collapse;font-size:14px}
.ly-table th{text-align:left;font-size:12px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.04em;padding:10px 14px;border-bottom:1px solid #e5e7eb;white-space:nowrap}
.ly-table td{padding:11px 14px;border-bottom:1px solid #f1f5f9;vertical-align:top}
.ly-table tr:last-child td{border-bottom:0}
.ly-sub{font-size:12.5px;color:#6b7280;margin-top:2px}
.ly-pad{padding:18px 20px}
.ly-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-bottom:16px}
.ly-msg{width:100%;min-height:190px;font-family:inherit;font-size:14px;line-height:1.5;padding:12px;border:1px solid #e5e7eb;border-radius:8px;background:#f9fafb;color:#111827;resize:vertical}
.ly-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.ly-row.ly-nowrap{flex-wrap:nowrap;white-space:nowrap}
.ly-why{font-size:13px;color:#b45309;margin-top:6px}
.ly-ok{font-size:13px;color:#166534;margin-top:6px}
.ly-steps{margin:0;padding-left:20px;font-size:14px;line-height:1.65;color:#374151}
.ly-stay{border:1px solid #e5e7eb;border-radius:10px;padding:14px 16px;margin-top:12px}
.ly-stay h3{margin:0 0 2px;font-size:15px}
.ly-check{display:flex;gap:8px;align-items:flex-start;font-size:13.5px;margin:10px 0}
.ly-check input{margin-top:3px}
.ly-num{font-size:28px;font-weight:700;line-height:1.1;color:#111827}
@media (max-width:700px){.ly-table th:nth-child(n+5),.ly-table td:nth-child(n+5){display:none}}
</style>
@endpush

@if(!$on)
<div class="alert alert-warning ly-off">
    <span><strong>The loyalty card is switched off.</strong> Nothing is counted and guest links show "not available".</span>
    @if(admin_can('loyalty.override'))
    <form method="post" action="/admin/loyalty/switch">@csrf<input type="hidden" name="on" value="1"><button class="btn btn-primary btn-sm">Switch on</button></form>
    @endif
</div>
@endif

<div class="ly-tabs">
    <a href="/admin/loyalty" class="btn btn-sm {{ $tab === 'cards' ? 'btn-primary' : 'btn-secondary' }}">Cards</a>
    <a href="/admin/loyalty/test" class="btn btn-sm {{ $tab === 'test' ? 'btn-primary' : 'btn-secondary' }}">Test group</a>
    @if(admin_can('finance.view') || admin_can('loyalty.view'))
    <a href="/admin/loyalty/free-nights" class="btn btn-sm {{ $tab === 'free' ? 'btn-primary' : 'btn-secondary' }}">Free nights (Finance)</a>
    @endif
</div>
