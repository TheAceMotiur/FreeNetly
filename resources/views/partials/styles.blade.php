<style>
:root{
  --bg:#f2f4f8;--panel:#fff;--ink:#1a1d29;--muted:#6b7280;--line:#e5e7ef;
  --accent:#3f5bd9;--accent-dark:#3147ab;--ok:#0f8a5f;--ok-bg:#e8f7f0;
  --err:#c62f2f;--err-bg:#fdeeee;--navy:#171b3f;--navy-soft:#2a3061;--navy-text:#c7cbe6;
}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
a{color:var(--accent);text-decoration:none}
.icon{flex:none}

/* Shell */
.shell{display:flex;min-height:100vh}
.sidebar{width:236px;flex:0 0 236px;background:var(--navy);color:var(--navy-text);display:flex;flex-direction:column;gap:10px;padding:18px 12px;position:sticky;top:0;height:100vh;overflow-y:auto}
.brand{display:flex;align-items:center;gap:10px;padding:2px 6px 14px;color:#fff;font-weight:700;font-size:18px}
.brand-mark{width:34px;height:34px;border-radius:9px;background:var(--accent);display:grid;place-items:center;color:#fff}
.brand-mark .icon{width:18px;height:18px}
.sidebar nav{display:flex;flex-direction:column;gap:2px}
.sidebar nav a{display:flex;align-items:center;gap:10px;color:var(--navy-text);padding:9px 10px;border-radius:7px;font-size:14px}
.sidebar nav a .icon{width:18px;height:18px;opacity:.9}
.sidebar nav a:hover{background:rgba(255,255,255,.07);color:#fff}
.sidebar nav a.active{background:var(--navy-soft);color:#fff;box-shadow:inset 3px 0 0 #7c93ff}
.nav-label{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#8a90bb;padding:14px 10px 4px}
.sidebar-foot{margin-top:auto;display:flex;gap:10px;align-items:center;padding:12px 6px 2px;border-top:1px solid rgba(255,255,255,.09)}
.avatar{width:32px;height:32px;border-radius:50%;background:var(--navy-soft);color:#fff;display:grid;place-items:center;font-weight:700;font-size:13px;flex:none}
.foot-mail{font-size:12px;color:#dfe2f5;word-break:break-all}
.foot-role{font-size:11px;color:#8a90bb;text-transform:uppercase;letter-spacing:.06em}
.content{flex:1;min-width:0;max-width:1180px;padding:22px 30px 44px}
.topbar{display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap}
.topbar h1{font-size:23px;margin:0;flex:1;font-weight:650}
.menu-btn{display:none;align-items:center;justify-content:center;width:38px;height:38px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);cursor:pointer}

/* Tools */
.tool-search{display:flex;align-items:center;gap:9px;background:#fff;border:1px solid var(--line);border-radius:9px;padding:9px 12px;margin-bottom:16px;max-width:430px;color:var(--muted)}
.tool-search input{border:0;outline:0;width:100%;font:inherit;background:transparent;color:var(--ink)}
.tool-search input::placeholder{color:var(--muted)}
.tool-sections{display:flex;flex-direction:column;gap:14px;margin-bottom:22px}
.tool-section{background:var(--panel);border:1px solid var(--line);border-radius:10px;overflow:hidden}
.tool-section summary{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 16px;font-weight:650;font-size:14px;border-bottom:1px solid var(--line)}
.tool-section summary::-webkit-details-marker{display:none}
.section-title{display:flex;align-items:center;gap:10px}
.section-title .icon{color:var(--accent)}
.chevron{color:var(--muted);transition:transform .15s}
.tool-section[open] .chevron{transform:rotate(180deg)}
.tool-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px 18px;padding:8px 8px 12px}
.tool-tile{display:flex;align-items:center;gap:10px;padding:9px 8px;border-radius:8px;color:var(--ink);font-size:14px}
.tool-tile:hover,.tool-tile.active{background:#f4f6ff;color:var(--accent-dark)}
.tool-tile.active{font-weight:650}
.mail-page-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px}
.mail-log{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.55;white-space:pre-wrap;word-break:break-word;margin:0;max-height:520px;overflow:auto}
.tile-icon{width:30px;height:30px;border-radius:50%;background:#eef1fb;color:var(--accent);display:grid;place-items:center;flex:none}
.tile-icon .icon{width:17px;height:17px}
[hidden]{display:none!important}

/* Dashboard */
.dashboard-layout{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:18px;align-items:start}
.dashboard-main{min-width:0}
.dashboard-main .tool-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
.dashboard-side{display:flex;flex-direction:column;gap:14px;position:sticky;top:18px}
.dash-card{background:var(--panel);border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.dash-card h2{font-size:14px;margin:0 0 10px;padding-bottom:10px;border-bottom:1px solid var(--line)}
.dash-list{margin:0;display:flex;flex-direction:column}
.dash-list div{display:flex;flex-direction:column;gap:2px;padding:8px 0;border-bottom:1px solid var(--line)}
.dash-list div:last-child{border-bottom:0;padding-bottom:0}
.dash-list dt{font-size:12px;color:var(--muted)}
.dash-list dd{margin:0;font-size:13px;font-weight:600;word-break:break-word}
.dash-list code{font-size:12px;font-weight:500}
.dash-more{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;margin-top:10px}

/* Buttons */
.btn{display:inline-flex;align-items:center;gap:6px;border:1px solid transparent;background:var(--accent);color:#fff;padding:9px 14px;border-radius:8px;font:inherit;font-weight:600;cursor:pointer}
.btn:hover{background:var(--accent-dark)}
.btn.ghost{background:#fff;border-color:var(--line);color:var(--ink)}
.btn.ghost:hover{background:#f6f7fb}
.btn.danger{background:#fff;border-color:#f3c9c9;color:var(--err)}
.btn.danger:hover{background:var(--err-bg)}
.btn.small{padding:6px 10px;font-size:13px}

/* Cards and panels */
.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin-bottom:18px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:10px;padding:15px}
.card .label{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:5px}
.card .value{font-size:17px;font-weight:650;word-break:break-word}
.card .sub{font-size:13px;color:var(--muted);margin-top:4px}
.panel{background:var(--panel);border:1px solid var(--line);border-radius:10px;padding:16px 16px 8px;margin-bottom:18px;overflow-x:auto}
.panel h2{font-size:15px;margin:0 0 12px}

/* Tables */
table{width:100%;border-collapse:collapse;font-size:14px}
th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);padding:8px 10px;border-bottom:1px solid var(--line)}
td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:middle}
tr:last-child td{border-bottom:0}
.badge{display:inline-block;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600}
.badge.ok{background:var(--ok-bg);color:var(--ok)}
.badge.off{background:#f2f3f6;color:var(--muted)}
.badge.warn{background:#fff4e5;color:#b45309}
.row-actions{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}

/* Forms */
form.inline{display:inline}
.field{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-bottom:12px}
.field label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600;color:#374151;flex:1;min-width:220px}
input[type=text],input[type=email],input[type=password],input[type=search],input[type=number]{width:100%;padding:9px 11px;border:1px solid #d3d7e3;border-radius:8px;font:inherit;background:#fff}
select{width:100%;padding:9px 11px;border:1px solid #d3d7e3;border-radius:8px;font:inherit;background:#fff}
input:focus,select:focus{outline:2px solid #c9d3fa;border-color:var(--accent)}

/* Notes */
.flash{padding:11px 14px;border-radius:9px;margin-bottom:16px;font-size:14px;border:1px solid}
.flash.ok{background:var(--ok-bg);border-color:#b7e6d2;color:#0b5e43}
.flash.err{background:var(--err-bg);border-color:#f3c9c9;color:#8f2222}
.flash code{background:#fff;padding:2px 6px;border-radius:4px;border:1px solid var(--line);word-break:break-all}
.bar{height:8px;border-radius:999px;background:#eceef5;overflow:hidden;margin-top:8px}
.bar span{display:block;height:100%;background:var(--accent)}
.muted{color:var(--muted)}
.notice{background:#fff8e6;border:1px solid #f3dfa6;color:#7a5407;border-radius:9px;padding:11px 14px;font-size:13px;margin-bottom:16px}
.tabs{display:flex;gap:6px;margin-bottom:14px;flex-wrap:wrap}
.tabs a{padding:6px 12px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--ink);font-size:13px;font-weight:600}
.tabs a.active{background:var(--accent);border-color:var(--accent);color:#fff}
.logs{background:#141a33;color:#e2e8f0;padding:14px;border-radius:10px;overflow:auto;max-height:520px;white-space:pre-wrap;word-break:break-word;font:12px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace;margin:0 0 6px}
.pager{display:flex;gap:8px;align-items:center;justify-content:space-between;padding:12px 0}
code{font-size:13px}

/* Login */
.login{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.login .box{width:100%;max-width:400px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:26px}
.login h1{font-size:20px;margin:0 0 4px}
.login p{margin:0 0 20px;color:var(--muted);font-size:14px}
.login .btn{width:100%;justify-content:center;margin-top:16px}
.login label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600;color:#374151;margin-bottom:12px}

.overlay{display:none}

.more summary{list-style:none;display:inline-block}
.more summary::-webkit-details-marker{display:none}
.more-box{display:flex;flex-direction:column;gap:6px;padding:8px 0;min-width:230px}
.more-box form{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.more-box input[type=text],
.more-box input[type=password],
.more-box select{padding:5px 8px;font-size:12px;width:140px}

/* File manager */
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.fm-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.fm-tools{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;align-items:start}
.fm-tool{min-width:0}
.fm-tool-row{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:8px;flex-wrap:wrap}
.fm-drop{border:2px dashed #c8cfdf;border-radius:10px;padding:14px;text-align:center;background:#fafbff;transition:border-color .15s,background .15s}
.fm-drop.over{border-color:var(--accent);background:#eef2ff}
.fm-drop-label{display:flex;flex-direction:column;gap:4px;align-items:center;cursor:pointer;font-size:14px}
.fm-drop-label input[type=file]{margin-top:8px;width:100%;max-width:280px;font-size:13px}
.fm-file-list{font-size:12px;margin-top:6px;word-break:break-word}
.fm-check{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#374151;white-space:nowrap}
.fm-check input[type=checkbox]{width:auto;margin:0}
.fm-bulk{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:#f8f9fd;margin-bottom:12px}
.fm-bulk-field{margin:0;min-width:0}
.fm-bulk-field input[type=text],.fm-bulk-field select{padding:6px 9px;font-size:13px;width:auto;min-width:150px}
.fm-bulk .btn:disabled{opacity:.5;cursor:not-allowed}
.fm-editor{display:flex;border:1px solid #d3d7e3;border-radius:8px;overflow:hidden;background:#fff;margin-top:12px}
.fm-gutter{flex:0 0 46px;padding:12px 8px;background:#f4f5fa;border-right:1px solid var(--line);color:#8a93a6;font:13px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;text-align:right;white-space:pre;overflow:hidden;user-select:none}
.fm-editor textarea{flex:1;min-width:0;border:0;border-radius:0;padding:12px;outline:0;resize:vertical;min-height:480px;font:13px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;tab-size:4;white-space:pre;background:#fff;color:var(--ink)}

/* WHM style admin */
.whm-body{background:#eef1f6}
.whm-top{position:sticky;top:0;z-index:60;background:#1d2b45;color:#dfe6f2;display:flex;align-items:center;gap:18px;padding:10px 18px}
.whm-brand{color:#fff;font-weight:750;font-size:17px;display:flex;align-items:center;gap:8px;white-space:nowrap}
.whm-brand span{background:#f2913d;color:#1d2b45;font-size:10px;font-weight:800;letter-spacing:.08em;padding:3px 6px;border-radius:4px}
.whm-search{display:flex;align-items:center;gap:8px;background:#2b3b59;border:1px solid #3b4d70;border-radius:7px;padding:7px 10px;flex:1;max-width:420px;color:#aebbd4}
.whm-search input{border:0;outline:0;background:transparent;color:#fff;font:inherit;width:100%}
.whm-search input::placeholder{color:#9aa8c3}
.whm-user{margin-left:auto;display:flex;align-items:center;gap:12px;font-size:13px}
.whm-mail{color:#c7d2e6;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.whm-logout{background:transparent;border:1px solid #4a5d82;color:#e6ecf7;border-radius:6px;padding:6px 10px;font:inherit;font-size:12px;cursor:pointer}
.whm-logout:hover{background:#2b3b59}
.whm-shell{display:flex;align-items:flex-start}
.whm-side{width:240px;flex:0 0 240px;background:#fff;border-right:1px solid #dfe4ee;min-height:calc(100vh - 54px);max-height:calc(100vh - 54px);position:sticky;top:54px;padding:10px 10px 12px;display:flex;flex-direction:column;overflow-y:auto}
.whm-side nav{display:flex;flex-direction:column;gap:1px}
.whm-side nav a{display:flex;align-items:center;gap:10px;padding:8px 10px;border-left:3px solid transparent;border-radius:0 6px 6px 0;color:#33415c;font-size:13.5px;line-height:1.2}
.whm-side nav a .icon{width:17px;height:17px;color:#7c89a3;flex:0 0 17px}
.whm-side nav a:hover{background:#f2f5fb;color:#1d2b45}
.whm-side nav a:hover .icon{color:#41557a}
.whm-side nav a.active{background:#edf2fd;color:#1d3f8f;font-weight:600;border-left-color:#2f6fdb}
.whm-side nav a.active .icon{color:#2f6fdb}
.whm-side .nav-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#8b98b1;padding:16px 10px 5px}
.whm-side .nav-label:first-child{padding-top:4px}
.whm-side-foot{margin-top:auto;padding:12px 10px 0;font-size:11px;color:#93a0b8;border-top:1px solid #e5e9f2;display:flex;flex-direction:column;gap:2px}
.whm-side-foot .whm-ver{font-weight:600;color:#6b7a99}
.whm-main{flex:1;min-width:0;max-width:1280px;padding:20px 26px 44px}
.whm-home-layout{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:18px;align-items:start}
.whm-home-main{min-width:0}
.whm-home-main .tool-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
.whm-home-side{display:flex;flex-direction:column;gap:14px;position:sticky;top:72px}
.whm-service-list{display:flex;flex-direction:column;gap:8px}
.whm-service-row{display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:13px}
.whm-heading{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:16px}
.whm-heading h1{font-size:22px;margin:0;flex:1}
.whm-mobile-nav{display:none;gap:6px;overflow-x:auto;background:#fff;border-bottom:1px solid #e1e5ee;padding:8px 12px}
.whm-mobile-nav a{font-size:13px;font-weight:600;color:#33415c;padding:6px 10px;border-radius:6px;border:1px solid #e1e5ee;white-space:nowrap}

/* Mobile */
@media (max-width:900px){
  .content{padding:16px 16px 36px}
  .topbar h1{font-size:20px}
  .js .sidebar{position:fixed;left:0;top:0;bottom:0;height:100%;width:264px;z-index:50;transform:translateX(-100%);transition:transform .2s ease;box-shadow:0 0 40px rgba(0,0,0,.35)}
  .js .sidebar.open{transform:none}
  .js .overlay{display:block;position:fixed;inset:0;background:rgba(9,12,30,.5);z-index:40}
  .menu-btn{display:inline-flex}
  .cards{grid-template-columns:repeat(auto-fill,minmax(145px,1fr))}
  .whm-search{display:none}
  .whm-mail{display:none}
  .whm-side{display:none}
  .whm-mobile-nav{display:flex}
  .whm-main{padding:16px}
}
@media (max-width:700px){
  .field label{min-width:100%;flex-basis:100%}
  .mail-table thead{display:none}
  .mail-table,.mail-table tbody,.mail-table tr,.mail-table td{display:block;width:100%}
  .mail-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .mail-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .mail-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .mail-table td.mail-actions{display:block;padding-top:8px}
  .mail-table td.mail-actions::before,.mail-table td.mail-empty::before{display:none}
  .mail-table td.mail-empty{display:block}
  .mail-table .row-actions{justify-content:flex-start}
  .alias-table thead{display:none}
  .alias-table,.alias-table tbody,.alias-table tr,.alias-table td{display:block;width:100%}
  .alias-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .alias-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .alias-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .alias-table td.alias-actions{display:block;padding-top:8px}
  .alias-table td.alias-actions::before,.alias-table td.alias-empty::before{display:none}
  .alias-table td.alias-empty{display:block}
  .alias-table .row-actions{justify-content:flex-start}
  .dns-table thead{display:none}
  .dns-table,.dns-table tbody,.dns-table tr,.dns-table td{display:block;width:100%}
  .dns-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .dns-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .dns-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .dns-table td.dns-actions{display:block;padding-top:8px}
  .dns-table td.dns-actions::before,.dns-table td[colspan]::before{display:none}
  .dns-table td[colspan]{display:block}
  .dns-table .row-actions{justify-content:flex-start}
  .reseller-package-table thead,.reseller-account-table thead{display:none}
  .reseller-package-table,.reseller-package-table tbody,.reseller-package-table tr,.reseller-package-table td,
  .reseller-account-table,.reseller-account-table tbody,.reseller-account-table tr,.reseller-account-table td{display:block;width:100%}
  .reseller-package-table tr,.reseller-account-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .reseller-package-table td,.reseller-account-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .reseller-package-table td::before,.reseller-account-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .reseller-account-table td.reseller-actions{display:block;padding-top:8px}
  .reseller-account-table td.reseller-actions::before,.reseller-package-table td.reseller-empty::before,.reseller-account-table td.reseller-empty::before{display:none}
  .reseller-package-table td.reseller-empty,.reseller-account-table td.reseller-empty{display:block}
  .reseller-account-table .row-actions{justify-content:flex-start}
  .panel-user-table thead,.admin-reseller-table thead{display:none}
  .panel-user-table,.panel-user-table tbody,.panel-user-table tr,.panel-user-table td,
  .admin-reseller-table,.admin-reseller-table tbody,.admin-reseller-table tr,.admin-reseller-table td{display:block;width:100%}
  .panel-user-table tr,.admin-reseller-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .panel-user-table td,.admin-reseller-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .panel-user-table td::before,.admin-reseller-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .panel-user-table td.user-actions,.admin-reseller-table td.admin-reseller-actions{display:block;padding-top:8px}
  .panel-user-table td.user-actions::before,.admin-reseller-table td.admin-reseller-actions::before,.panel-user-table td.user-empty::before,.admin-reseller-table td.admin-reseller-empty::before{display:none}
  .panel-user-table td.user-empty,.admin-reseller-table td.admin-reseller-empty{display:block}
  .panel-user-table .row-actions,.admin-reseller-table .row-actions{justify-content:flex-start}
  .account-table thead{display:none}
  .account-table,.account-table tbody,.account-table tr,.account-table td{display:block;width:100%}
  .account-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .account-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .account-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .account-table td.account-actions{display:block;padding-top:8px}
  .account-table td.account-actions::before,.account-table td.account-empty::before{display:none}
  .account-table td.account-empty{display:block}
  .account-table .row-actions{justify-content:flex-start}
  .hosting-package-table thead{display:none}
  .hosting-package-table,.hosting-package-table tbody,.hosting-package-table tr,.hosting-package-table td{display:block;width:100%}
  .hosting-package-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .hosting-package-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important}
  .hosting-package-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .hosting-package-table td.hosting-package-actions{display:block;padding-top:8px}
  .hosting-package-table td.hosting-package-actions::before,.hosting-package-table td.hosting-package-empty::before{display:none}
  .hosting-package-table td.hosting-package-empty{display:block}
  .hosting-package-table .row-actions{justify-content:flex-start}
  .website-table thead{display:none}
  .website-table,.website-table tbody,.website-table tr,.website-table td{display:block;width:100%}
  .website-table tr{border:1px solid var(--line);border-radius:9px;padding:8px 0;margin-bottom:10px}
  .website-table td{border:0;padding:5px 12px;display:flex;justify-content:space-between;gap:12px;align-items:center;text-align:left!important;overflow-wrap:anywhere}
  .website-table td::before{content:attr(data-label);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);flex:0 0 86px}
  .website-table td[data-label="Domain"]{display:block}
  .website-table td[data-label="Domain"]::before{display:block;margin-bottom:2px}
  .website-table td > div{min-width:0;overflow-wrap:anywhere}
  .website-table td.website-actions{display:block;padding-top:8px}
  .website-table td.website-actions::before,.website-table td.website-empty::before{display:none}
  .website-table td.website-empty{display:block}
  .website-table .row-actions{justify-content:flex-start}
}
@media (max-width:1150px){
  .whm-home-layout{grid-template-columns:1fr}
  .whm-home-side{position:static}
}
@media (max-width:1100px){
  .dashboard-main .tool-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media (max-width:900px){
  .dashboard-layout{grid-template-columns:1fr}
  .dashboard-side{position:static}
}
@media (max-width:520px){
  .dashboard-main .tool-grid{grid-template-columns:1fr}
  .whm-home-main .tool-grid{grid-template-columns:1fr}
}
@media (max-width:460px){
  .tool-tile{padding:10px 8px;font-size:13.5px;align-items:flex-start}
  .tool-tile .tile-icon{width:28px;height:28px}
}
@media (max-width:340px){
  .tool-grid{grid-template-columns:1fr}
}
</style>
