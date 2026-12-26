@push('head')
    <style>
        .bl-tabs{display:flex;gap:4px;margin:0 0 12px;padding:4px;border-radius:14px;background:var(--ui-line)}
        .bl-tabs a{flex:1;padding:9px 0;border-radius:11px;color:var(--ui-muted);font-size:14px;font-weight:700;text-align:center;text-decoration:none}
        .bl-tabs a.on{background:var(--ui-surface);color:#7c3aed;box-shadow:0 1px 4px rgba(0,0,0,.12)}
        .bl-item{display:block;margin:0 0 10px;padding:12px 14px;border:1px solid var(--ui-line);border-left:4px solid var(--a,#f59e0b);border-radius:16px;background:var(--ui-surface);color:var(--ui-text);text-decoration:none}
        .bl-row{display:flex;align-items:center;justify-content:space-between;gap:10px}
        .bl-no{font-size:14px;font-weight:700}
        .bl-sub{display:block;color:var(--ui-muted);font-size:12px}
        .bl-amt{font-size:18px;font-weight:800}
        .bl-amt.void{text-decoration:line-through;color:var(--ui-muted)}
        .bl-badge{flex:none;padding:2px 9px;border-radius:99px;font-size:11px;font-weight:700}
        .bl-badge.ok{background:#dcfce7;color:#166534}
        .bl-badge.warn{background:#fef3c7;color:#92400e}
        .bl-badge.bad{background:#fee2e2;color:#991b1b}
        .bl-badge.info{background:#dbeafe;color:#1e40af}
        .bl-pay{flex:none;padding:8px 16px;border-radius:10px;background:#7c3aed;color:#fff;font-size:14px;font-weight:700;text-decoration:none}
        .bl-late{color:#dc2626;font-weight:600}
        .bl-ic{display:grid;place-items:center;flex:none;width:38px;height:38px;border-radius:12px;background:rgba(124,58,237,.14)}
        .bl-ic svg{width:21px;height:21px;fill:none;stroke:#7c3aed;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
        .bl-grow{flex:1;min-width:0}
        .bl-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
    </style>
@endpush
<nav class="bl-tabs" aria-label="Tagihan">
    <a href="{{ route('portal.invoices') }}" @class(['on' => $active === 'invoices'])>Belum dibayar</a>
    <a href="{{ route('portal.history') }}" @class(['on' => $active === 'history'])>Riwayat</a>
</nav>
