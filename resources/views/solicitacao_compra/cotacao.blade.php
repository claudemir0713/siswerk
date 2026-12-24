@extends('layouts.model')
@section('content')
@push('styles')
<style>
.ct { max-width: 1320px; margin: 0 auto; padding: 8px 4px 150px; --az: #2563eb; --az2: #1d4ed8; --tx: #1e293b; --mu: #64748b; --bd: #e6ebf3; --vd: #16a34a; --vdbg: #ecfdf3; }
.ct-head { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; background: linear-gradient(120deg, #0b2a6f 0%, #1d4ed8 55%, #3b82f6 100%); color: #fff; border-radius: 20px; padding: 22px 26px; margin: 6px 0 18px; box-shadow: 0 18px 36px -12px rgba(29, 78, 216, .45); }
.ct-head::before { content: ""; position: absolute; right: -60px; top: -90px; width: 260px; height: 260px; border-radius: 50%; background: rgba(255, 255, 255, .08); }
.ct-head::after { content: ""; position: absolute; right: 150px; bottom: -110px; width: 200px; height: 200px; border-radius: 50%; background: rgba(255, 255, 255, .06); }
.ct-head > * { position: relative; z-index: 1; }
.ct-head h1 { margin: 0; font-size: 22px; font-weight: 800; color: #fff; letter-spacing: -.01em; }
.ct-head p { margin: 6px 0 0; font-size: 13px; color: rgba(255, 255, 255, .88); display: flex; flex-wrap: wrap; gap: 6px; }
.ct-head p span { background: rgba(255, 255, 255, .15); border: 1px solid rgba(255, 255, 255, .18); border-radius: 999px; padding: 3px 11px; backdrop-filter: blur(4px); }
.ct-btn { border: 0; border-radius: 12px; padding: 0 18px; height: 44px; font-weight: 700; font-size: 14px; cursor: pointer; transition: transform .15s, box-shadow .15s, background .15s; }
.ct-btn:hover:not(:disabled) { transform: translateY(-1px); }
.ct-btn.sec { background: rgba(255, 255, 255, .16); color: #fff; border: 1px solid rgba(255, 255, 255, .22); }
.ct-btn.sec:hover { background: rgba(255, 255, 255, .26); color: #fff; }
.ct-btn.pri { background: linear-gradient(135deg, #16a34a, #22c55e); color: #fff; box-shadow: 0 12px 26px -6px rgba(22, 163, 74, .55); border-radius: 999px; padding: 0 28px; }
.ct-btn.lt { background: #fff; color: var(--az); border: 1.5px dashed #b6c8ea; }
.ct-btn.lt:hover { background: #f0f6ff; border-color: var(--az); }
.ct-btn:disabled { opacity: .5; cursor: default; box-shadow: none; filter: grayscale(.4); }
.ct-card { background: #fff; border: 1px solid var(--bd); border-radius: 20px; box-shadow: 0 10px 30px -14px rgba(15, 23, 42, .18); overflow: hidden; }
.ct-scroll { overflow-x: auto; }
table.ct-t { width: 100%; border-collapse: separate; border-spacing: 0; }
.ct-t th, .ct-t td { padding: 14px 12px; border-bottom: 1px solid #eef2f7; vertical-align: middle; font-size: 14px; color: var(--tx); }
.ct-t thead th { background: #f8fafd; font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: var(--mu); vertical-align: top; padding-top: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--bd); }
.ct-t tbody tr { transition: background .15s; }
.ct-t tbody tr:hover { background: #fafcff; }
.ct-t .it { width: 260px; min-width: 260px; font-weight: 700; padding-left: 20px; position: sticky; left: 0; z-index: 2; background: #fff; box-shadow: 1px 0 0 #eef2f7; }
.ct-t thead th.it, .ct-t tfoot td.it { background: #f8fafd; }
.ct-t tbody tr:hover td.it { background: #fafcff; }
.ct-t .it .n { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 9px; background: #eaf1ff; color: var(--az); font-size: 12px; font-weight: 800; margin-right: 10px; flex: none; }
.ct-t .it .nm { display: flex; align-items: center; }
.ct-t .it small { display: block; color: var(--mu); font-weight: 500; margin: 3px 0 0 38px; font-size: 12.5px; }
.ct-forn { width: 250px; min-width: 250px; max-width: 250px; }
.ct-t td.ct-cel { min-width: 250px; }
.ct-forn .top { display: flex; align-items: center; gap: 8px; }
.ct-forn .top > div { flex: 1; min-width: 0; }
.ct-x { border: 0; background: #fff1f1; color: #dc2626; width: 30px; height: 30px; border-radius: 50%; font-size: 12px; flex: none; cursor: pointer; transition: background .15s, color .15s; }
.ct-x:hover { background: #dc2626; color: #fff; }
.ct-lk { border: 0; background: #eaf1ff; color: #1d4ed8; width: 30px; height: 30px; border-radius: 50%; font-size: 12px; flex: none; cursor: pointer; margin-right: 4px; }
.ct-lk:hover { background: #1d4ed8; color: #fff; }
.ct-pn { display: none; font-weight: 700; text-transform: none; letter-spacing: 0; font-size: 13px; color: var(--tx); }
.ct-cel { position: relative; }
.ct-cel input.p { scroll-margin-top: 190px; scroll-margin-bottom: 240px; }
.ct-cel input.p { width: 100%; height: 46px; box-sizing: border-box; border: 1.5px solid #dbe3ef; border-radius: 12px; padding: 0 12px 0 36px; font-size: 15px; font-weight: 600; text-align: right; background: #fbfcfe; color: var(--tx); transition: border-color .15s, box-shadow .15s, background .15s; }
.ct-cel input.p::placeholder { color: #b4bfce; font-weight: 500; }
.ct-cel input.p:hover:not(:disabled) { border-color: #b9c8e0; }
.ct-cel input.p:disabled { background: #f3f5f9; cursor: not-allowed; }
.ct-cel input.p:focus { outline: none; border-color: var(--az); box-shadow: 0 0 0 4px rgba(37, 99, 235, .14); background: #fff; }
.ct-cel .rs { position: absolute; left: 25px; top: 37px; transform: translateY(-50%); font-size: 12px; font-weight: 600; color: var(--mu); pointer-events: none; }
.ct-cel.min input.p { background: var(--vdbg); border-color: #86d9a6; color: #166534; }
.ct-cel.win input.p { background: #eaf2ff; border-color: var(--az); color: var(--az2); box-shadow: 0 0 0 3px rgba(37, 99, 235, .1); }
.ct-cel.win.min input.p { background: var(--vdbg); border-color: var(--vd); color: #166534; box-shadow: 0 0 0 3px rgba(22, 163, 74, .12); }
.ct-cel .esc { visibility: hidden; min-height: 18px; margin-top: 6px; font-size: 12px; color: var(--az); cursor: pointer; text-align: right; font-weight: 600; }
.ct-cel .esc:hover { text-decoration: underline; }
.ct-cel.tem .esc { visibility: visible; }
.ct-cel.win .esc { font-weight: 800; }
.ct-cel.win.min .esc { color: var(--vd); }
.ct-tag { display: inline-block; font-size: 10.5px; font-weight: 700; background: #dff5e7; color: #1b7a43; border-radius: 20px; padding: 1px 7px; margin-left: 4px; }
.ct-t tfoot td { background: #f8fafd; font-weight: 800; border-bottom: 0; border-top: 1px solid var(--bd); padding-top: 18px; padding-bottom: 18px; }
.ct-t tfoot .sub { font-weight: 500; color: var(--mu); font-size: 12px; display: block; margin-top: 2px; }
.ct-t tbody tr:last-child td { border-bottom: 0; }
.ct-venc { min-width: 160px; text-align: right; }
.ct-venc b { font-weight: 700; }
.ct-venc .sp { color: #a3afbf; font-style: italic; }
.ct-t tfoot .ct-venc { color: var(--vd); font-size: 16px; }
.ct-add { margin: 16px 20px; }
.ct-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 900; box-sizing: border-box; background: #fff; border-top: 1px solid #e6ebf3; box-shadow: 0 -8px 24px rgba(20, 40, 70, .09); padding: 12px 22px calc(12px + env(safe-area-inset-bottom)); display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; border-radius: 14px 14px 0 0; }
.ct-bar .ct-resumo { font-size: 14px; color: var(--mu); line-height: 1.35; }
.ct-bar .ct-resumo b { display: block; font-size: 19px; color: var(--tx); }
.ct-bar .ct-btn { height: 50px; font-size: 15px; padding: 0 26px; }
.ct-info { font-size: 13px; color: #475569; margin: 14px 4px; background: #f1f6ff; border: 1px solid #dbe7fb; border-left: 4px solid var(--az); border-radius: 12px; padding: 10px 14px; }

.lk { text-align: left; font-family: inherit; }
.lk-top { display: flex; align-items: center; gap: 14px; margin: 4px 0 18px; }
.lk-av { width: 52px; height: 52px; border-radius: 16px; background: linear-gradient(135deg, #1d4ed8, #3b82f6); color: #fff; font-size: 22px; font-weight: 800; display: flex; align-items: center; justify-content: center; flex: none; box-shadow: 0 10px 20px -8px rgba(37, 99, 235, .6); }
.lk-tt small { display: block; font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: .06em; font-weight: 600; }
.lk-tt b { display: block; font-size: 17px; line-height: 1.25; color: #1e293b; font-weight: 800; text-transform: none; }
.lk-box { display: flex; align-items: center; gap: 8px; background: #f4f7fc; border: 1.5px solid #dbe3ef; border-radius: 14px; padding: 6px 6px 6px 14px; }
.lk-box > i { color: #2563eb; }
.lk-box input { flex: 1; min-width: 0; border: 0; background: transparent; font-size: 13px; color: #334155; outline: none; text-overflow: ellipsis; height: 36px; box-shadow: none; padding: 0; margin: 0; }
.lk-box button { border: 0; background: #2563eb; color: #fff; border-radius: 10px; height: 38px; padding: 0 16px; font-weight: 700; font-size: 13px; cursor: pointer; white-space: nowrap; transition: background .15s; }
.lk-box button:hover { background: #1d4ed8; }
.lk-box button.ok { background: #16a34a; }
.lk-val { margin: 10px 2px 0; font-size: 12.5px; color: #64748b; }
.lk-sep { display: flex; align-items: center; gap: 10px; margin: 20px 0 12px; color: #94a3b8; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
.lk-sep::before, .lk-sep::after { content: ""; flex: 1; height: 1px; background: #e6ebf3; }
.lk-op { display: flex; align-items: center; gap: 14px; width: 100%; box-sizing: border-box; background: #fff; border: 1.5px solid #e6ebf3; border-radius: 14px; padding: 12px 14px; margin: 0 0 10px; text-align: left; text-decoration: none !important; cursor: pointer; transition: transform .15s, box-shadow .15s, border-color .15s; font-family: inherit; }
.lk-op:hover:not(.off) { transform: translateY(-1px); box-shadow: 0 12px 24px -12px rgba(15, 23, 42, .3); }
.lk-op .ic { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff; flex: none; }
.lk-op .tx { flex: 1; min-width: 0; }
.lk-op .tx b { display: block; font-size: 15px; color: #1e293b; font-weight: 700; }
.lk-op .tx small { display: block; font-size: 12.5px; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lk-op .sg { color: #b6c1d1; font-size: 12px; }
.lk-op.cop .ic { background: #0f766e; } .lk-op.cop:hover { border-color: #0f766e; } .lk-op.cop.ok { border-color: #16a34a; background: #f0fdf4; }
.lk-op.zap .ic { background: #25d366; } .lk-op.zap:hover { border-color: #25d366; }
.lg-ab { margin-top: 2px; font-weight: 600; } .lg-ab.sim { color: #15803d; } .lg-ab.env { color: #1d4ed8; } .lg-ab.nao { color: #94a3b8; font-weight: 500; }
.lk-op.lk-mailbox { cursor: default; } .lk-op.lk-mailbox:hover { transform: none; box-shadow: none; }
.lk-mailbox input { display: block; width: 100%; box-sizing: border-box; margin: 3px 0 2px; border: 1.5px solid #e2e8f0; border-radius: 8px; padding: 6px 10px; font-size: 13px; color: #1e293b; background: #f8fafc; outline: none; }
.lk-mailbox input:focus { border-color: #38a3e8; background: #fff; box-shadow: 0 0 0 3px rgba(56, 163, 232, .15); }
.lk-send { flex: none; border: 0; border-radius: 10px; background: #1769d8; color: #fff; font-weight: 700; font-size: 12.5px; padding: 9px 14px; cursor: pointer; white-space: nowrap; }
.lk-send:hover:not(:disabled) { background: #1255b0; } .lk-send:disabled { opacity: .7; cursor: default; }
.lk-op.mail .ic { background: #475569; } .lk-op.mail:hover { border-color: #475569; }
.lk-op.off { opacity: .55; cursor: default; background: #f8fafc; } .lk-op.off .ic { background: #94a3b8; }
.lk-op:disabled { opacity: .7; cursor: default; }

.lg { text-align: left; max-height: 55vh; overflow-y: auto; padding: 2px; }
.lg-it { display: flex; align-items: center; gap: 12px; border: 1.5px solid #e6ebf3; border-radius: 14px; padding: 10px 12px; margin-bottom: 10px; }
.lg-av { width: 40px; height: 40px; border-radius: 12px; background: linear-gradient(135deg, #1d4ed8, #3b82f6); color: #fff; font-weight: 800; display: flex; align-items: center; justify-content: center; flex: none; }
.lg-tx { flex: 1; min-width: 0; }
.lg-tx b { display: block; font-size: 14px; color: #1e293b; text-transform: none; }
.lg-tx small { display: block; font-size: 12px; color: #64748b; margin-top: 2px; }
.lg-st { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 4px 11px; flex: none; }
.lg-st.respondido { background: #dcfce7; color: #166534; } .lg-st.aguardando { background: #fef3c7; color: #92400e; } .lg-st.expirado { background: #fee2e2; color: #991b1b; }
.lg-nv { border: 0; background: #eaf1ff; color: #1d4ed8; width: 34px; height: 34px; border-radius: 50%; cursor: pointer; flex: none; }
.lg-nv:hover { background: #1d4ed8; color: #fff; }
.lg-vz { text-align: center; color: #64748b; padding: 22px 0; } .lg-vz i { display: block; font-size: 28px; color: #b6c8ea; margin-bottom: 8px; } .lg-vz small { display: block; margin-top: 4px; }
.lg-dup { display: block; width: 100%; border: 1.5px dashed #e2b4b4; background: #fff7f7; color: #b42318; border-radius: 12px; padding: 10px; font-weight: 700; cursor: pointer; margin: 0 0 10px; }
.lg-dup:hover { background: #fdecec; }
.lg-ob { font-size: 12px; color: #64748b; background: #f1f6ff; border-radius: 10px; padding: 8px 12px; }

.ct-opt { margin-top: 10px; text-transform: none; letter-spacing: 0; }
.ct-opt .seg { display: flex; background: #eef2f8; border-radius: 10px; padding: 3px; gap: 3px; }
.ct-opt .seg button { flex: 1; border: 0; background: transparent; border-radius: 8px; padding: 6px 4px; font-size: 11.5px; font-weight: 700; color: var(--mu); cursor: pointer; }
.ct-opt .seg button.on { background: #fff; color: var(--az); box-shadow: 0 2px 6px rgba(15, 23, 42, .12); }
.ct-opt .fr { display: flex; align-items: center; gap: 8px; margin: 8px 0 0; font-size: 11.5px; font-weight: 700; color: var(--mu); text-transform: none; letter-spacing: 0; }
.ct-opt .fr-i { flex: 1; min-width: 0; height: 32px; border: 1.5px solid #dbe3ef; border-radius: 9px; padding: 0 8px; text-align: right; font-size: 13px; font-weight: 600; background: #fff; }
.ct-opt .fr-i:focus { outline: none; border-color: var(--az); box-shadow: 0 0 0 3px rgba(37, 99, 235, .13); }
.ct-opt .rg { margin-top: 8px; font-size: 11px; font-weight: 700; border-radius: 8px; padding: 4px 8px; line-height: 1.3; }
.ct-opt .rg.ok { background: #dcfce7; color: #166534; } .ct-opt .rg.av { background: #fef3c7; color: #92400e; } .ct-opt .rg.nd { background: #eef2f8; color: #64748b; }
.tt-c { display: block; font-size: 15px; font-weight: 800; color: var(--vd); }
.tt-p { display: block; font-size: 13px; font-weight: 700; color: var(--tx); margin-top: 1px; }
.rs-p { font-size: 14px; font-weight: 600; color: var(--mu); }

.au { text-align: left; font-size: 13px; max-height: 72vh; overflow: auto; color: #334155; padding: 2px 4px 4px; }
.au-hd { display: flex; align-items: center; gap: 14px; margin-bottom: 16px; }
.au-ic { width: 48px; height: 48px; border-radius: 14px; background: linear-gradient(135deg, #1d4ed8, #3b82f6); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 20px; flex: none; box-shadow: 0 10px 20px -8px rgba(37, 99, 235, .6); }
.au-hd h3 { margin: 0; font-size: 20px; font-weight: 800; color: #1e293b; text-transform: none; }
.au-hd p { margin: 2px 0 0; color: #64748b; font-size: 13px; }
.au-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 6px; }
.au-chip { display: inline-flex; align-items: center; gap: 7px; background: #f1f5fb; border: 1px solid #e1e8f2; border-radius: 999px; padding: 6px 13px; font-size: 12.5px; color: #475569; text-decoration: none !important; }
.au-chip i { color: #64748b; } .au-chip b { color: #1e293b; }
.au-chip.ok { background: #ecfdf3; border-color: #b7e6c9; } .au-chip.ok i, .au-chip.ok b { color: #166534; }
.au-chip.av { background: #fffbeb; border-color: #f3dfa2; } .au-chip.av i, .au-chip.av b { color: #92400e; }
.au-chip.lk { background: #eaf1ff; border-color: #cfe0fb; color: #1d4ed8; font-weight: 700; } .au-chip.lk i { color: #1d4ed8; } .au-chip.lk:hover { background: #dbe8ff; }
.au-sec { margin: 18px 0 8px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; color: #94a3b8; }
.au-fs { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 10px; }
.au-f { border: 1.5px solid #e6ebf3; border-radius: 14px; padding: 12px 14px; background: #fff; }
.au-f > b { display: block; font-size: 13.5px; color: #1e293b; line-height: 1.3; margin-bottom: 7px; }
.au-f .rg { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 8px; padding: 3px 9px; }
.au-f .rg.ok { background: #dcfce7; color: #166534; } .au-f .rg.av { background: #fef3c7; color: #92400e; } .au-f .rg.nd { background: #eef2f8; color: #64748b; }
.au-f small { display: block; margin-top: 6px; font-size: 11.5px; color: #94a3b8; }
.au-tg { display: flex; gap: 6px; margin-top: 9px; flex-wrap: wrap; } .au-tg span { background: #f1f5fb; border-radius: 7px; padding: 3px 9px; font-size: 11.5px; font-weight: 600; color: #475569; }
.au-t { width: 100%; border-collapse: separate; border-spacing: 0; border: 1.5px solid #e6ebf3; border-radius: 14px; overflow: hidden; }
.au-t th { background: #f8fafd; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: #64748b; padding: 10px 12px; text-align: left; border-bottom: 1px solid #e6ebf3; }
.au-t td { padding: 11px 12px; border-bottom: 1px solid #eef2f7; vertical-align: top; }
.au-t tr:last-child td { border-bottom: 0; }
.au-t td > b { display: block; color: #1e293b; } .au-t td small { display: block; color: #94a3b8; font-size: 11.5px; margin-top: 1px; }
.au-t td strong { display: block; font-size: 16px; color: #1e293b; }
.au-t td.sp { color: #cbd5e1; text-align: center; vertical-align: middle; }
.au-t td.au-w { background: #ecfdf3; } .au-t td.au-w strong { color: #15803d; }
.au-t td em { display: inline-block; font-style: normal; font-size: 10.5px; font-weight: 800; color: #166534; background: #bbf7d0; border-radius: 999px; padding: 1px 8px; margin-bottom: 3px; }
.au-hw { display: inline-block; margin-top: 5px; font-size: 11px; font-weight: 600; color: #64748b; background: #f1f5f9; border-radius: 6px; padding: 2px 7px; } .au-hw.fr { background: #fff7e6; color: #92400e; display: block; } .au-hw.dn { background: #e0ecff; color: #1d4ed8; }
.au-tot { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-top: 14px; }
.au-tot > div { background: #f8fafd; border: 1.5px solid #e6ebf3; border-radius: 14px; padding: 11px 14px; }
.au-tot small { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
.au-tot b { font-size: 19px; color: #1e293b; } .au-tot .eco { background: #ecfdf3; border-color: #b7e6c9; } .au-tot .eco b { color: #15803d; }
.au-n { margin-top: 12px; font-size: 12px; color: #64748b; background: #f1f6ff; border-radius: 10px; padding: 9px 13px; } .au-n i { color: #2563eb; margin-right: 4px; }
/* Chosen (select de fornecedor) */
.ct .chosen-container { font-size: 13px; }
.ct .chosen-container-single .chosen-single { height: 44px; line-height: 42px; border: 1.5px solid #dbe3ef; border-radius: 12px; background: #fff; box-shadow: none; padding: 0 34px 0 12px; font-weight: 700; color: var(--tx); text-transform: none !important; transition: border-color .15s, box-shadow .15s; }
.ct .chosen-container-single .chosen-single span { text-transform: none !important; font-weight: 700 !important; letter-spacing: 0 !important; font-size: 13px; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-right: 0; }
.ct .chosen-container .chosen-results li { text-transform: none !important; letter-spacing: 0 !important; font-weight: 500 !important; }
.ct .chosen-container-single .chosen-single div b { background-position: 0 13px; }
.ct .chosen-container-active .chosen-single, .ct .chosen-container-single .chosen-single:hover { border-color: var(--az); box-shadow: 0 0 0 4px rgba(37, 99, 235, .12); }
.ct .chosen-container .chosen-drop { border: 1px solid var(--bd); border-radius: 12px; margin-top: 4px; box-shadow: 0 18px 40px -10px rgba(15, 23, 42, .28); overflow: hidden; min-width: 280px; }
.ct .chosen-container-single .chosen-search { padding: 8px; }
.ct .chosen-container-single .chosen-search input[type=text] { height: 36px; border: 1.5px solid #dbe3ef; border-radius: 9px; padding: 0 30px 0 10px; text-transform: none !important; font-weight: 500; }
.ct .chosen-container .chosen-results { margin: 0; padding: 0 6px 6px; max-height: 260px; }
.ct .chosen-container .chosen-results li { padding: 9px 10px; border-radius: 8px; font-size: 13px; font-weight: 500; text-transform: none; line-height: 1.35; color: var(--tx); }
.ct .chosen-container .chosen-results li em { font-style: normal; font-weight: 800; color: var(--az); text-decoration: none; background: #e3edff; border-radius: 3px; }
.ct .chosen-container .chosen-results li.highlighted { background: var(--az); color: #fff; background-image: none; }
.ct .chosen-container .chosen-results li.highlighted em { background: rgba(255, 255, 255, .25); color: #fff; }
.ct .chosen-container .chosen-results li.result-selected { color: var(--mu); }
@media (max-width: 640px) { .ct-head { padding: 18px; } .ct-head h1 { font-size: 18px; } .ct-bar { justify-content: stretch; } .ct-bar .ct-btn { width: 100%; } }
@media print {
    .ct-btn, .ct-x, .ct-lk, .ct-opt, .ct-add, .ct-bar, .ct-info, .ct-cel .esc, .chosen-container, .ct-head .acoes, .ct-venc, .ct-head::before, .ct-head::after { display: none !important; }
    .ct-pn { display: block !important; }
    .ct-head { background: none !important; color: #000 !important; box-shadow: none; padding: 0; }
    .ct-head h1, .ct-head p { color: #000 !important; }
    .ct-head p span { background: none; border: 0; padding: 0; }
    .ct-cel input.p { border: 0; border-bottom: 1px solid #000; border-radius: 0; background: none !important; box-shadow: none !important; }
    .ct-card { border: 0; box-shadow: none; }
    table.ct-t { min-width: 0; }
}
</style>
@endpush

<div class="ct">
    <div class="ct-head">
        <div>
            <h1>Cotação · {{ count($sols) > 1 ? count($sols).' solicitações' : 'Solicitação '.$solicitacao->nr_solicitacao }}</h1>
            <p><span><i class="fas fa-building"></i> {{ $obra }}</span>@if(count($sols) > 1)<span>{{ collect($sols)->pluck('nr_solicitacao')->implode(', ') }}</span>@else<span><i class="far fa-calendar-alt"></i> necessidade {{ $solicitacao->data_necessidade ? date('d/m/Y', strtotime($solicitacao->data_necessidade)) : '—' }}</span>@endif<span><i class="fas fa-boxes"></i> {{ $itens->count() }} {{ $itens->count() == 1 ? 'item' : 'itens' }}</span></p>
        </div>
        <div class="acoes" style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="ct-btn sec" id="ctImp"><i class="fas fa-file-pdf"></i> PDF para os fornecedores</button>
            <button type="button" class="ct-btn sec" id="ctXls"><i class="fas fa-file-excel"></i> Excel</button>
            <button type="button" class="ct-btn sec" id="ctResp"><i class="fas fa-inbox"></i> Buscar respostas</button>
            <button type="button" class="ct-btn sec" id="ctLinks"><i class="fas fa-list-ul"></i> Links gerados</button>
            <button type="button" class="ct-btn sec" id="ctAud"><i class="fas fa-search-dollar"></i> Auditar custo</button>
            <a class="ct-btn sec" id="ctVoltar" style="display:inline-flex;align-items:center;text-decoration:none" href="{{ route('solicitacaoCompra.index') }}"><i class="fas fa-arrow-left" style="margin-right:6px"></i> Voltar</a>
        </div>
    </div>

    <div class="ct-card">
        <div class="ct-scroll">
            <table class="ct-t">
                <thead><tr id="ctHead"><th class="it">Item</th></tr></thead>
                <tbody id="ctBody"></tbody>
                <tfoot id="ctFoot"></tfoot>
            </table>
        </div>
        <button type="button" class="ct-btn lt ct-add" id="ctAdd"><i class="fas fa-plus"></i> Fornecedor</button>
    </div>
    <div class="ct-info">Digite o valor unitário de cada fornecedor. O mais barato fica em verde e já vem escolhido; para escolher outro, toque em "escolher". Para o fornecedor preencher sozinho, use o ícone de link (<i class="fas fa-link"></i>) na coluna dele. O que você digita fica salvo neste aparelho.</div>
</div>

<div class="ct-bar"><div class="ct-resumo" id="ctResumo"></div><button type="button" class="ct-btn pri" id="ctGerar"><i class="fas fa-cart-plus"></i> <span id="ctGerarTxt">Gerar pedido(s)</span></button></div>
@endsection

@push('scripts')
<script>
(function () {
    var ITENS = {!! json_encode($itens->map(function ($i) { return ['id' => (int) $i->id, 'sid' => (int) $i->sid, 'nr' => $i->nr, 'desc' => $i->descricao, 'und' => $i->und, 'qtd' => (float) $i->quantidade_saldo]; })->values()) !!};
    var FORNS = {!! json_encode($fornecedores->map(function ($f) { return ['id' => (string) $f->Cod, 'nome' => $f->Razao]; })->values()) !!};
    var URL_GERAR = {!! json_encode(route('solicitacaoCompra.gerarPedidos', ['id' => '__ID__'])) !!};
    var URL_LISTA = {!! json_encode(route('solicitacaoCompra.index')) !!};
    var CHAVE = 'cotacao_sc_' + {!! json_encode(collect($sols)->pluck('id')->implode('_')) !!};
    var RET = {!! json_encode((string) request('return_url')) !!};
    // volta para onde o usuario saiu (so enderecos deste site); senao, a pagina anterior ou a lista de solicitacoes
    var VOLTA = (RET && (/^\/(?!\/)/.test(RET) || RET.indexOf(location.origin + '/') === 0)) ? RET : ((document.referrer && document.referrer.indexOf(location.host) >= 0) ? document.referrer : URL_LISTA);
    $('#ctVoltar').attr('href', VOLTA);
    var MULTI = {!! count($sols) > 1 ? 'true' : 'false' !!};
    var MAXF = 6;
    var CBS = {!! json_encode($cbsAliq / 100) !!}, CBS_CRED = {!! $cbsCredita ? 'true' : 'false' !!};
    var URL_REGIME = {!! json_encode(route('solicitacaoCompra.cotacaoRegime', ['id' => $solicitacao->id])) !!};
    var REG_ORIG = {}; // de onde veio o regime de cada fornecedor
    var URL_EMPRESA = {!! json_encode(route('empresa.edit')) !!};
    var REG = {}; // regime por fornecedor: REGULAR (gera credito) | SIMPLES | MEI | ? (nao confirmado) | '...' (consultando)
    // estado: cols = [{forn:'', p:{itemId:'12,50'}}], win = {itemId: colIndex} (so escolhas manuais)
    var E = { cols: [], win: {} };
    try { var salvo = JSON.parse(localStorage.getItem(CHAVE) || 'null'); if (salvo && salvo.cols && salvo.cols.length) E = salvo; } catch (e) {}
    while (E.cols.length < 3) E.cols.push({ forn: '', p: {} });

    function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    // aceita "12,50", "1.234,56" e tambem "12.5" (ponto como decimal quando nao ha virgula e so 1-2 casas depois)
    function num(v) {
        v = String(v || '').trim();
        if (v.indexOf(',') < 0 && /^\d+\.\d{1,2}$/.test(v)) { v = parseFloat(v); }
        else { v = parseFloat(v.replace(/\./g, '').replace(',', '.')); }
        return isNaN(v) ? 0 : v;
    }
    function brl(x) { return x.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function qtd(x) { return x.toLocaleString('pt-BR', { maximumFractionDigits: 4 }); }
    function guardar() { try { localStorage.setItem(CHAVE, JSON.stringify(E)); } catch (e) {} }
    function nomeForn(id) { var f = FORNS.filter(function (x) { return x.id === String(id); })[0]; return f ? f.nome : ''; }

    // --- custo: o que vou pagar x custo real (sem a CBS recuperavel) ---
    function geraCbs(c) { return REG[c.forn] === 'REGULAR'; }
    // preco SEM CBS de fornecedor obrigado a CBS: a CBS e acrescentada na nota
    function pagarUn(c, p) { return (c.imp === 'SEM' && geraCbs(c)) ? p * (1 + CBS) : p; }
    // se a empresa se credita, o custo nao inclui a CBS (preco COM CBS: tira; SEM CBS: o preco ja e o custo)
    function custoUn(c, p) {
        if (CBS_CRED && geraCbs(c) && c.imp) return c.imp === 'COM' ? p / (1 + CBS) : p;
        return pagarUn(c, p);
    }
    function freteDe(c) { return num(c.frete); }
    // frete rateado entre os itens que o fornecedor vai entregar, proporcional ao valor de cada item: {itemId: R$ do frete daquele item}
    function ratear() {
        var sel = {}, out = {};
        ITENS.forEach(function (it) { var w = vencedor(it); if (w >= 0) (sel[w] = sel[w] || []).push(it); });
        Object.keys(sel).forEach(function (k) {
            var c = E.cols[k], fr = freteDe(c), base = 0;
            if (!(fr > 0)) return;
            sel[k].forEach(function (it) { base += pagarUn(c, num(c.p[it.id])) * it.qtd; });
            sel[k].forEach(function (it) { out[it.id] = base > 0 ? fr * pagarUn(c, num(c.p[it.id])) * it.qtd / base : 0; });
        });
        return out;
    }
    function buscarRegime(f) {
        if (!f || REG[f]) return;
        REG[f] = '...';
        $.ajax({ url: URL_REGIME + '?forn=' + encodeURIComponent(f), dataType: 'json', global: false, timeout: 15000 })
            .done(function (d) { REG[f] = d.regime || '?'; REG_ORIG[f] = d.origem || ''; })
            .fail(function () { REG[f] = '?'; })
            .always(function () { desenhar(); });
    }
    var RG_TXT = { REGULAR: ['Contribuinte da CBS · gera crédito', 'ok'], SIMPLES: ['Simples Nacional · sem crédito', 'av'], MEI: ['MEI · sem crédito', 'av'], '?': ['Regime não confirmado · sem crédito', 'nd'], '...': ['Consultando regime…', 'nd'] };

    // Vencedor de cada item: a escolha manual (se ainda valer) ou o menor preco informado.
    function vencedor(it) {
        var m = E.win[it.id];
        if (m !== undefined && E.cols[m] && num(E.cols[m].p[it.id]) > 0 && E.cols[m].forn) return m;
        var melhor = -1, v = 0;
        E.cols.forEach(function (c, i) { var p = custoUn(c, num(c.p[it.id])); if (c.forn && p > 0 && (melhor < 0 || p < v - 1e-9)) { melhor = i; v = p; } });
        return melhor;
    }
    function menor(it) {
        var v = 0;
        E.cols.forEach(function (c) { var p = custoUn(c, num(c.p[it.id])); if (c.forn && p > 0 && (v === 0 || p < v)) v = p; });
        return v;
    }

    function desenhar() {
        var h = '<th class="it">Item</th>';
        E.cols.forEach(function (c, i) {
            var op = '<option value="">Fornecedor…</option>' + FORNS.map(function (f) { return '<option value="' + esc(f.id) + '"' + (f.id === c.forn ? ' selected' : '') + '>' + esc(f.nome) + '</option>'; }).join('');
            h += '<th class="ct-forn" data-c="' + i + '"><div class="top"><div><select class="ct-sel">' + op + '</select><span class="ct-pn">' + esc(nomeForn(c.forn)) + '</span></div>' +
                (c.forn ? '<button type="button" class="ct-lk" title="Gerar link para este fornecedor preencher"><i class="fas fa-link"></i></button>' : '') + (E.cols.length > 1 ? '<button type="button" class="ct-x" title="Remover fornecedor"><i class="fas fa-times"></i></button>' : '') + '</div>' +
                (c.forn ? '<div class="ct-opt"><div class="seg"><button type="button" data-imp="COM" class="' + (c.imp === 'COM' ? 'on' : '') + '">COM CBS</button><button type="button" data-imp="SEM" class="' + (c.imp === 'SEM' ? 'on' : '') + '">SEM CBS</button></div>' +
                    '<label class="fr">Frete R$<input type="text" inputmode="decimal" class="fr-i" placeholder="0,00" value="' + esc(c.frete || '') + '"></label>' +
                    '<div title="' + esc(REG_ORIG[c.forn] ? 'Origem: ' + REG_ORIG[c.forn] : '') + '" class="rg ' + (RG_TXT[REG[c.forn] || '...'] || RG_TXT['?'])[1] + '">' + (RG_TXT[REG[c.forn] || '...'] || RG_TXT['?'])[0] + '</div></div>' : '') + '</th>';
        });
        h += '<th class="ct-venc">Escolhido</th>';
        $('#ctHead').html(h);
        $('table.ct-t').css('min-width', (260 + E.cols.length * 250 + 170) + 'px');
        var b = '', RAT = ratear();
        ITENS.forEach(function (it) {
            var w = vencedor(it), mn = menor(it);
            b += '<tr data-i="' + it.id + '"><td class="it"><div class="nm"><span class="n">' + (ITENS.indexOf(it) + 1) + '</span>' + esc(it.desc) + '</div><small>' + qtd(it.qtd) + ' ' + esc(it.und) + (MULTI ? ' · solicitação ' + esc(it.nr) : '') + '</small></td>';
            E.cols.forEach(function (c, i) {
                var p = c.p[it.id] || '', n = num(p), cl = 'ct-cel';
                if (c.forn && n > 0) { cl += ' tem'; if (Math.abs(custoUn(c, n) - mn) < 1e-9 && mn > 0) cl += ' min'; if (w === i) cl += ' win'; }
                b += '<td class="' + cl + '" data-c="' + i + '"><span class="rs">R$</span><input type="text" inputmode="decimal" class="p" value="' + esc(p) + '" placeholder="0,00"' + (c.forn ? '' : ' disabled title="Escolha o fornecedor"') + '>' +
                    '<div class="esc">' + (w === i ? '<i class="fas fa-check"></i> escolhido' : 'escolher') + '</div></td>';
            });
            var nomeW = w >= 0 ? nomeForn(E.cols[w].forn) : '';
            b += '<td class="ct-venc">' + (w >= 0 ? '<b>' + esc(nomeW) + '</b><br><span style="color:#64748b;font-size:12px">custo R$ ' + brl(custoUn(E.cols[w], num(E.cols[w].p[it.id])) * it.qtd + (RAT[it.id] || 0)) + (RAT[it.id] ? ' <i title="inclui frete rateado de R$ ' + brl(RAT[it.id]) + '" class="fas fa-truck"></i>' : '') + '</span>' : '<span class="sp">sem preço</span>') + '</td></tr>';
        });
        $('#ctBody').html(b);
        E.cols.forEach(function (c) { if (c.forn && !REG[c.forn]) buscarRegime(c.forn); });
        rodape();
        $('#ctAdd').toggle(E.cols.length < MAXF);
        $('.ct-sel').chosen && $('.ct-sel').chosen({ width: '100%', search_contains: true, no_results_text: 'Fornecedor não encontrado' });
    }

    // totais por fornecedor (itens + frete) e do que esta escolhido; cada total tem duas versoes: o que vou pagar e o custo real
    function totaisDe(c, itensSel) {
        var pg = 0, cu = 0, n = 0;
        ITENS.forEach(function (it) {
            if (itensSel && itensSel.indexOf(it.id) < 0) return;
            var p = num(c.p[it.id]);
            if (c.forn && p > 0) { pg += pagarUn(c, p) * it.qtd; cu += custoUn(c, p) * it.qtd; n++; }
        });
        var fr = n ? freteDe(c) : 0;
        return { pg: pg + fr, cu: cu + fr, fr: fr, n: n };
    }
    function rodape() {
        var f = '<tr><td class="it">Total se comprar tudo do fornecedor<small style="display:block;font-weight:500;color:#64748b;margin:2px 0 0">custo real e valor a pagar, com frete</small></td>';
        E.cols.forEach(function (c) {
            var t = totaisDe(c);
            f += '<td>' + (t.n ? '<span class="tt-c">Custo R$ ' + brl(t.cu) + '</span><span class="tt-p">Vou pagar R$ ' + brl(t.pg) + '</span><span class="sub">' + t.n + ' de ' + ITENS.length + ' itens' + (t.fr ? ' · frete R$ ' + brl(t.fr) : '') + '</span>' : '<span class="sub">—</span>') + '</td>';
        });
        var sel = {}, nV = 0, forns = {};
        ITENS.forEach(function (it) { var w = vencedor(it); if (w >= 0) { (sel[w] = sel[w] || []).push(it.id); nV++; forns[E.cols[w].forn] = true; } });
        var totCu = 0, totPg = 0, totFr = 0;
        Object.keys(sel).forEach(function (k) { var t = totaisDe(E.cols[k], sel[k]); totCu += t.cu; totPg += t.pg; totFr += t.fr; });
        f += '<td class="ct-venc"><span class="tt-c">Custo R$ ' + brl(totCu) + '</span><span class="tt-p">Vou pagar R$ ' + brl(totPg) + '</span><span class="sub">' + nV + ' de ' + ITENS.length + ' itens' + (totFr ? ' · frete R$ ' + brl(totFr) : '') + '</span></td></tr>';
        $('#ctFoot').html(f);
        var nF = Object.keys(forns).length;
        $('#ctResumo').html(nV ? '<b>Custo R$ ' + brl(totCu) + ' <span class="rs-p">· vou pagar R$ ' + brl(totPg) + '</span></b>' + nV + ' de ' + ITENS.length + (ITENS.length === 1 ? ' item' : ' itens') + ' · ' + nF + (nF === 1 ? ' fornecedor' : ' fornecedores') + (totFr ? ' · frete R$ ' + brl(totFr) : '') : '<b>R$ 0,00</b>Informe os preços para escolher os fornecedores');
        $('#ctGerarTxt').text(nF > 1 ? 'Gerar ' + nF + ' pedidos' : 'Gerar pedido');
        $('#ctGerar').prop('disabled', !nV);
    }

    // Auditoria: mostra, item a item, como cada preco virou custo e por que um fornecedor ganhou
    $('#ctAud').on('click', function () {
        var cols = E.cols.map(function (c, i) { return { c: c, i: i }; }).filter(function (x) { return x.c.forn; });
        if (!cols.length) { Swal.fire({ type: 'info', icon: 'info', title: 'Nada para auditar', text: 'Escolha fornecedores e informe os preços.' }); return; }
        var pc = function (x) { return (x * 100).toLocaleString('pt-BR', { maximumFractionDigits: 3 }) + '%'; };
        var curto = function (n) { return esc(nomeForn(n).split(' ').slice(0, 2).join(' ')); };
        var h = '<div class="au">' +
            '<div class="au-hd"><div class="au-ic"><i class="fas fa-search-dollar"></i></div><div><h3>Como o custo foi calculado</h3><p>Do preço digitado até o custo real de cada fornecedor</p></div></div>' +
            '<div class="au-chips">' +
                '<span class="au-chip"><i class="fas fa-percent"></i> Alíquota da CBS <b>' + pc(CBS) + '</b></span>' +
                '<span class="au-chip ' + (CBS_CRED ? 'ok' : 'av') + '"><i class="fas fa-undo"></i> Empresa <b>' + (CBS_CRED ? 'se credita' : 'não se credita') + '</b></span>' +
                '<span class="au-chip"><i class="fas fa-calculator"></i> Cálculo “por fora”: COM CBS ÷ (1 + ' + pc(CBS) + ')</span>' +
                '<a class="au-chip lk" href="' + esc(URL_EMPRESA) + '" target="_blank"><i class="fas fa-cog"></i> Alterar em Administração › Empresa</a>' +
            '</div>' +
            '<div class="au-sec">Fornecedores</div><div class="au-fs">' + cols.map(function (x) {
                var rg = REG[x.c.forn] || '?', t = RG_TXT[rg] || RG_TXT['?'], o = REG_ORIG[x.c.forn];
                return '<div class="au-f"><b>' + esc(nomeForn(x.c.forn)) + '</b>' +
                    '<span class="rg ' + t[1] + '">' + esc(t[0]) + '</span>' + (o ? '<small>Origem: ' + esc(o) + '</small>' : '') +
                    '<div class="au-tg"><span>' + (x.c.imp ? (x.c.imp === 'COM' ? 'Preço COM CBS' : 'Preço SEM CBS') : 'CBS não informada') + '</span><span>' + (freteDe(x.c) ? 'Frete R$ ' + brl(freteDe(x.c)) : 'Sem frete') + '</span></div></div>';
            }).join('') + '</div>' +
            '<div class="au-sec">Item a item</div>' +
            '<table class="au-t"><thead><tr><th>Item</th>' + cols.map(function (x) { return '<th>' + curto(x.c.forn) + '</th>'; }).join('') + '</tr></thead><tbody>';
        var RAT2 = ratear();
        ITENS.forEach(function (it) {
            var w = vencedor(it);
            h += '<tr><td><b>' + esc(it.desc) + '</b><small>' + qtd(it.qtd) + ' ' + esc(it.und) + '</small></td>';
            cols.forEach(function (x) {
                var p = num(x.c.p[it.id]);
                if (!(p > 0)) { h += '<td class="sp">—</td>'; return; }
                var cu = custoUn(x.c, p), pg = pagarUn(x.c, p), how, hc = '';
                if (!geraCbs(x.c)) how = 'Sem crédito de CBS';
                else if (!x.c.imp) how = 'CBS não informada: vale o preço pago';
                else if (!CBS_CRED) how = 'Empresa não se credita';
                else if (x.c.imp === 'COM') { how = '− CBS: ' + brl(p) + ' ÷ ' + (1 + CBS).toLocaleString('pt-BR', { maximumFractionDigits: 4 }); hc = 'dn'; }
                else how = 'Preço já sem CBS';
                h += '<td class="' + (w === x.i ? 'au-w' : '') + '">' + (w === x.i ? '<em><i class="fas fa-check"></i> menor custo</em>' : '') +
                    '<strong>R$ ' + brl(cu) + '</strong><small>digitou ' + brl(p) + ' · paga ' + brl(pg) + '</small><span class="au-hw ' + hc + '">' + how + '</span>' +
                    (w === x.i && RAT2[it.id] ? '<span class="au-hw fr"><i class="fas fa-truck"></i> + frete rateado R$ ' + brl(RAT2[it.id] / it.qtd) + '/un = <b>custo c/ frete R$ ' + brl(cu + RAT2[it.id] / it.qtd) + '</b></span>' : '') + '</td>';
            });
            h += '</tr>';
        });
        h += '</tbody></table>';
        // totais do que esta escolhido
        var sel = {};
        ITENS.forEach(function (it) { var w = vencedor(it); if (w >= 0) (sel[w] = sel[w] || []).push(it.id); });
        var totCu = 0, totPg = 0, totFr = 0;
        Object.keys(sel).forEach(function (k) { var t = totaisDe(E.cols[k], sel[k]); totCu += t.cu; totPg += t.pg; totFr += t.fr; });
        h += '<div class="au-tot"><div><small>Custo real</small><b>R$ ' + brl(totCu) + '</b></div><div><small>Vou pagar</small><b>R$ ' + brl(totPg) + '</b></div><div><small>Frete incluído</small><b>R$ ' + brl(totFr) + '</b></div>' +
            '<div class="eco"><small>CBS recuperada (crédito)</small><b>R$ ' + brl(Math.max(0, totPg - totCu)) + '</b></div></div>' +
            '<div class="au-n"><i class="fas fa-info-circle"></i> Cada item vai para o fornecedor de <b>menor custo unitário</b>. O frete do fornecedor é <b>rateado entre os itens que ele vai entregar</b> (proporcional ao valor de cada um) e entra no custo do produto. Sem CBS nem frete informados, vale o preço digitado como o valor que a empresa vai pagar.</div></div>';
        Swal.fire({ title: '', html: h, width: 960, showConfirmButton: false, showCloseButton: true });
    });

    // CBS e frete de cada fornecedor
    $('#ctHead').on('click', '.ct-opt .seg button', function () {
        var c = E.cols[$(this).closest('th').data('c')], v = $(this).data('imp');
        c.imp = c.imp === v ? '' : v; guardar(); desenhar();
    });
    $('#ctHead').on('change', '.fr-i', function () {
        var c = E.cols[$(this).closest('th').data('c')], v = num($(this).val());
        c.frete = v > 0 ? v.toFixed(2).replace('.', ',') : ''; E.win = E.win; guardar(); desenhar();
    });
    $('#ctHead').on('keydown', '.fr-i', function (e) { if (e.key === 'Enter') { e.preventDefault(); $(this).trigger('change'); } });

    $('#ctHead').on('change', '.ct-sel', function () {
        var i = $(this).closest('th').data('c'); E.cols[i].forn = $(this).val(); guardar(); desenhar();
    });
    $('#ctHead').on('click', '.ct-x', function () {
        var i = $(this).closest('th').data('c'); E.cols.splice(i, 1); E.win = {}; guardar(); desenhar();
    });
    $('#ctAdd').on('click', function () { if (E.cols.length < MAXF) { E.cols.push({ forn: '', p: {} }); guardar(); desenhar(); } });
    // digitar preco: atualiza so os destaques e totais, sem redesenhar (nao perde o foco)
    $('#ctBody').on('input', 'input.p', function () {
        var $td = $(this).closest('td'), i = $td.data('c'), id = $td.closest('tr').data('i');
        E.cols[i].p[id] = $(this).val(); guardar();
    });
    function paiRolavel(el) {
        for (var p = el.parentElement; p && p !== document.body && p !== document.documentElement; p = p.parentElement) {
            var o = getComputedStyle(p).overflowY;
            if ((o === 'auto' || o === 'scroll') && p.scrollHeight > p.clientHeight + 2) return p;
        }
        return null;
    }
    function irPara(el) {
        if (!el) return;
        // foco normal do navegador (rola como no Tab, respeitando o scroll-margin dos campos)
        try { el.focus(); el.select(); } catch (e) {}
        // o focus() dispara o blur do campo anterior, que redesenha a tabela: este elemento pode ter sido trocado por outro
        if (!document.body.contains(el)) return;
        var bar = document.querySelector('.ct-bar'), alt = bar ? bar.offsetHeight : 0;
        var r = el.getBoundingClientRect(), topo = 220, base = window.innerHeight - alt - 80;
        if (r.top >= topo && r.bottom <= base) return;
        var dy = r.top - (topo + (base - topo) / 2 - r.height / 2), pai = paiRolavel(el);
        if (pai) pai.scrollTop += dy; else { window.scrollBy(0, dy); document.documentElement.scrollTop += 0; }
    }
    // ao sair do campo: recalcula e devolve o foco ao campo de destino (Enter/Tab/clique), que seria perdido no redesenho
    $('#ctBody').on('blur', 'input.p', function (ev) {
        var rt = ev.relatedTarget, alvo = null;
        if (rt && $(rt).is('input.p')) { var $t = $(rt).closest('td'); alvo = { c: $t.data('c'), i: $t.closest('tr').data('i') }; }
        desenhar();
        if (alvo) { var el = $('#ctBody tr[data-i="' + alvo.i + '"] td[data-c="' + alvo.c + '"] input.p:not(:disabled)')[0]; irPara(el); }
    });
    // Enter / seta para baixo: proximo preco (desce na coluna; no fim vai ao topo da proxima). Seta para cima: anterior.
    // Setas para os lados trocam de fornecedor (mesmo item) quando o cursor esta no inicio/fim do texto.
    $('#ctBody').on('keydown', 'input.p', function (ev) {
        var k = ev.key, ir = null;
        if (k !== 'Enter' && k !== 'ArrowDown' && k !== 'ArrowUp' && k !== 'ArrowLeft' && k !== 'ArrowRight') return;
        var self = this, $td = $(this).closest('td'), c0 = $td.data('c'), i0 = $td.closest('tr').data('i');
        var lista = [];
        for (var c = 0; c < E.cols.length; c++) { $('#ctBody input.p:not(:disabled)').each(function () { if ($(this).closest('td').data('c') === c) lista.push(this); }); }
        var pos = lista.indexOf(this);
        if (k === 'Enter' || k === 'ArrowDown') { ir = lista[pos + 1]; }
        else if (k === 'ArrowUp') { ir = lista[pos - 1]; }
        else {
            var lado = k === 'ArrowLeft' ? -1 : 1;
            if (lado < 0 && this.selectionStart !== 0) return;
            if (lado > 0 && this.selectionEnd !== this.value.length) return;
            for (var cc = c0 + lado; cc >= 0 && cc < E.cols.length && !ir; cc += lado) {
                ir = $('#ctBody tr[data-i="' + i0 + '"] td[data-c="' + cc + '"] input.p:not(:disabled)')[0];
            }
        }
        ev.preventDefault();
        if (ir) irPara(ir); else if (k === 'Enter') $(this).blur();
    });
    $('#ctBody').on('focus', 'input.p', function () { var el = this; setTimeout(function () { try { el.select(); } catch (e) {} }, 0); });
    $('#ctBody').on('mousedown touchstart', '.esc', function (e) {
        e.preventDefault();
        var $td = $(this).closest('td'), i = $td.data('c'), id = $td.closest('tr').data('i');
        E.win[id] = i; guardar(); desenhar();
    });
    // PDF (mPDF) e Excel: levam os fornecedores das colunas; sem fornecedor escolhido saem 3 colunas em branco
    var IDS = {!! json_encode(collect($sols)->pluck('id')->implode(',')) !!};
    var URL_PDF = {!! json_encode(route('solicitacaoCompra.cotacaoPdf', ['id' => $solicitacao->id])) !!};
    var URL_XLS = {!! json_encode(route('solicitacaoCompra.cotacaoExcel', ['id' => $solicitacao->id])) !!};
    var URL_LINK = {!! json_encode(route('solicitacaoCompra.cotacaoLink', ['id' => $solicitacao->id])) !!};
    var URL_RESP = {!! json_encode(route('solicitacaoCompra.cotacaoRespostas', ['id' => $solicitacao->id])) !!};
    function fornsTela() { var v = []; E.cols.forEach(function (c) { if (c.forn && v.indexOf(c.forn) < 0) v.push(c.forn); }); return v; }
    function urlDe(base, f) { return base + '?ids=' + encodeURIComponent(IDS) + (f ? '&forn=' + f : ''); }
    // PDF e Excel: uma unica folha em branco, sem nome de fornecedor (serve para qualquer fornecedor preencher)
    $('#ctImp').on('click', function () { window.open(urlDe(URL_PDF, ''), '_blank'); });
    $('#ctXls').on('click', function () { location.href = urlDe(URL_XLS, ''); });

    function copiar(txt) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(txt);
        var t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); } catch (e) {} document.body.removeChild(t); return Promise.resolve();
    }
    var URL_LINK_EMAIL = {!! json_encode(route('solicitacaoCompra.cotacaoLinkEmail', ['id' => $solicitacao->id])) !!};
    var gerandoLink = false;
    // um clique no icone da coluna: gera o link do fornecedor e mostra as formas de enviar
    $('#ctHead').on('click', '.ct-lk', function () { gerarLink(E.cols[$(this).closest('th').data('c')].forn); });
    function gerarLink(forn, confirmar) {
        if (gerandoLink) return;
        if (!forn) return;
        gerandoLink = true;
        Swal.fire({ type: 'info', icon: 'info', title: 'Gerando link...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
        $.ajax({ url: URL_LINK + '?ids=' + encodeURIComponent(IDS), type: 'POST', dataType: 'json', global: false, timeout: 20000, data: { _token: $('meta[name="csrf-token"]').attr('content'), fornecedor_id: forn, confirmar: confirmar ? 1 : 0 } })
            .always(function () { gerandoLink = false; })
            .done(function (d) {
                if (d && d.type === 'existe') {
                    try { Swal.close(); } catch (e) {}
                    setTimeout(function () {
                        Swal.fire({
                            type: 'warning', icon: 'warning', title: 'Já existe um link',
                            html: 'Este fornecedor já tem um link nesta cotação (gerado em ' + esc(d.gerado) + (d.respondido ? ', <b>já respondido</b>' : '') + ').<br><br>Gerar de novo <b>invalida o link anterior</b>' + (d.respondido ? ', mas a resposta recebida é mantida' : '') + '. Só existe um link por fornecedor.',
                            showCancelButton: true, confirmButtonText: 'Gerar novo link', cancelButtonText: 'Cancelar'
                        }).then(function (r) { if (r.value || r.isConfirmed) setTimeout(function () { gerarLink(forn, true); }, 200); });
                    }, 200);
                    return;
                }
                // fecha a janela "Gerando link..." antes de abrir a seguinte (duas seguidas travavam a tela)
                try { Swal.close(); } catch (e) {}
                setTimeout(function () {
                    try { mostrarLink(d); }
                    catch (e) {
                        if (window.console) console.error(e);
                        Swal.fire({ title: 'Link gerado', html: '<input class="swal2-input" readonly onfocus="this.select()" value="' + esc(d && d.url) + '" style="font-size:13px;width:90%">' });
                    }
                }, 200);
            })
            .fail(function (x) { var r = x.responseJSON || {}; Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível gerar', html: r.html || r.message || 'Tente novamente.' }); });
    }
    function mostrarLink(d) {
        // Texto do WhatsApp: *negrito*, emojis e quebras de linha. A imagem com a logo aparece na prévia do link quando o endereço é público.
        // Sem emojis de 4 bytes: o WhatsApp Web mostra "�" no lugar deles quando vêm pelo link wa.me. Só texto, *negrito*, _itálico_ e símbolos simples.
        var msg = '*' + (d.empresa || 'Cotação') + '*\n' +
            '_Solicitação de cotação de preços_\n' +
            '\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\u2501\n\n' +
            'Olá, *' + (d.fornecedor || '') + '*\n' +
            'Precisamos do seu orçamento' + (d.obra ? ' para a obra *' + d.obra + '*' : '') + '.\n\n' +
            '\u279C Informe o preço unitário de cada item (leva poucos minutos):\n' +
            d.url + '\n\n' +
            '\u2022 Responder até *' + (d.validade || '') + '*\n' +
            '\u2022 Informe se o preço é *com ou sem CBS/IPI* e se há *frete*\n\n' +
            'Obrigado!';
        // No computador abre direto o WhatsApp Web (sem a página intermediária); no celular, o app pelo wa.me.
        var celular = /Mobi|Android|iPhone|iPod/i.test(navigator.userAgent || '');
        var zap = (celular ? 'https://wa.me/' + (d.fone || '') + '?text=' : 'https://web.whatsapp.com/send?phone=' + (d.fone || '') + '&text=') + encodeURIComponent(msg);
        var ini = String(d.fornecedor || '?').trim().charAt(0).toUpperCase();
        var h = '<div class="lk">' +
            '<div class="lk-top"><div class="lk-av">' + esc(ini) + '</div><div class="lk-tt"><small>Link de cotação para</small><b>' + esc(d.fornecedor) + '</b></div></div>' +
            '<div class="lk-box"><i class="fas fa-link"></i><input id="lkUrl" readonly value="' + esc(d.url) + '" onfocus="this.select()"><button type="button" id="lkCopiar" title="Copiar link"><i class="fas fa-copy"></i> Copiar</button></div>' +
            '<div class="lk-val"><i class="far fa-clock"></i> Válido até ' + esc(d.validade) + ' &middot; nada é enviado sozinho</div>' +
            '<div class="lk-sep"><span>Enviar por</span></div>' +
            '<a class="lk-op zap" href="' + zap + '" target="_blank" rel="noopener"><span class="ic"><i class="fab fa-whatsapp"></i></span><span class="tx"><b>WhatsApp</b><small>' + (d.fone ? esc(d.fone) : 'escolher o contato') + '</small></span><i class="fas fa-chevron-right sg"></i></a>' +
            '<button type="button" class="lk-op cop" id="lkCopMsg"><span class="ic"><i class="fas fa-paste"></i></span><span class="tx"><b>Copiar mensagem</b><small>para colar no WhatsApp que já está aberto</small></span><i class="fas fa-copy sg"></i></button>' +
            '<div class="lk-op mail lk-mailbox"><span class="ic"><i class="fas fa-envelope"></i></span><span class="tx"><b>E-mail</b><input type="email" id="lkEmailEnd" value="' + esc(d.email || '') + '" placeholder="digite o e-mail de destino" autocomplete="off"><small id="lkEmailSt">' + (d.email ? 'Endereço do cadastro. Pode alterar para testar.' : 'Fornecedor sem e-mail no cadastro. Digite um endereço.') + '</small></span><button type="button" class="lk-send" id="lkEmail"><i class="fas fa-paper-plane"></i> Enviar</button></div>' +
            '</div>';
        Swal.fire({ title: '', html: h, width: 480, showConfirmButton: false, showCloseButton: true, onOpen: function () { $('#lkUrl').trigger('select'); }, didOpen: function () { $('#lkUrl').trigger('select'); } });
        $('#lkCopMsg').on('click', function () {
            var b = $(this), sm = b.find('small'), antes = sm.text();
            copiar(msg).then(function () { b.addClass('ok'); sm.html('<i class="fas fa-check"></i> Copiada! Cole na conversa com Ctrl+V'); setTimeout(function () { b.removeClass('ok'); sm.text(antes); }, 4000); });
        });
        $('#lkCopiar').on('click', function () { var b = $(this); copiar(d.url).then(function () { b.addClass('ok').html('<i class="fas fa-check"></i> Copiado'); }); });
        $('#lkEmail').on('click', function () {
            var b = $(this), sm = $('#lkEmailSt'), end = $.trim($('#lkEmailEnd').val() || '');
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(end)) { sm.css('color', '#b91c1c').text('Digite um e-mail válido.'); $('#lkEmailEnd').trigger('focus'); return; }
            b.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Enviando'); sm.css('color', '').text('Enviando para ' + end + '...');
            $.ajax({ url: URL_LINK_EMAIL + '?ids=' + encodeURIComponent(IDS), type: 'POST', dataType: 'json', global: false, timeout: 30000, data: { _token: $('meta[name="csrf-token"]').attr('content'), lid: d.lid, url: d.url, email: end } })
                .done(function () { b.prop('disabled', false).html('<i class="fas fa-redo"></i> Reenviar'); sm.css('color', '#15803d').html('<i class="fas fa-check"></i> Enviado para ' + esc(end)); })
                .fail(function (x) { var r = x.responseJSON || {}; b.prop('disabled', false).html('<i class="fas fa-paper-plane"></i> Enviar'); sm.css('color', '#b91c1c').text(String(r.html || 'Não foi possível enviar o e-mail.').replace(/<[^>]*>/g, '')); });
        });
    }

    var URL_LINKS_LIMPAR = {!! json_encode(route('solicitacaoCompra.cotacaoLinksLimpar', ['id' => $solicitacao->id])) !!};
    var URL_LINKS = {!! json_encode(route('solicitacaoCompra.cotacaoLinks', ['id' => $solicitacao->id])) !!};
    // todos os links ja gerados para estas solicitacoes, com o estado de cada um
    $('#ctLinks').on('click', function () {
        Swal.fire({ type: 'info', icon: 'info', title: 'Carregando links...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
        $.ajax({ url: URL_LINKS + '?ids=' + encodeURIComponent(IDS), dataType: 'json', global: false, timeout: 20000 }).done(function (d) {
            try { Swal.close(); } catch (e) {}
            setTimeout(function () {
                var ls = d.links || [], rot = { respondido: 'Respondido', aguardando: 'Aguardando', expirado: 'Expirado' };
                var h = '<div class="lg">';
                if (!ls.length) h += '<div class="lg-vz"><i class="fas fa-link"></i>Nenhum link gerado ainda.<small>Use o ícone de corrente no topo da coluna do fornecedor.</small></div>';
                ls.forEach(function (l) {
                    h += '<div class="lg-it"><div class="lg-av">' + esc(String(l.fornecedor || '?').charAt(0).toUpperCase()) + '</div><div class="lg-tx"><b>' + esc(l.fornecedor) + '</b>' +
                        '<small>Gerado em ' + esc(l.gerado) + (l.usuario ? ' por ' + esc(l.usuario) : '') + (l.status === 'respondido' ? ' · respondeu em ' + esc(l.respondido) : ' · válido até ' + esc(l.validade)) + '</small>' +
                        '<small class="lg-ab ' + (l.email_enviado ? 'env' : 'nao') + '"><i class="far fa-envelope"></i> ' + (l.email_enviado ? 'E-mail enviado para ' + esc(l.email_enviado_para) + ' em ' + esc(l.email_enviado_em) + (l.email_enviado_vezes > 1 ? ' · ' + l.email_enviado_vezes + ' envios' : '') : 'Nenhum e-mail enviado') + '</small>' +
                        '<small class="lg-ab ' + (l.abriu ? 'sim' : 'nao') + '"><i class="far fa-eye' + (l.abriu ? '' : '-slash') + '"></i> ' + (l.abriu ? 'Abriu o link em ' + esc(l.aberto_primeira) + (l.aberto_vezes > 1 ? ' · ' + l.aberto_vezes + ' acessos, o último em ' + esc(l.aberto_ultima) : '') : 'Ainda não abriu o link') + '</small></div>' +
                        '<span class="lg-st ' + esc(l.status) + '">' + rot[l.status] + '</span>' +
                        '<button type="button" class="lg-nv" data-f="' + esc(l.fornecedor_id) + '" title="Gerar novo link (o anterior deixa de valer)"><i class="fas fa-redo"></i></button></div>';
                });
                if (d.duplicados > 0) h += '<button type="button" class="lg-dup" id="lgDup"><i class="fas fa-trash-alt"></i> Excluir ' + d.duplicados + (d.duplicados === 1 ? ' link duplicado' : ' links duplicados') + '</button>';
                h += '<div class="lg-ob">Há um único link por fornecedor. Por segurança ele não fica guardado: para reenviar, gere de novo (<i class="fas fa-redo"></i>) e o anterior deixa de valer.</div></div>';
                Swal.fire({ title: 'Links gerados', html: h, width: 560, showConfirmButton: false, showCloseButton: true });
                $('#lgDup').on('click', function () {
                    Swal.fire({ type: 'warning', icon: 'warning', title: 'Excluir duplicados?', html: 'Fica um link por fornecedor: o que já tem resposta, ou o mais recente.<br>Os links excluídos deixam de funcionar.', showCancelButton: true, confirmButtonText: 'Sim, excluir', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc2626' }).then(function (r) {
                        if (!(r.value || r.isConfirmed)) return;
                        Swal.fire({ type: 'info', icon: 'info', title: 'Excluindo...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
                        $.ajax({ url: URL_LINKS_LIMPAR + '?ids=' + encodeURIComponent(IDS), type: 'POST', dataType: 'json', global: false, timeout: 20000, data: { _token: $('meta[name="csrf-token"]').attr('content') } })
                            .done(function (x) { Swal.fire({ type: 'success', icon: 'success', title: 'Pronto', text: x.excluidos + (x.excluidos === 1 ? ' link excluído.' : ' links excluídos.'), timer: 1600, showConfirmButton: false }).then(function () { $('#ctLinks').trigger('click'); }); })
                            .fail(function () { Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível excluir', text: 'Tente novamente.' }); });
                    });
                });
                $('.lg-nv').on('click', function () { var f = String($(this).data('f')); Swal.close(); setTimeout(function () { gerarLink(f); }, 200); });
            }, 200);
        }).fail(function () { Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível carregar', text: 'Tente novamente.' }); });
    });

    // traz para a tela os precos que os fornecedores enviaram pelo link
    $('#ctResp').on('click', function () {
        Swal.fire({ type: 'info', icon: 'info', title: 'Buscando respostas...', allowOutsideClick: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
        $.ajax({ url: URL_RESP + '?ids=' + encodeURIComponent(IDS), dataType: 'json', global: false }).done(function (d) {
            var rs = d.respostas || [], usados = [];
            var recus = [];
            rs.forEach(function (r) {
                if (r.recusou) { recus.push(r); return; }
                var i = -1;
                E.cols.forEach(function (c, k) { if (c.forn === String(r.fornecedor_id)) i = k; });
                if (i < 0) { i = E.cols.findIndex(function (c) { return !c.forn; }); }
                if (i < 0 && E.cols.length < MAXF) { E.cols.push({ forn: '', p: {} }); i = E.cols.length - 1; }
                if (i < 0) return;
                E.cols[i].forn = String(r.fornecedor_id);
                if (r.impostos) E.cols[i].imp = r.impostos;
                if (r.frete) { var mf = String(r.frete).match(/^COM ([0-9.,]+)/); E.cols[i].frete = mf ? mf[1] : ''; }
                Object.keys(r.precos || {}).forEach(function (id) { E.cols[i].p[id] = r.precos[id]; });
                usados.push('<b>' + esc(r.fornecedor) + '</b> em ' + esc(r.em) + (r.impostos ? ' · <b>' + esc(r.impostos) + ' CBS/IPI</b>' : '') + (r.frete ? ' · <b>' + (r.frete.indexOf('SEM') === 0 ? 'SEM frete' : 'COM frete' + (r.frete.length > 4 ? ' R$ ' + esc(r.frete.substr(4)) : '')) + '</b>' : '') + (r.prazo ? ' · prazo: ' + esc(r.prazo) : '') + (r.cond ? ' · pgto: ' + esc(r.cond) : '') + (r.obs ? '<br><small>' + esc(r.obs) + '</small>' : ''));
            });
            if (rs.length > recus.length) { E.win = {}; guardar(); desenhar(); }
            recus.forEach(function (r) { usados.push('<b>' + esc(r.fornecedor) + '</b> <span style="color:#b42318;font-weight:700">não vai cotar</span> (' + esc(r.em) + ')' + (r.obs ? '<br><small>' + esc(r.obs) + '</small>' : '')); });
            Swal.fire({ type: rs.length ? 'success' : 'info', icon: rs.length ? 'success' : 'info', title: rs.length ? rs.length + (rs.length === 1 ? ' resposta recebida' : ' respostas recebidas') : 'Nenhuma resposta ainda',
                html: (usados.join('<br>') || '') + (d.pendentes ? '<br><small>' + d.pendentes + (d.pendentes === 1 ? ' link ainda sem resposta.' : ' links ainda sem resposta.') + '</small>' : '') });
        }).fail(function () { Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível buscar', text: 'Tente novamente.' }); });
    });

    $('#ctGerar').on('click', function () {
        var linhas = [], semPreco = 0;
        ITENS.forEach(function (it) { var w = vencedor(it); if (w >= 0) linhas.push({ it: it, c: E.cols[w] }); else semPreco++; });
        if (!linhas.length) { Swal.fire({ type: 'warning', icon: 'warning', title: 'Nada para gerar', text: 'Informe o preço de ao menos um fornecedor.' }); return; }
        var fs = {}; linhas.forEach(function (l) { fs[l.c.forn] = true; });
        var nf = Object.keys(fs).length;
        Swal.fire({
            type: 'question', icon: 'question', title: 'Gerar ' + nf + (nf === 1 ? ' pedido?' : ' pedidos?'),
            html: linhas.length + (linhas.length === 1 ? ' item' : ' itens') + ' com o fornecedor escolhido em cada um.' + (semPreco ? '<br><b>' + semPreco + (semPreco === 1 ? ' item sem preço fica' : ' itens sem preço ficam') + ' de fora.</b>' : ''),
            showCancelButton: true, confirmButtonText: 'Sim, gerar', cancelButtonText: 'Cancelar'
        }).then(function (r) {
            if (!(r.value || r.isConfirmed)) return;
            var token = $('meta[name="csrf-token"]').attr('content'), grupos = {}, ordem = [];
            linhas.forEach(function (l) { if (!grupos[l.it.sid]) { grupos[l.it.sid] = []; ordem.push(l.it.sid); } grupos[l.it.sid].push(l); });
            var freteSid = {}; // {sid: {fornecedorId: R$}}
            (function () {
                var porForn = {};
                linhas.forEach(function (l) { var v = pagarUn(l.c, num(l.c.p[l.it.id])) * l.it.qtd; var o = porForn[l.c.forn] = porForn[l.c.forn] || { c: l.c, total: 0, sids: {}, ordem: [] }; o.total += v; if (!(l.it.sid in o.sids)) { o.sids[l.it.sid] = 0; o.ordem.push(l.it.sid); } o.sids[l.it.sid] += v; });
                Object.keys(porForn).forEach(function (fid) {
                    var o = porForn[fid], fr = freteDe(o.c), resto = fr; if (!(fr > 0) || !(o.total > 0)) return;
                    o.ordem.forEach(function (sid, i) {
                        var parte = i === o.ordem.length - 1 ? resto : Math.round(fr * o.sids[sid] / o.total * 100) / 100;
                        resto = Math.round((resto - parte) * 100) / 100;
                        (freteSid[sid] = freteSid[sid] || {})[fid] = parte;
                    });
                });
            })();
            var $b = $('#ctGerar').prop('disabled', true), feitos = [];
            Swal.fire({ type: 'info', icon: 'info', title: 'Gerando pedidos...', allowOutsideClick: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
            function terminar() {
                try { localStorage.removeItem(CHAVE); } catch (e) {}
                Swal.fire({ type: 'success', icon: 'success', title: 'Pedidos gerados', html: feitos.length + (feitos.length === 1 ? ' solicitação atendida.' : ' solicitações atendidas.'), timer: 2000, showConfirmButton: false }).then(function () { location.href = VOLTA; });
                setTimeout(function () { location.href = VOLTA; }, 2200);
            }
            function falhou(sid, msg) {
                $b.prop('disabled', false);
                var nr = (grupos[sid][0].it.nr) || sid;
                Swal.fire({ type: 'error', icon: 'error', title: 'Parou na solicitação ' + nr, html: (msg || 'Não foi possível gerar os pedidos.') + (feitos.length ? '<br><br>Já geradas: ' + feitos.join(', ') + '. Atualize a página antes de tentar de novo.' : '') });
            }
            function proxima(k) {
                if (k >= ordem.length) { terminar(); return; }
                var sid = ordem[k], fd = new FormData();
                fd.append('_token', token); fd.append('frete_total', '0');
                // frete de cada fornecedor (da cotacao), dividido entre as solicitacoes pelo valor dos itens de cada uma
                Object.keys(freteSid[sid] || {}).forEach(function (fid) { fd.append('frete_fornecedor[' + fid + ']', String(freteSid[sid][fid].toFixed(2)).replace('.', ',')); });
                grupos[sid].forEach(function (l) {
                    var key = 'itens[' + l.it.id + ']';
                    fd.append(key + '[selecionado]', '1'); fd.append(key + '[fornecedor_id]', l.c.forn);
                    fd.append(key + '[quantidade]', String(l.it.qtd).replace('.', ',')); fd.append(key + '[valor_unitario]', String(num(l.c.p[l.it.id])).replace('.', ','));
                    fd.append(key + '[desconto_tipo]', 'V'); fd.append(key + '[desconto_valor]', '0');
                });
                $.ajax({ url: URL_GERAR.replace('__ID__', sid), type: 'POST', dataType: 'json', data: fd, processData: false, contentType: false, global: false })
                    .done(function (r) { if (r && r.type === 'success') { feitos.push(grupos[sid][0].it.nr); proxima(k + 1); } else { falhou(sid, r && r.html); } })
                    .fail(function (x) { var r = x.responseJSON || {}; falhou(sid, r.html || r.message); });
            }
            proxima(0);
        });
    });

    $('.ct-bar').appendTo('body');
    // a barra ocupa so a largura do conteudo (nao passa por baixo do menu lateral)
    function posBarra() {
        var el = document.querySelector('.ct'); if (!el) return;
        var r = el.getBoundingClientRect(), l = Math.max(0, r.left), w = Math.min(r.width, window.innerWidth - l);
        $('.ct-bar').css({ left: l + 'px', right: 'auto', width: w + 'px' });
    }
    $(window).on('resize', posBarra); posBarra(); setTimeout(posBarra, 300);
    desenhar();
})();
</script>
@endpush
