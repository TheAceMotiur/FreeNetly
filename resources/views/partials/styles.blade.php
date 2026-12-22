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
.side-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
.side-head .brand{padding:2px 6px 14px}
.side-close{display:none;place-items:center;width:34px;height:34px;border:0;border-radius:9px;background:rgba(255,255,255,.08);color:#fff;cursor:pointer;padding:0;flex:none}
.side-close:hover{background:rgba(255,255,255,.16)}
.side-close .icon{width:17px;height:17px}
.nav-group{display:block}
.nav-group>.nav-label{display:flex;align-items:center;justify-content:space-between;gap:8px;list-style:none;cursor:default;pointer-events:none;-webkit-user-select:none;user-select:none}
.nav-group>.nav-label::-webkit-details-marker{display:none}
.nav-title{display:inline-flex;align-items:center;gap:8px;min-width:0}
.nav-title .icon{display:none;flex:0 0 16px;width:16px;height:16px;opacity:.9}
.nav-chevron{display:none;flex:0 0 16px;width:16px;height:16px;transition:transform .18s ease}
.nav-sub{display:flex;flex-direction:column;gap:2px}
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
.pw-wrap{position:relative;display:inline-flex;align-items:center;max-width:100%}
.field label .pw-wrap{display:flex;width:100%}
.pw-wrap input[type=password],.pw-wrap input[type=text]{padding-right:88px}
.pw-gen{position:absolute;right:4px;top:50%;transform:translateY(-50%);border:0;border-radius:6px;background:#eef1fb;color:var(--accent-dark);font:inherit;font-size:12px;font-weight:600;line-height:1.2;padding:5px 8px;cursor:pointer}
.pw-gen:hover{background:#dfe5fb}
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
.content.content-fm{max-width:none;padding:0;display:flex;flex-direction:column;height:100vh;height:100dvh;min-width:0;overflow:hidden;background:#1e1e1e}
.content-fm .topbar{flex:none;margin:0;padding:10px 16px;background:#fff;border-bottom:1px solid var(--line);flex-wrap:nowrap}
.content-fm .topbar h1{font-size:20px}
.content-fm > .flash{flex:none;margin:8px 14px 0}
.fm-workspace{--fm-bg:#1e1e1e;--fm-side:#252526;--fm-tool:#2d2d30;--fm-border:#3c3c3c;--fm-text:#cccccc;--fm-muted:#8c8c8c;--fm-hover:#2a2d2e;--fm-sel:#37373d;--fm-blue:#007acc;--fm-blue-2:#0e639c;--fm-mono:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace;flex:1;min-height:0;min-width:0;display:flex;position:relative;overflow:hidden;background:var(--fm-bg);color:var(--fm-text);font:13px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.fm-workspace *{box-sizing:border-box}
.fm-workspace *::-webkit-scrollbar{width:10px;height:10px}
.fm-workspace *::-webkit-scrollbar-track{background:transparent}
.fm-workspace *::-webkit-scrollbar-thumb{background:#424242;border:2px solid transparent;background-clip:padding-box;border-radius:5px}
.fm-workspace *::-webkit-scrollbar-thumb:hover{background:#5a5a5a;border:2px solid transparent;background-clip:padding-box}
.fm-activity{width:48px;flex:0 0 48px;background:#333;display:flex;flex-direction:column;align-items:center;padding:6px 0;gap:2px;border-right:1px solid #252526}
.fm-act-btn{width:48px;height:44px;display:grid;place-items:center;background:transparent;border:0;border-left:2px solid transparent;color:#858585;cursor:pointer;padding:0}
.fm-act-btn:hover{color:#fff}
.fm-act-btn.active{color:#fff;border-left-color:#fff}
.fm-act-btn .icon{width:22px;height:22px}
.fm-act-bottom{margin-top:auto;padding-bottom:4px;display:flex;flex-direction:column}
.fm-side{width:270px;flex:0 0 270px;background:var(--fm-side);display:flex;flex-direction:column;min-height:0;border-right:1px solid #1e1e1e}
.fm-side-title{padding:10px 14px 6px;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#bbb;display:flex;align-items:center;justify-content:space-between;gap:8px}
.fm-side-title span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.fm-side-actions{display:flex;gap:2px;flex:none}
.fm-icon-btn{display:inline-grid;place-items:center;width:24px;height:24px;border:0;border-radius:4px;background:transparent;color:#c5c5c5;cursor:pointer;padding:0}
.fm-icon-btn:hover{background:#3c3c3c;color:#fff}
.fm-icon-btn .icon{width:15px;height:15px}
.fm-panel{display:flex;flex-direction:column;min-height:0;flex:1}
.fm-panel[hidden]{display:none!important}
.fm-tree-wrap{flex:1;overflow:auto;padding:2px 0 12px;min-height:0}
.fm-tree{display:flex;flex-direction:column;min-width:max-content}
.fm-tree-empty{padding:10px 14px;color:var(--fm-muted);font-size:12px}
.fm-row{display:flex;align-items:center;gap:4px;height:24px;padding-right:6px;white-space:nowrap;cursor:pointer;position:relative;outline:none;min-width:100%}
.fm-row:hover{background:var(--fm-hover)}
.fm-row.selected{background:var(--fm-sel)}
.fm-row.current .fm-row-name{color:#fff;font-weight:600}
.fm-row:focus-visible{outline:1px solid #007fd4;outline-offset:-1px}
.fm-row-toggle{flex:0 0 16px;width:16px;height:16px;display:grid;place-items:center;background:transparent;border:0;color:#c5c5c5;padding:0;cursor:pointer;transition:transform .1s;font-size:11px}
.fm-row-toggle svg,.fm-row-toggle .icon{width:13px;height:13px}
.fm-row.open > .fm-row-toggle{transform:rotate(90deg)}
.fm-row-toggle.blank{visibility:hidden;cursor:default}
.fm-row-check{flex:0 0 13px;width:13px;height:13px;margin:0;accent-color:var(--fm-blue);opacity:.45;cursor:pointer}
.fm-row:hover .fm-row-check,.fm-row.selected .fm-row-check,.fm-row:focus-within .fm-row-check{opacity:1}
.fm-row-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;color:#d4d4d4;text-decoration:none;font-size:13px}
.fm-row.dim > .fm-row-name{opacity:.55}
.fm-fi{width:16px;height:16px;flex:0 0 16px;display:grid;place-items:center;font-size:7.5px;font-weight:800;letter-spacing:-.02em;border-radius:3px;color:#1e1e1e;line-height:1;text-transform:uppercase}
.fm-fi-folder{color:#dcb67a;background:none}
.fm-fi-folder .icon{width:16px;height:16px}
.fm-fi-php{background:#8892bf;color:#fff}
.fm-fi-js{background:#f1e05a}
.fm-fi-ts{background:#3178c6;color:#fff}
.fm-fi-css{background:#42a5f5;color:#fff}
.fm-fi-scss{background:#cf649a;color:#fff}
.fm-fi-html{background:#e44d26;color:#fff}
.fm-fi-json{background:#cbcb41}
.fm-fi-md{background:#519aba;color:#fff}
.fm-fi-xml{background:#ffb13b}
.fm-fi-sql{background:#e38c00;color:#fff}
.fm-fi-py{background:#3572a5;color:#fff}
.fm-fi-sh{background:#89e051}
.fm-fi-zip{background:#afb42b}
.fm-fi-img{background:#a074c4;color:#fff}
.fm-fi-txt{background:#6b7280;color:#fff}
.fm-fi-other{background:#4b5563;color:#fff}
.fm-row-quick{flex:0 0 20px;width:20px;height:20px;display:none;align-items:center;justify-content:center;background:transparent;border:0;border-radius:3px;color:#c5c5c5;cursor:pointer;padding:0;text-decoration:none}
.fm-row:hover .fm-row-quick,.fm-row:focus-within .fm-row-quick{display:inline-flex}
.fm-row-quick:hover{background:#3c3c3c;color:#fff}
.fm-row-quick .icon{width:14px;height:14px}
.fm-row-more{flex:0 0 20px;width:20px;height:20px;display:none;align-items:center;justify-content:center;background:transparent;border:0;border-radius:3px;color:#c5c5c5;cursor:pointer;padding:0}
.fm-row:hover .fm-row-more,.fm-row.selected .fm-row-more,.fm-row:focus-within .fm-row-more{display:inline-flex}
.fm-row-more:hover{background:#3c3c3c;color:#fff}
.fm-row-more .icon{width:14px;height:14px}
.fm-side-foot{flex:none;border-top:1px solid #333;padding:6px 10px;display:flex;align-items:center;justify-content:space-between;gap:8px}
.fm-hidden-btn{background:transparent;border:0;color:#c5c5c5;font:inherit;font-size:12px;cursor:pointer;padding:4px 6px;border-radius:4px;text-align:left}
.fm-hidden-btn:hover{background:#3c3c3c;color:#fff}
.fm-side-path{font-size:11px;color:var(--fm-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.fm-search-panel{padding:10px 14px;gap:10px}
.fm-search-panel label{display:flex;flex-direction:column;gap:5px;font-size:11px;color:#bbb;text-transform:uppercase;letter-spacing:.05em}
.fm-search-panel input[type=search],.fm-search-panel select{width:100%;background:#3c3c3c;border:1px solid #3c3c3c;color:#e7e7e7;border-radius:2px;padding:6px 8px;font:inherit;font-size:12.5px;outline:none}
.fm-search-panel input[type=search]:focus,.fm-search-panel select:focus{border-color:#007fd4}
.fm-search-panel .fm-btn{justify-content:center}
.fm-search-hint{font-size:12px;color:var(--fm-muted);line-height:1.45;margin:0}
.fm-main{flex:1;min-width:0;min-height:0;display:flex;flex-direction:column;background:var(--fm-bg)}
.fm-tabs{height:38px;flex:0 0 38px;background:#252526;display:flex;align-items:stretch;overflow-x:auto;overflow-y:hidden;border-bottom:1px solid #1e1e1e;scrollbar-width:none}
.fm-tabs::-webkit-scrollbar{display:none}
.fm-tab{display:flex;align-items:center;gap:7px;padding:0 8px 0 12px;min-width:118px;max-width:230px;background:#2d2d2d;color:#969696;border-right:1px solid #1e1e1e;cursor:pointer;position:relative;font-size:13px;flex:0 0 auto;user-select:none}
.fm-tab:hover{background:#2d2d2d;color:#ccc}
.fm-tab.active{background:#1e1e1e;color:#fff}
.fm-tab.active::before{content:"";position:absolute;top:0;left:0;right:0;height:2px;background:var(--fm-blue)}
.fm-tab .fm-fi{width:14px;height:14px;flex-basis:14px;font-size:6.5px}
.fm-tab-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0}
.fm-tab-dirty{width:8px;height:8px;border-radius:50%;background:#ccc;flex:none;display:none}
.fm-tab.dirty .fm-tab-dirty{display:block}
.fm-tab-close{flex:none;width:18px;height:18px;display:grid;place-items:center;border:0;border-radius:3px;background:transparent;color:#c5c5c5;cursor:pointer;padding:0;opacity:.55}
.fm-tab-close:hover{background:#4a4a4a;color:#fff;opacity:1}
.fm-tab-close .icon{width:12px;height:12px}
.fm-toolbar{min-height:36px;flex:none;background:#1e1e1e;border-bottom:1px solid #2a2d2e;display:flex;align-items:center;gap:8px;padding:4px 10px;min-width:0}
.fm-crumbs{display:flex;align-items:center;gap:1px;overflow-x:auto;flex:1;min-width:0;color:#969696;font-size:12px;scrollbar-width:none}
.fm-crumbs::-webkit-scrollbar{display:none}
.fm-crumb{background:none;border:0;color:#c5c5c5;cursor:pointer;padding:3px 5px;border-radius:3px;white-space:nowrap;font:inherit;font-size:12px}
.fm-crumb:hover{background:#2a2d2e;color:#fff}
.fm-crumb-sep{color:#6b6b6b;flex:none}
.fm-tool-btns{display:flex;gap:4px;flex:none;flex-wrap:nowrap}
.fm-mini-btn{display:inline-flex;align-items:center;gap:5px;height:26px;padding:0 8px;background:#2d2d30;border:1px solid #3c3c3c;border-radius:4px;color:#ccc;font:inherit;font-size:12px;cursor:pointer;white-space:nowrap}
.fm-mini-btn:hover{background:#3e3e42;color:#fff}
.fm-mini-btn.primary{background:var(--fm-blue-2);border-color:var(--fm-blue-2);color:#fff}
.fm-mini-btn.primary:hover{background:#1177bb}
.fm-mini-btn.danger{background:#5a1d1d;border-color:#7a2a2a;color:#f48771}
.fm-mini-btn.danger:hover{background:#7a2a2a;color:#fff}
.fm-mini-btn .icon{width:14px;height:14px}
.fm-mini-btn:disabled{opacity:.45;cursor:not-allowed}
.fm-toggle-side{display:none}
.fm-editor-area{flex:1;min-height:0;position:relative;display:flex;overflow:hidden}
.fm-pane{position:absolute;inset:0;display:flex;overflow:hidden}
.fm-pane[hidden]{display:none!important}
.fm-welcome{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:30px;overflow:auto;background:var(--fm-bg)}
.fm-welcome[hidden]{display:none!important}
.fm-welcome-card{max-width:560px;width:100%;color:#a9a9a9}
.fm-welcome-mark{width:54px;height:54px;display:grid;place-items:center;border-radius:12px;background:rgba(0,122,204,.16);color:#3794ff;margin-bottom:16px}
.fm-welcome-mark .icon{width:30px;height:30px}
.fm-welcome h2{color:#e7e7e7;font-size:24px;font-weight:300;margin:0 0 6px;letter-spacing:-.01em}
.fm-welcome p{margin:0 0 18px;font-size:13.5px;line-height:1.55}
.fm-welcome-actions{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:22px}
.fm-welcome-keys{display:grid;grid-template-columns:auto 1fr;gap:7px 14px;font-size:12.5px;max-width:420px}
.fm-welcome-keys kbd{font-family:var(--fm-mono);font-size:11px;background:#2d2d30;border:1px solid #454545;border-bottom-width:2px;border-radius:3px;padding:2px 6px;color:#d4d4d4;justify-self:start}
.fm-editor-grid{display:flex;flex:1;min-width:0;min-height:0;overflow:hidden}
.fm-gutter{flex:0 0 auto;min-width:54px;padding:10px 12px 44px 8px;background:#1e1e1e;color:#858585;text-align:right;font:13px/20px var(--fm-mono);white-space:pre;user-select:none;overflow:hidden}
.fm-code{position:relative;flex:1;min-width:0;min-height:0;overflow:hidden}
.fm-highlight,.fm-code textarea{position:absolute;inset:0;margin:0;border:0;border-radius:0;padding:10px 18px 44px 12px;font:13px/20px var(--fm-mono);tab-size:4;white-space:pre;overflow:auto;word-wrap:normal}
.fm-highlight{pointer-events:none;overflow:hidden;color:#d4d4d4;background:#1e1e1e}
.fm-highlight code{font:inherit;display:block;min-height:100%;white-space:pre;tab-size:4}
.fm-code textarea{background:transparent;color:transparent;caret-color:#aeafad;resize:none;outline:0;z-index:2;-webkit-text-fill-color:transparent}
.fm-code textarea::selection{background:rgba(38,79,120,.85)}
.fm-code textarea:focus{outline:0}
.fm-image-pane{flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:24px;background:#1e1e1e;overflow:auto}
.fm-image-wrap{flex:1;min-height:0;width:100%;display:flex;align-items:center;justify-content:center;background-color:#181818;background-image:linear-gradient(45deg,#222 25%,transparent 25%),linear-gradient(-45deg,#222 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#222 75%),linear-gradient(-45deg,transparent 75%,#222 75%);background-size:20px 20px;background-position:0 0,0 10px,10px -10px,-10px 0;border:1px solid #2a2d2e;border-radius:4px;padding:14px;overflow:auto}
.fm-image-wrap img{max-width:100%;max-height:100%;object-fit:contain;display:block;box-shadow:0 6px 24px rgba(0,0,0,.45)}
.fm-image-info{flex:none;display:flex;align-items:center;gap:12px;flex-wrap:wrap;color:#bbb;font-size:12.5px}
.fm-image-info strong{color:#e7e7e7;font-weight:600}
.fm-bulkbar{flex:none;display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 10px;background:#252526;border-top:1px solid #3c3c3c;color:#ccc;font-size:12px}
.fm-bulkbar[hidden]{display:none!important}
.fm-bulk-count{font-weight:600;color:#fff;margin-right:4px}
.fm-status{height:24px;flex:0 0 24px;background:var(--fm-blue);color:#fff;display:flex;align-items:center;gap:14px;padding:0 10px;font-size:11.5px;white-space:nowrap;overflow:hidden}
.fm-status-left,.fm-status-right{display:flex;align-items:center;gap:12px;min-width:0;overflow:hidden}
.fm-status-right{margin-left:auto;flex:none}
.fm-status-item{display:inline-flex;align-items:center;gap:4px;overflow:hidden;text-overflow:ellipsis}
.fm-status button{background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;display:inline-flex;align-items:center;gap:4px}
.fm-status button:hover{background:rgba(255,255,255,.16)}
.fm-status .icon{width:12px;height:12px}
.fm-modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:110;display:flex;align-items:center;justify-content:center;padding:16px}
.fm-modal-backdrop[hidden]{display:none!important}
.fm-modal{width:100%;max-width:460px;background:#252526;color:#ccc;border:1px solid #454545;border-radius:6px;box-shadow:0 14px 44px rgba(0,0,0,.6);overflow:hidden;font:13px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.fm-modal-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 16px;background:#2d2d30;border-bottom:1px solid #3c3c3c}
.fm-modal-head h2{margin:0;font-size:14px;font-weight:600;color:#e7e7e7;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.fm-modal-x{background:transparent;border:0;color:#c5c5c5;cursor:pointer;width:24px;height:24px;display:grid;place-items:center;border-radius:4px;padding:0}
.fm-modal-x:hover{background:#4a4a4a;color:#fff}
.fm-modal-x .icon{width:14px;height:14px}
.fm-modal-body{padding:14px 16px;display:flex;flex-direction:column;gap:10px;max-height:65vh;overflow:auto}
.fm-modal-body label{display:flex;flex-direction:column;gap:5px;font-size:12px;color:#bbb}
.fm-modal-body input[type=text],.fm-modal-body input[type=search],.fm-modal-body select{width:100%;background:#3c3c3c;border:1px solid #3c3c3c;color:#e7e7e7;border-radius:3px;padding:8px 10px;font:inherit;font-size:13px;outline:none}
.fm-modal-body input[type=text]:focus,.fm-modal-body input[type=search]:focus,.fm-modal-body select:focus{border-color:#007fd4}
.fm-modal-body input[type=file]{color:#ccc;font:inherit;font-size:12.5px;max-width:100%}
.fm-modal-hint{margin:0;font-size:12px;color:var(--fm-muted);line-height:1.5}
.fm-modal-path{font-family:var(--fm-mono);font-size:12px;color:#9cdcfe;background:#1e1e1e;border:1px solid #3c3c3c;border-radius:3px;padding:6px 8px;word-break:break-all}
.fm-modal-checks{display:flex;align-items:center;gap:7px;font-size:12.5px;color:#ccc}
.fm-modal-checks input{margin:0;accent-color:var(--fm-blue)}
.fm-modal-chips{display:flex;gap:6px;flex-wrap:wrap}
.fm-chip{background:#3c3c3c;border:1px solid #4a4a4a;color:#ddd;border-radius:3px;padding:4px 9px;font:inherit;font-size:12px;cursor:pointer}
.fm-chip:hover{background:#4a4a4a;color:#fff}
.fm-modal-error{display:none;background:#5a1d1d;border:1px solid #be1100;color:#f48771;border-radius:3px;padding:8px 10px;font-size:12.5px;line-height:1.45;word-break:break-word}
.fm-modal-error.show{display:block}
.fm-modal-foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;border-top:1px solid #3c3c3c;background:#252526}
.fm-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:30px;padding:0 13px;border-radius:3px;border:1px solid #3c3c3c;background:#3c3c3c;color:#e7e7e7;font:inherit;font-size:12.5px;cursor:pointer;text-decoration:none}
.fm-btn:hover{background:#4a4a4a}
.fm-btn.primary{background:var(--fm-blue-2);border-color:var(--fm-blue-2);color:#fff}
.fm-btn.primary:hover{background:#1177bb}
.fm-btn.danger{background:#be1100;border-color:#be1100;color:#fff}
.fm-btn.danger:hover{background:#d13438}
.fm-btn:disabled{opacity:.5;cursor:not-allowed}
.fm-menu{position:fixed;z-index:120;min-width:196px;background:#252526;border:1px solid #454545;border-radius:5px;padding:4px 0;box-shadow:0 8px 24px rgba(0,0,0,.5);font-size:13px;color:#ccc}
.fm-menu[hidden]{display:none!important}
.fm-menu button{display:flex;align-items:center;gap:9px;width:100%;background:none;border:0;color:#ccc;padding:6px 14px;font:inherit;text-align:left;cursor:pointer;white-space:nowrap}
.fm-menu button:hover{background:#04395e;color:#fff}
.fm-menu button.danger{color:#f48771}
.fm-menu button.danger:hover{background:#5a1d1d;color:#fff}
.fm-menu button:disabled{opacity:.4;cursor:not-allowed}
.fm-menu button .icon{width:15px;height:15px;flex:0 0 15px}
.fm-menu hr{border:0;border-top:1px solid #454545;margin:4px 0}
.fm-toasts{position:absolute;right:14px;bottom:38px;z-index:105;display:flex;flex-direction:column;gap:8px;max-width:min(380px,calc(100% - 28px));pointer-events:none}
.fm-toast{background:#252526;border:1px solid #454545;border-left:3px solid var(--fm-blue);color:#e7e7e7;padding:9px 12px;border-radius:4px;box-shadow:0 6px 20px rgba(0,0,0,.45);font-size:12.5px;pointer-events:auto;display:flex;gap:10px;align-items:flex-start;line-height:1.45}
.fm-toast.ok{border-left-color:#89d185}
.fm-toast.err{border-left-color:#f14c4c}
.fm-toast button{background:none;border:0;color:#aaa;cursor:pointer;font-size:15px;line-height:1;padding:0 2px;margin-left:auto;flex:none}
.fm-toast button:hover{color:#fff}
.fm-drop-veil{position:absolute;inset:0;z-index:100;background:rgba(14,99,156,.22);border:2px dashed #3794ff;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600;pointer-events:none;text-shadow:0 1px 4px rgba(0,0,0,.7);padding:20px;text-align:center}
.fm-drop-veil[hidden]{display:none!important}
.fm-loading{padding:10px 14px;color:var(--fm-muted);font-size:12px}
/* Syntax colors (Dark+) */
.fm-highlight .tok-com{color:#6a9955;font-style:italic}
.fm-highlight .tok-str{color:#ce9178}
.fm-highlight .tok-num{color:#b5cea8}
.fm-highlight .tok-key{color:#569cd6}
.fm-highlight .tok-ctl{color:#c586c0}
.fm-highlight .tok-var{color:#9cdcfe}
.fm-highlight .tok-fn{color:#dcdcaa}
.fm-highlight .tok-tag{color:#569cd6}
.fm-highlight .tok-attr{color:#9cdcfe}
.fm-highlight .tok-prop{color:#9cdcfe}
.fm-highlight .tok-meta{color:#c586c0}
.fm-highlight .tok-punct{color:#d4d4d4}
@media (max-width:900px){
  .content.content-fm{padding:0;height:100vh;height:100dvh}
  .content-fm .topbar{padding:8px 12px}
  .content-fm .topbar h1{font-size:18px}
  .fm-workspace{font-size:12.5px}
  .fm-side{width:235px;flex-basis:235px}
  .fm-tool-label{display:none}
  .fm-mini-btn{padding:0 7px}
}
@media (max-width:760px){
  .fm-toggle-side{display:inline-flex}
  .fm-side{position:absolute;left:48px;top:0;bottom:0;width:min(290px,calc(100% - 48px));flex-basis:auto;z-index:30;transform:translateX(-112%);transition:transform .18s ease;box-shadow:8px 0 28px rgba(0,0,0,.5)}
  .fm-workspace.fm-side-open .fm-side{transform:none}
  .fm-status-right .fm-hide-mobile{display:none}
  .fm-tabs{height:36px;flex-basis:36px}
  .fm-tab{min-width:104px}
  .fm-bulkbar{gap:4px}
}
@media (max-width:520px){
  .content-fm .topbar h1{font-size:16px}
  .content-fm .topbar .btn.small{padding:5px 8px;font-size:12px}
  .fm-activity{width:42px;flex-basis:42px}
  .fm-act-btn{width:42px;height:40px}
  .fm-side{left:42px;width:min(280px,calc(100% - 42px))}
  .fm-welcome{padding:18px}
  .fm-welcome h2{font-size:20px}
  .fm-gutter{min-width:40px;padding-left:4px;padding-right:7px}
  .fm-highlight,.fm-code textarea{padding-left:8px;padding-right:12px}
}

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
.whm-side-head{display:none;align-items:center;justify-content:space-between;gap:8px;padding:4px 8px 10px;margin-bottom:4px;border-bottom:1px solid #e5e9f2}
.whm-drawer-title{font-size:13px;font-weight:750;color:#1d2b45;letter-spacing:.02em}
.whm-side .side-close{display:none;width:34px;height:34px;background:#eef2fa;color:#1d2b45}
.whm-side .side-close:hover{background:#e2e8f5}
.whm-side .nav-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#8b98b1;padding:16px 10px 5px}
.whm-side .nav-group:first-of-type>.nav-label{padding-top:4px}
.whm-side .nav-sub{display:flex;flex-direction:column;gap:1px}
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
/* Mobile app style */
@media (max-width:900px){
  body.nav-open{overflow:hidden}
  .content{padding:0 14px calc(32px + env(safe-area-inset-bottom))}
  .topbar{position:sticky;top:0;z-index:35;margin:0 -14px 16px;padding:10px 14px;background:rgba(255,255,255,.96);backdrop-filter:saturate(180%) blur(10px);-webkit-backdrop-filter:saturate(180%) blur(10px);border-bottom:1px solid var(--line);flex-wrap:nowrap;min-width:0}
  .topbar h1{font-size:19px;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .topbar > form.inline{flex:none}
  .menu-btn{display:inline-flex;flex:none}
  .cards{grid-template-columns:repeat(auto-fill,minmax(145px,1fr))}

  .js .sidebar{position:fixed;left:0;top:0;bottom:0;height:100%;width:min(312px,86vw);max-width:86vw;z-index:70;transform:translateX(-105%);transition:transform .24s cubic-bezier(.22,.8,.26,1);box-shadow:16px 0 44px rgba(5,10,30,.35);border-radius:0 18px 18px 0;padding:14px 10px calc(12px + env(safe-area-inset-bottom));gap:8px}
  .js .sidebar.open{transform:none}
  .js .overlay{display:block;position:fixed;inset:0;background:rgba(7,11,28,.56);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);z-index:65}
  .side-close{display:grid}
  .side-head .brand{padding:2px 4px 6px}
  .sidebar nav{gap:4px;padding-bottom:6px}
  .sidebar nav>a{min-height:44px;padding:11px 12px;border-radius:10px;font-size:14.5px}
  .sidebar .nav-group{border-top:1px solid rgba(255,255,255,.08);padding:2px 0}
  .sidebar .nav-group>.nav-label{pointer-events:auto;cursor:pointer;min-height:42px;padding:12px 10px;align-items:center;font-size:11.5px;letter-spacing:.09em;color:#aab2d9}
  .sidebar .nav-title .icon{display:block;width:16px;height:16px;color:#8f98c4}
  .sidebar .nav-chevron{display:block;color:#8f98c4}
  .sidebar .nav-group[open]>.nav-label{color:#fff}
  .sidebar .nav-group[open]>.nav-label .nav-chevron{transform:rotate(180deg)}
  .sidebar .nav-sub{gap:2px;padding:0 0 8px;margin:0 2px}
  .sidebar .nav-sub a{position:relative;min-height:42px;padding:10px 12px 10px 28px;border-radius:9px;font-size:13.5px}
  .sidebar .nav-sub a .icon{width:16px;height:16px;opacity:.75}
  .sidebar .nav-sub a::before{content:"";position:absolute;left:14px;top:50%;width:5px;height:5px;border-radius:50%;background:#7781b0;transform:translateY(-50%)}
  .sidebar .nav-sub a.active{box-shadow:none}
  .sidebar .nav-sub a.active::before{background:#9db0ff;box-shadow:0 0 0 3px rgba(124,147,255,.18)}

  .whm-top{padding:9px 12px;gap:10px;z-index:75}
  .whm-top .menu-btn{display:inline-flex;background:#2b3b59;border-color:#41557b;color:#fff;width:38px;height:38px;flex:none}
  .whm-brand{font-size:15.5px;gap:6px;min-width:0;overflow:hidden}
  .whm-brand span{font-size:9px;padding:2px 5px}
  .whm-user{gap:8px;flex:none}
  .whm-logout{min-height:38px;padding:8px 10px;font-size:12px}
  .whm-search,.whm-mail{display:none}
  .whm-shell{display:block}
  .whm-side{display:none}
  .js .whm-side{display:flex;position:fixed;left:0;top:0;bottom:0;width:min(318px,87vw);max-width:none;height:100%;max-height:none;min-height:0;z-index:80;transform:translateX(-105%);transition:transform .24s cubic-bezier(.22,.8,.26,1);box-shadow:16px 0 44px rgba(5,10,30,.28);border-right:0;border-radius:0 18px 18px 0;padding:14px 10px calc(14px + env(safe-area-inset-bottom));background:#fff}
  .js .whm-side.open{transform:none}
  .whm-side-head{display:flex}
  .whm-side .side-close{display:grid}
  .whm-side nav{gap:4px}
  .whm-side nav a{min-height:44px;padding:11px 12px;border-left:0;border-radius:10px;font-size:14.5px}
  .whm-side .nav-group{border-top:1px solid #e8ecf4;padding:2px 0}
  .whm-side .nav-group>.nav-label{pointer-events:auto;cursor:pointer;min-height:42px;padding:12px 10px;align-items:center;font-size:11px;color:#7b89a5}
  .whm-side .nav-title .icon{display:block;width:16px;height:16px;color:#8b98b1}
  .whm-side .nav-chevron{display:block;color:#8b98b1}
  .whm-side .nav-group[open]>.nav-label{color:#1d3f8f}
  .whm-side .nav-group[open]>.nav-label .nav-chevron{transform:rotate(180deg)}
  .whm-side .nav-sub{gap:2px;padding:0 0 8px}
  .whm-side .nav-sub a{position:relative;min-height:42px;padding:9px 12px 9px 32px;border-radius:9px;font-size:13.5px}
  .whm-side .nav-sub a .icon{width:15px;height:15px;flex-basis:15px}
  .whm-side .nav-sub a::before{content:"";position:absolute;left:16px;top:50%;width:5px;height:5px;border-radius:50%;background:#9aa7bd;transform:translateY(-50%)}
  .whm-side .nav-sub a.active{border-left-color:transparent;font-weight:600}
  .whm-side .nav-sub a.active::before{background:#2f6fdb}
  .whm-side-foot{padding:12px 10px 0}
  .whm-main{padding:16px 14px calc(36px + env(safe-area-inset-bottom))}
  .whm-heading{margin-bottom:14px}
  .whm-heading h1{font-size:21px}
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
