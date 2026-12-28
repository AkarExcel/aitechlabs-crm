<style>
.td-wrap{max-width:1100px;}
.td-add{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:12px;margin-bottom:14px;}
.td-add .row-fields{display:grid;grid-template-columns:2fr 150px 140px 1.2fr auto;gap:8px;align-items:end;}
@media (max-width:991px){.td-add .row-fields{grid-template-columns:1fr 1fr;}}
.td-add label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;margin-bottom:2px;}
.td-add .form-control{height:34px;}
.td-list{background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;}
.td-item{border-bottom:1px solid #f1f5f9;padding:10px 12px;}
.td-item:last-child{border-bottom:0;}
.td-main{display:flex;gap:10px;align-items:flex-start;}
.td-check{margin-top:3px;width:18px;height:18px;cursor:pointer;flex:none;}
.td-body{flex:1;min-width:0;}
.td-text{font-size:14px;word-break:break-word;} .td-item.done .td-text{text-decoration:line-through;color:#94a3b8;}
.td-meta{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px;align-items:center;font-size:12px;color:#64748b;}
.td-chip{display:inline-block;padding:1px 8px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:11px;}
.td-chip.over{background:#fee2e2;color:#991b1b;font-weight:600;} .td-chip.today{background:#fef3c7;color:#92400e;font-weight:600;} .td-chip.soon{background:#dbeafe;color:#1e40af;}
.td-chip.urgent{background:#dc2626;color:#fff;font-weight:600;} .td-chip.low{background:#e2e8f0;color:#64748b;} .td-chip.from{background:#ede9fe;color:#5b21b6;} .td-chip.label{background:#ecfdf5;color:#065f46;}
.td-actions{display:flex;gap:4px;flex:none;} .td-actions a{color:#94a3b8;padding:2px 6px;cursor:pointer;} .td-actions a:hover{color:#0f172a;}
.td-detail{margin:8px 0 0 28px;padding:10px;background:#f8fafc;border-radius:8px;display:none;}
.td-step{display:flex;gap:8px;align-items:center;padding:3px 0;} .td-step.done span{text-decoration:line-through;color:#94a3b8;}
.td-hist{list-style:none;margin:8px 0 0;padding:0;font-size:12px;color:#64748b;max-height:180px;overflow:auto;}
.td-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;}
.td-chips a{display:inline-flex;gap:6px;align-items:center;padding:5px 12px;border:1px solid #e5e7eb;border-radius:999px;background:#fff;color:#334155;text-decoration:none;font-weight:500;}
.td-chips a.on{background:#2563eb;border-color:#2563eb;color:#fff;} .td-chips a .n{background:rgba(0,0,0,.08);border-radius:999px;padding:0 7px;font-size:11px;} .td-chips a.on .n{background:rgba(255,255,255,.25);}
.td-chips a.warn .n{background:#fee2e2;color:#991b1b;} .td-empty{padding:32px;text-align:center;color:#94a3b8;}
.td-toolbar{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;align-items:center;} .td-toolbar .form-control{height:32px;width:auto;}
.td-link{text-decoration:underline;word-break:break-all;}
.td-comment{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:6px 10px;margin-top:6px;}
.td-comment-head{font-size:12px;display:flex;gap:8px;align-items:center;} .td-comment-del{cursor:pointer;margin-left:auto;}
.td-comment-text{font-size:13px;word-break:break-word;}
</style>
