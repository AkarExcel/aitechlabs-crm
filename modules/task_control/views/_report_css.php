<style>
.tc-wrap{--tc-blue:#2563eb;--tc-green:#16a34a;--tc-red:#dc2626;--tc-amber:#d97706;--tc-slate:#64748b;--tc-line:#e5e7eb;--tc-bg:#f8fafc;color:#0f172a;font-size:13px;}
.tc-wrap h4,.tc-wrap h5{font-weight:600;margin:0;}
.tc-head{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:14px;}
.tc-sub{color:var(--tc-slate);margin-top:2px;}
.tc-bar{background:#fff;border:1px solid var(--tc-line);border-radius:10px;padding:12px;margin-bottom:16px;}
.tc-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px;}
.tc-chip-btn{display:inline-block;padding:5px 12px;border:1px solid var(--tc-line);border-radius:999px;background:#fff;color:#334155;font-weight:500;text-decoration:none;}
.tc-chip-btn:hover{background:var(--tc-bg);text-decoration:none;color:#0f172a;}
.tc-chip-btn.on{background:var(--tc-blue);border-color:var(--tc-blue);color:#fff;}
.tc-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;align-items:end;}
.tc-filters label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--tc-slate);margin-bottom:2px;}
.tc-filters .form-control{height:32px;padding:4px 8px;}
.tc-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-bottom:16px;}
.tc-card{background:#fff;border:1px solid var(--tc-line);border-radius:10px;padding:14px;position:relative;break-inside:avoid;}
.tc-card .lbl{color:var(--tc-slate);font-size:12px;margin-bottom:6px;}
.tc-card .val{font-size:28px;font-weight:700;line-height:1.1;}
.tc-card .val small{font-size:13px;font-weight:500;color:var(--tc-slate);}
.tc-card .foot{margin-top:6px;font-size:12px;color:var(--tc-slate);min-height:18px;}
.tc-card a.tc-cardlink{position:absolute;inset:0;border-radius:10px;}
.tc-card.warn{border-left:4px solid var(--tc-red);} .tc-card.info{border-left:4px solid var(--tc-amber);} .tc-card.ok{border-left:4px solid var(--tc-green);} .tc-card.blue{border-left:4px solid var(--tc-blue);}
.tc-delta{display:inline-block;padding:1px 7px;border-radius:999px;font-weight:600;font-size:11px;}
.tc-delta.good{background:#dcfce7;color:#166534;} .tc-delta.bad{background:#fee2e2;color:#991b1b;} .tc-delta.flat{background:#f1f5f9;color:#475569;}
.tc-grid{display:grid;gap:12px;margin-bottom:16px;}
.tc-g-8-4{grid-template-columns:2fr 1fr;} .tc-g-6-3-3{grid-template-columns:2fr 1fr 1fr;} .tc-g-3{grid-template-columns:repeat(3,1fr);} .tc-g-2{grid-template-columns:1fr 1fr;}
@media (max-width:991px){.tc-g-8-4,.tc-g-6-3-3,.tc-g-3,.tc-g-2{grid-template-columns:1fr;}}
.tc-panel{background:#fff;border:1px solid var(--tc-line);border-radius:10px;padding:14px;break-inside:avoid;overflow:hidden;}
.tc-panel h5{margin-bottom:2px;} .tc-panel .hint{color:var(--tc-slate);font-size:12px;margin-bottom:10px;}
.tc-chart{position:relative;height:260px;} .tc-chart.tall{height:340px;}
.tc-empty{color:var(--tc-slate);padding:40px 0;text-align:center;}
.tc-table{width:100%;border-collapse:collapse;} .tc-table th{background:var(--tc-bg);color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:.03em;padding:8px;border-bottom:1px solid var(--tc-line);white-space:nowrap;text-align:right;}
.tc-table th:first-child,.tc-table td:first-child,.tc-table th.l,.tc-table td.l{text-align:left;} .tc-table td{padding:7px 8px;border-bottom:1px solid #f1f5f9;text-align:right;white-space:nowrap;}
.tc-table tr:hover td{background:#f8fafc;} .tc-table .name{white-space:normal;min-width:160px;}
a.tc-num{font-weight:600;color:var(--tc-blue);} a.tc-num.zero{color:#94a3b8;font-weight:400;pointer-events:none;} a.tc-num.red{color:var(--tc-red);}
.tc-muted{color:#94a3b8;} .tc-tag{display:inline-block;padding:1px 8px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:11px;}
.tc-list{list-style:none;margin:0;padding:0;} .tc-list li{padding:8px 0;border-bottom:1px solid #f1f5f9;} .tc-list li:last-child{border-bottom:0;}
.tc-list .t{font-weight:600;} .tc-list .m{color:var(--tc-slate);font-size:12px;}
.tc-defs{font-size:12px;color:#475569;} .tc-defs dt{font-weight:600;color:#0f172a;margin-top:6px;} .tc-defs dd{margin:0;}
.tc-scroll{overflow-x:auto;}
.tc-notice{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:8px 12px;margin-bottom:12px;}
.tc-avatar{width:54px;height:54px;border-radius:50%;background:var(--tc-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;flex:none;}
@media print{.tc-noprint{display:none!important;} .tc-wrap{font-size:11px;} .tc-card .val{font-size:22px;} .tc-chart{height:210px;} .tc-panel,.tc-card,.tc-bar{box-shadow:none;} a.tc-num{color:#0f172a;} .tc-scroll{overflow:visible;}}
</style>
