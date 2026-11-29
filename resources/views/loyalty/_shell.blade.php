<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#0f766e">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MOKA Card">
<link rel="apple-touch-icon" href="{{ asset('images/layout/apple-touch-icon.png') }}">
<link rel="icon" href="{{ asset('images/layout/favicon-32.png') }}">
@yield('head')
<title>@yield('title', 'MOKA Card') — MOKA</title>
<style>
:root{--teal:#0f766e;--teal-d:#0a5f58;--teal-l:#e6f4f1;--ink:#1f2937;--muted:#6b7280;--line:#e5e7eb;--bg:#f4f5f3;--card:#fff;--orange:#F36523;--wa:#128c7e}
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.top{background:var(--teal);color:#fff;padding:14px 16px 56px}
.top .in{max-width:480px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:12px}
.top img{height:32px;filter:brightness(0) invert(1)}
.top span{font-size:12.5px;opacity:.9}
.wrap{max-width:480px;margin:-42px auto 0;padding:0 14px 40px}
.card{background:var(--card);border-radius:18px;box-shadow:0 1px 2px rgba(0,0,0,.05),0 10px 28px -18px rgba(15,118,110,.45);padding:22px 20px;margin-bottom:14px}
h1{font-size:23px;line-height:1.25;margin:0 0 2px}
h2{font-size:13px;margin:0 0 12px;color:var(--teal);text-transform:uppercase;letter-spacing:.06em}
p{margin:0 0 10px}.muted{color:var(--muted);font-size:14px}.center{text-align:center}
.who{color:var(--muted);font-size:14px;margin-bottom:18px}
.stamps{display:flex;justify-content:space-between;gap:8px;margin:0 0 6px}
.stamp{flex:1;aspect-ratio:1;max-width:64px;border-radius:50%;border:2px dashed #cbd5e1;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-weight:700;font-size:17px;background:#fafafa}
.stamp.on{border:0;background:var(--teal);color:#fff;box-shadow:0 6px 14px -8px rgba(15,118,110,.9)}
.stamp.on svg{width:46%;height:46%}
.gift{flex:1;aspect-ratio:1;max-width:64px;border-radius:16px;border:2px dashed var(--orange);display:flex;align-items:center;justify-content:center;color:var(--orange);background:#fff7f2}
.gift svg{width:52%;height:52%}.gift.on{border:0;background:var(--orange);color:#fff}
.legend{display:flex;justify-content:space-between;font-size:12px;color:var(--muted);margin-bottom:16px}
.state{font-size:18px;font-weight:700;line-height:1.35;margin:0 0 4px}
.ready{background:#fff7f2;border:1.5px solid #fed7c3;border-radius:14px;padding:14px 16px;margin:4px 0 14px}
.ready b{display:block;font-size:19px;color:#9a3412;margin-bottom:2px}
.btn{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;padding:15px;border:0;border-radius:14px;background:var(--wa);color:#fff;font:inherit;font-weight:700;font-size:17px;text-decoration:none;margin-top:14px;box-shadow:0 6px 16px -8px rgba(18,140,126,.8)}
.btn svg{width:22px;height:22px;fill:currentColor}
ol.how{margin:0;padding:0;list-style:none;counter-reset:n;display:grid;gap:12px}
ol.how li{counter-increment:n;display:flex;gap:12px;align-items:flex-start;font-size:15px}
ol.how li::before{content:counter(n);flex:none;width:26px;height:26px;border-radius:50%;background:var(--teal-l);color:var(--teal);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;margin-top:1px}
ul.small{margin:0;padding-left:18px;font-size:13.5px;color:#4b5563;display:grid;gap:6px}
.tip{font-size:13px;color:var(--muted);text-align:center;margin:4px 8px 16px}
.co{text-align:center;color:var(--muted);font-size:12.5px;margin-top:8px}
</style>
</head>
<body>
<div class="top"><div class="in">
    <img src="{{ asset('images/layout/logo-orange.svg') }}" alt="MOKA">
    <span>homemoka.com</span>
</div></div>
<div class="wrap">
    @yield('body')
    <div class="co">© {{ date('Y') }} Moka Venture Sdn Bhd · homemoka.com · +603 6789 2288</div>
</div>
</body>
</html>
