<?php
/* ============================================================
   BOOK - paid transactions
   ------------------------------------------------------------
   Every served order that the waiter marks "Paid" in History
   is stored here with its price breakdown.
   - Same orange & white theme as the waiter dashboard
   - Card per transaction: table, date/time, items, total
   - Summary: transactions / revenue / items sold
   - Filters: All time / Today / This week / This month
   - Clear Book removes paid transactions (History is untouched)
   - AJAX refresh every 5s using the same anti-flash DOM diff
   - Works without JavaScript too (<noscript> refresh)
   ============================================================ */
include 'config.php';
include 'menu.php';
include 'book_lib.php';

date_default_timezone_set('Asia/Kathmandu');

/* ---------- render item lines (initial server render; JS repaints) ---------- */
function book_lines_html(array $lines) {
    $out = '';
    foreach ($lines as $line) {
        $name = trim((string)($line['name'] ?? ''));
        if ($name === '') { continue; }

        $qty   = max(1, (int)($line['qty'] ?? 1));
        $unit  = (isset($line['unit']) && $line['unit'] !== null) ? (int)$line['unit'] : null;
        $price = (isset($line['price']) && $line['price'] !== null) ? (int)$line['price'] : null;

        $out .= '<div class="item-row">'
              .   '<span class="item-name">' . htmlspecialchars($name)
              .     ($qty > 1 ? ' <span class="item-qty">×' . $qty . '</span>' : '')
              .     ($qty > 1 && $unit !== null ? '<span class="item-unit">Rs. ' . number_format($unit) . ' each</span>' : '')
              .   '</span>'
              .   '<span class="item-price">' . ($price === null ? '—' : 'Rs. ' . number_format($price)) . '</span>'
              . '</div>';
    }
    return $out !== '' ? $out : '<div class="item-none">No items recorded</div>';
}

/* ---------- render transaction cards ---------- */
function book_cards_html(array $rows, $range = 'all') {
    if (!$rows) {
        $icon = '<div class="empty-ico">'
              . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg>'
              . '</div>';

        if (book_clean_range($range) !== 'all') {
            return '<div class="empty">' . $icon
                 . '<h3>No transactions in this period</h3>'
                 . '<p>Try <a href="?range=all">All time</a> to see every paid transaction.</p></div>';
        }

        return '<div class="empty">' . $icon
             . '<h3>No paid transactions yet</h3>'
             . '<p>Open <b>History</b> and press <b>Paid</b> on a served order — it will appear here.</p></div>';
    }

    $html = '';
    foreach ($rows as $row) {
        $count = (int)$row['count'];
        $html .= '<div class="order-card book-card" data-key="' . htmlspecialchars($row['key']) . '">'
               .   '<div class="oc-head">'
               .     '<div class="oc-ident">'
               .       '<div class="oc-table">Table <b>' . htmlspecialchars($row['table']) . '</b></div>'
               .       '<div class="oc-meta">#' . (int)$row['id'] . ' · '
               .         htmlspecialchars($row['paid_date']) . ' · '
               .         htmlspecialchars($row['paid_time']) . '</div>'
               .     '</div>'
               .     '<span class="badge badge-paid"><span class="bdot"></span>Paid</span>'
               .   '</div>'
               .   '<div class="items">' . book_lines_html($row['lines']) . '</div>'
               .   '<div class="oc-foot">'
               .     '<span class="oc-items">' . $count . ' item' . ($count === 1 ? '' : 's') . '</span>'
               .     '<div class="oc-total"><span>Total</span><b>Rs. ' . number_format((int)$row['total']) . '</b></div>'
               .   '</div>'
               . '</div>';
    }
    return $html;
}

/* ============================================================
   DATABASE + DATA
   ============================================================ */
$con = db_orders();

/* --- Clear the whole Book (History rows stay untouched) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_book'])) {
    $range = book_clean_range($_POST['range'] ?? 'all');
    $ok    = book_clear($con);
    $con->close();

    // Post/Redirect/Get with a status banner; keep the active filter
    $base = strtok($_SERVER['REQUEST_URI'], '?');
    header('Location: ' . $base . '?range=' . $range . '&cleared=' . ($ok ? '1' : 'error'));
    exit;
}

/* --- AJAX endpoint: transactions + stats as JSON --- */
if (($_GET['ajax'] ?? '') === 'view') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(book_load($con, $_GET['range'] ?? 'all'), JSON_UNESCAPED_UNICODE);
    $con->close();
    exit;
}

/* --- normal page load --- */
$range      = book_clean_range($_GET['range'] ?? 'all');
$range_info = book_range_info($range);
$view       = book_load($con, $range);
$book_total = (int)($view['total_count'] ?? 0);

$live_orders = 0;
$r = $con->query("SELECT COUNT(*) AS c FROM orders");
if ($r) { $row = $r->fetch_assoc(); $live_orders = (int)($row['c'] ?? 0); $r->free(); }

$history_count = 0;
$r = $con->query("SELECT COUNT(*) AS c FROM history");
if ($r) { $row = $r->fetch_assoc(); $history_count = (int)($row['c'] ?? 0); $r->free(); }

$con->close();

$flash      = '';
$flash_type = '';
$cleared    = (string)($_GET['cleared'] ?? '');
if ($cleared === '1') {
    $flash      = 'Book cleared — all paid transactions were removed. History is untouched.';
    $flash_type = 'ok';
} elseif ($cleared === 'error') {
    $flash      = 'Could not clear the Book. Please try again.';
    $flash_type = 'error';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Book · Raman Restaurant</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='88'%3E%F0%9F%8D%B4%3C/text%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<noscript><meta http-equiv="refresh" content="15"></noscript>
<style>
  :root{
    --bg:#fdf8f5; --card:#fff; --line:#f2e7e1; --line2:#f9efe9;
    --ink:#38302b; --ink2:#5c514a; --muted:#8b7d74; --faint:#b8aaa1;
    --brand:#ff6347; --brand-dark:#e8563a; --brand-soft:#fff0eb; --brand-line:#ffd9cc;
    --amber:#92400e; --amber-dot:#f59e0b; --amber-soft:#fdf3e0;
    --green:#15803d; --green-dot:#22c55e; --green-soft:#e2f8ea;
    --red:#b91c1c; --red-soft:#fef2f2; --red-line:#fecaca;
  }
  *{ margin:0; padding:0; box-sizing:border-box; font-family:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; }
  body{ background:var(--bg); color:var(--ink); min-height:100vh; }
  a{ text-decoration:none; }
  button{ font-family:inherit; }
  a:focus-visible, button:focus-visible{ outline:2px solid var(--brand-dark); outline-offset:2px; border-radius:8px; }

  /* ---------- Top bar ---------- */
  header{
    position:sticky; top:0; z-index:700; background:var(--card);
    height:60px; padding:0 18px; display:flex; align-items:center; justify-content:space-between; gap:12px;
    border-bottom:1px solid var(--line);
  }
  .brand{ display:flex; align-items:center; gap:11px; min-width:0; }
  .brand .logo{
    width:34px; height:34px; border-radius:9px; background:var(--brand-soft);
    display:grid; place-items:center; color:var(--brand-dark); flex:0 0 auto;
  }
  .brand h1{ font-size:15px; font-weight:600; letter-spacing:-.1px; white-space:nowrap; }
  .brand p{ font-size:11.5px; color:var(--muted); margin-top:1px; white-space:nowrap; }
  .head-right{ display:flex; align-items:center; gap:9px; }
  .live-pill{
    display:flex; align-items:center; gap:7px; background:var(--card);
    border:1px solid var(--line); padding:6px 11px; border-radius:999px;
    font-size:11.5px; font-weight:500; color:var(--muted); white-space:nowrap;
  }
  .live-pill .dot{ width:7px; height:7px; border-radius:50%; background:var(--green-dot); animation:pulse 2s infinite; }
  @keyframes pulse{ 0%,100%{ box-shadow:0 0 0 0 rgba(34,197,94,.4); } 50%{ box-shadow:0 0 0 5px rgba(34,197,94,0); } }
  .live-pill.offline .dot{ background:#ef4444; animation:none; }
  .live-pill.offline{ color:var(--red); border-color:var(--red-line); }
  .icon-btn{
    background:var(--card); border:1px solid var(--line); color:var(--ink2);
    width:32px; height:32px; border-radius:8px; display:grid; place-items:center;
    cursor:pointer; transition:.15s;
  }
  .icon-btn:hover{ background:var(--line2); }
  .hamburger{ display:none; flex-direction:column; gap:4px; cursor:pointer; padding:8px; border-radius:8px; }
  .hamburger span{ width:16px; height:2px; background:var(--ink2); border-radius:2px; display:block; transition:.25s; }
  .hamburger.open span:nth-child(1){ transform:translateY(6px) rotate(45deg); }
  .hamburger.open span:nth-child(2){ opacity:0; }
  .hamburger.open span:nth-child(3){ transform:translateY(-6px) rotate(-45deg); }

  /* ---------- Layout ---------- */
  .container{ display:grid; grid-template-columns:222px minmax(0,1fr); min-height:calc(100vh - 60px); }

  /* ---------- Sidebar (warm peach) ---------- */
  .sidebar{
    background: linear-gradient(180deg,#fff5f0,#ffece5); border-right:1px solid var(--brand-line);
    display:flex; flex-direction:column;
    position:sticky; top:60px; height:calc(100vh - 60px); overflow:auto;
  }
  .side-brand{
    display:flex; align-items:center; gap:10px;
    padding:16px 16px 14px; border-bottom:1px solid var(--brand-line);
    color:var(--ink); font-size:12.5px; font-weight:600;
  }
  .side-logo{ color:var(--brand-dark); display:grid; place-items:center; }
  .side-label{
    padding:16px 18px 8px; font-size:10.5px; font-weight:600; letter-spacing:1px;
    text-transform:uppercase; color:var(--faint);
  }
  .sidebar nav{ padding:0 12px; }
  .sidebar nav a{
    display:flex; align-items:center; gap:10px; padding:9px 11px; margin:2px 0;
    border-radius:8px; font-size:13.5px; font-weight:500; color:var(--ink2);
    transition:.15s;
  }
  .sidebar nav a svg{ flex:0 0 auto; opacity:.85; }
  .sidebar nav a:hover{ color:var(--brand-dark); background:rgba(255,99,71,.08); }
  .sidebar nav a.active{
    color:#fff; background:linear-gradient(120deg,var(--brand),var(--brand-dark));
    font-weight:600; box-shadow:0 4px 12px rgba(255,99,71,.35);
  }
  .side-count{
    margin-left:auto; min-width:20px; height:20px; padding:0 6px; border-radius:999px;
    background:var(--brand-soft); color:var(--brand-dark); font-size:11px; font-weight:600;
    display:grid; place-items:center;
  }
  .sidebar nav a.active .side-count{ background:rgba(255,255,255,.22); color:#fff; }
  .side-foot{ margin-top:auto; padding:14px 18px; font-size:10.5px; color:var(--faint); border-top:1px solid var(--brand-line); }

  .main{ padding:22px 24px; }
  .page{ max-width:1200px; margin:0 auto; }

  /* ---------- Stats ---------- */
  .stats{ display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:22px; }
  .stat{
    background:var(--card); border:1px solid var(--line); border-radius:12px; padding:14px 16px;
    display:flex; align-items:center; gap:13px;
  }
  .s-ico{ width:38px; height:38px; border-radius:9px; display:grid; place-items:center; flex:0 0 auto; }
  .stat.count   .s-ico{ background:var(--brand-soft); color:var(--brand-dark); }
  .stat.revenue .s-ico{ background:var(--green-soft); color:var(--green); }
  .stat.items   .s-ico{ background:var(--amber-soft); color:var(--amber-dot); }
  .s-label{ font-size:10.5px; font-weight:600; letter-spacing:.5px; text-transform:uppercase; color:var(--muted); }
  .s-num{ font-size:22px; font-weight:700; letter-spacing:-.3px; margin-top:2px; font-variant-numeric:tabular-nums; }
  .s-num.pop{ animation:pop .3s ease; }
  @keyframes pop{ 0%{ transform:scale(1); } 45%{ transform:scale(1.14); } 100%{ transform:scale(1); } }

  /* ---------- Section title ---------- */
  .section-title{ display:flex; align-items:center; gap:10px; margin-bottom:16px; flex-wrap:wrap; }
  .section-title h2{ font-size:15.5px; font-weight:600; }
  .section-sub{ font-size:12px; color:var(--muted); }
  .count-pill{
    display:inline-flex; align-items:center; min-width:22px; height:22px; padding:0 8px;
    border-radius:999px; background:var(--brand-soft); color:var(--brand-dark);
    font-size:11.5px; font-weight:600;
  }
  .title-action{ margin-left:auto; }
  .btn-danger{
    height:34px; padding:0 14px; border-radius:8px; cursor:pointer; transition:.15s;
    background:var(--card); border:1px solid var(--red-line); color:var(--red);
    font-weight:600; font-size:12.5px;
  }
  .btn-danger:hover{ background:var(--red-soft); }

  .flash{
    margin-bottom:14px; padding:10px 14px; border-radius:10px;
    font-size:12.5px; font-weight:500; line-height:1.45;
  }
  .flash.ok{ background:var(--green-soft); color:var(--green); border:1px solid #bfe8cd; }
  .flash.error{ background:var(--red-soft); color:var(--red); border:1px solid var(--red-line); }

  /* ---------- Date range filter ---------- */
  .range-bar{
    display:flex; align-items:center; gap:12px; flex-wrap:wrap;
    margin-bottom:18px;
  }
  .range-tabs{
    display:flex; flex-wrap:wrap; gap:4px;
    background:var(--card); border:1px solid var(--line);
    border-radius:10px; padding:4px;
  }
  .range-tab{
    display:inline-flex; align-items:center; justify-content:center;
    padding:7px 13px; border-radius:7px; font-size:12px; font-weight:500;
    color:var(--ink2); white-space:nowrap; transition:.15s;
  }
  .range-tab:hover{ color:var(--brand-dark); background:var(--brand-soft); }
  .range-tab.active{
    color:#fff; background:linear-gradient(120deg,var(--brand),var(--brand-dark));
    font-weight:600; box-shadow:0 2px 8px rgba(255,99,71,.3);
  }
  .range-note{ font-size:11.5px; color:var(--faint); }

  /* ---------- Transaction cards ---------- */
  .orders{ display:grid; gap:14px; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); }
  .order-card{
    background:var(--card); border:1px solid var(--line); border-left:3px solid var(--green-dot);
    border-radius:12px; padding:15px 16px 13px; display:flex; flex-direction:column;
    transition:transform .15s, box-shadow .15s, opacity .25s;
  }
  .order-card:hover{ transform:translateY(-1px); box-shadow:0 4px 14px rgba(120,72,50,.08); }
  .order-card.entering{ animation:enter .3s ease; }
  @keyframes enter{ from{ opacity:0; transform:translateY(8px); } to{ opacity:1; transform:none; } }
  .order-card.leaving{ opacity:0; transform:scale(.98); }

  .oc-head{ display:flex; align-items:flex-start; justify-content:space-between; gap:10px; }
  .oc-table{ font-size:15px; font-weight:600; }
  .oc-table b{ font-weight:700; }
  .oc-meta{ font-size:11px; color:var(--faint); margin-top:3px; font-variant-numeric:tabular-nums; }

  .badge{
    display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px;
    font-size:11.5px; font-weight:600; white-space:nowrap; flex:0 0 auto;
  }
  .badge .bdot{ width:6px; height:6px; border-radius:50%; background:currentColor; opacity:.55; }
  .badge-paid{ background:var(--green-soft); color:var(--green); }

  .items{ margin-top:8px; }
  .item-row{
    display:flex; align-items:baseline; justify-content:space-between; gap:10px;
    padding:7px 0; border-bottom:1px dashed var(--line); font-size:13.5px;
  }
  .item-row:last-child{ border-bottom:none; }
  .item-name{ color:var(--ink2); font-weight:500; }
  .item-qty{ color:var(--brand-dark); font-weight:700; font-size:12.5px; font-variant-numeric:tabular-nums; }
  .item-unit{ display:block; font-size:10px; color:var(--faint); font-weight:400; margin-top:1px; }
  .item-price{ color:var(--ink); font-weight:600; font-size:12px; white-space:nowrap; font-variant-numeric:tabular-nums; }
  .item-none{ font-size:12px; color:var(--faint); font-style:italic; padding:6px 0; }

  .oc-foot{
    display:flex; align-items:center; justify-content:space-between; gap:10px;
    margin-top:auto; padding-top:12px; border-top:1px solid var(--line2);
  }
  .oc-items{ font-size:11px; color:var(--faint); white-space:nowrap; }
  .oc-total{ font-size:11.5px; color:var(--muted); white-space:nowrap; }
  .oc-total b{
    color:var(--brand-dark); font-size:15px; font-weight:700; margin-left:4px;
    font-variant-numeric:tabular-nums;
  }

  /* ---------- Empty state ---------- */
  .empty{ grid-column:1/-1; text-align:center; background:var(--card); border:1px solid var(--line); border-radius:12px; padding:44px 20px; }
  .empty-ico{ width:46px; height:46px; border-radius:50%; background:var(--brand-soft); color:var(--brand-dark); display:grid; place-items:center; margin:0 auto 10px; }
  .empty h3{ font-size:15px; font-weight:600; color:var(--ink); }
  .empty p{ color:var(--muted); font-size:12.5px; margin-top:4px; }
  .empty b{ color:var(--ink2); }
  .empty a{ color:var(--brand-dark); font-weight:600; }
  .empty a:hover{ text-decoration:underline; }

  footer{
    text-align:center; padding:16px; font-size:11.5px; color:var(--faint);
    border-top:1px solid var(--line2);
  }

  /* ---------- Responsive: tablets ---------- */
  @media (max-width:1024px){
    .container{ grid-template-columns:200px minmax(0,1fr); }
  }

  /* ---------- Responsive: mobiles ---------- */
  .overlay{ display:none; }
  @media (max-width:600px){
    .container{ grid-template-columns:1fr; }
    .main{ padding:16px 14px; }
    .brand h1{ font-size:13.5px; } .brand p{ font-size:10px; }
    .live-pill{ font-size:10.5px; padding:5px 9px; }
    .hamburger{ display:flex; }
    .icon-btn{ display:none; }
    .stats{ gap:9px; }
    .stat{ padding:10px 11px; gap:9px; }
    .s-ico{ width:32px; height:32px; border-radius:8px; }
    .s-ico svg{ width:15px; height:15px; }
    .s-num{ font-size:18px; }
    .s-label{ font-size:9px; }
    .range-bar{ gap:8px; margin-bottom:14px; }
    .range-tabs{ width:100%; flex-wrap:nowrap; overflow-x:auto; scrollbar-width:thin; }
    .range-tab{ flex:1 0 auto; padding:7px 11px; font-size:11.5px; }
    .range-note{ width:100%; }
    .title-action{ margin-left:0; width:100%; }
    .btn-danger{ width:100%; height:38px; }
    .orders{ grid-template-columns:1fr; }
    .sidebar{
      position:fixed; top:0; left:-104%; width:76%; max-width:250px; height:100vh;
      z-index:800; transition:left .28s ease; box-shadow:0 0 40px rgba(0,0,0,.25);
    }
    .sidebar.active{ left:0; }
    .overlay.show{ display:block; position:fixed; inset:0; background:rgba(56,48,43,.4); z-index:750; }
  }

  @media (prefers-reduced-motion:reduce){
    .order-card.entering, .live-pill .dot, .s-num.pop{ animation:none !important; }
    .order-card{ transition:none; }
  }
</style>
</head>
<body>

<header>
  <div class="brand">
    <span class="logo">
      <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg>
    </span>
    <div>
      <h1>Book</h1>
      <p>Raman Restaurant</p>
    </div>
  </div>
  <div class="head-right">
    <span class="live-pill" id="livePill"><span class="dot"></span><span id="liveNote">Live</span></span>
    <button class="icon-btn" id="refreshBtn" title="Refresh now" aria-label="Refresh">
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v5h-5"/></svg>
    </button>
    <span class="hamburger" id="hamburger" role="button" aria-label="Menu"><span></span><span></span><span></span></span>
  </div>
</header>

<div class="container">
  <aside class="sidebar" id="sidebar">
    <div class="side-brand">
      <span class="side-logo">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3.5"/></svg>
      </span>
      Raman Restaurant
    </div>
    <div class="side-label">Workspace</div>
    <nav>
      <a href="/api/waiter.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M9 5h12M9 12h12M9 19h12M4 5h.01M4 12h.01M4 19h.01"/></svg>
        Orders <span class="side-count" id="sideOrders"><?php echo $live_orders; ?></span>
      </a>
      <a href="/api/waiter.php#menuAvailability">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5h12M9 12h12M9 19h12"/><path d="m3 5 1.5 1.5L7 4"/><path d="m3 12 1.5 1.5L7 11"/><path d="m3 19 1.5 1.5L7 18"/></svg>
        Menu availability
      </a>
      <a href="/api/history.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v4l2.5 2"/></svg>
        History <span class="side-count" id="sideHistory"><?php echo $history_count; ?></span>
      </a>
      <a class="active" href="/api/book.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg>
        Book <span class="side-count" id="sideCount"><?php echo $book_total; ?></span>
      </a>
    </nav>
    <div class="side-foot">Staff view · QR ordering system</div>
  </aside>

  <main class="main">
    <div class="page">

      <div class="stats">
        <div class="stat count">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg></span>
          <div><div class="s-label">Transactions</div><div class="s-num" id="stCount"><?php echo (int)$view['stats']['count']; ?></div></div>
        </div>
        <div class="stat revenue">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19"/><path d="M6 15h4"/></svg></span>
          <div><div class="s-label">Total revenue</div><div class="s-num" id="stRevenue">Rs. <?php echo number_format((int)$view['stats']['revenue']); ?></div></div>
        </div>
        <div class="stat items">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 10 5-10 5L2 7l10-5z"/><path d="m2 12 10 5 10-5"/><path d="m2 17 10 5 10-5"/></svg></span>
          <div><div class="s-label">Items sold</div><div class="s-num" id="stItems"><?php echo (int)$view['stats']['items']; ?></div></div>
        </div>
      </div>

      <div class="range-bar" aria-label="Transaction period">
        <div class="range-tabs">
          <a class="range-tab<?php echo $range === 'all' ? ' active' : ''; ?>" href="?range=all"<?php echo $range === 'all' ? ' aria-current="page"' : ''; ?>>All</a>
          <a class="range-tab<?php echo $range === 'today' ? ' active' : ''; ?>" href="?range=today"<?php echo $range === 'today' ? ' aria-current="page"' : ''; ?>>Today</a>
          <a class="range-tab<?php echo $range === 'week' ? ' active' : ''; ?>" href="?range=week"<?php echo $range === 'week' ? ' aria-current="page"' : ''; ?>>This week</a>
          <a class="range-tab<?php echo $range === 'month' ? ' active' : ''; ?>" href="?range=month"<?php echo $range === 'month' ? ' aria-current="page"' : ''; ?>>This month</a>
        </div>
        <span class="range-note"><?php echo htmlspecialchars($range_info['label'] . ' · ' . $range_info['hint']); ?></span>
      </div>

      <div class="section-title">
        <h2>Paid Transactions</h2>
        <span class="count-pill" id="bookCount"><?php echo (int)$view['stats']['count']; ?></span>
        <span class="section-sub">newest first</span>
        <form method="POST" class="title-action">
          <input type="hidden" name="range" value="<?php echo htmlspecialchars($range); ?>">
          <button type="submit" name="clear_book" class="btn-danger">Clear Book</button>
        </form>
      </div>

      <?php if ($flash !== ''): ?>
        <div class="flash <?php echo htmlspecialchars($flash_type); ?>" role="status"><?php echo htmlspecialchars($flash); ?></div>
      <?php endif; ?>

      <div class="orders" id="orderGrid"><?php echo book_cards_html($view['rows'], $range); ?></div>

    </div>
  </main>
</div>

<div class="overlay" id="overlay"></div>

<footer>Raman Restaurant · Staff interface</footer>

<script>
/* ================= Helpers ================= */
function esc(s){ return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

function money(n){
  n = Number(n) || 0;
  return n.toLocaleString('en-US');
}

function linesHtml(lines){
  const out = [];
  (lines || []).forEach(line => {
    if (!line || !line.name) return;
    const name  = String(line.name);
    const qty   = Math.max(1, parseInt(line.qty, 10) || 1);
    const unit  = (line.unit === null || line.unit === undefined) ? null : Number(line.unit);
    const price = (line.price === null || line.price === undefined) ? null : Number(line.price);

    out.push('<div class="item-row">' +
               '<span class="item-name">' + esc(name) +
                 (qty > 1 ? ' <span class="item-qty">×' + qty + '</span>' : '') +
                 (qty > 1 && unit !== null ? '<span class="item-unit">Rs. ' + money(unit) + ' each</span>' : '') +
               '</span>' +
               '<span class="item-price">' + (price === null ? '—' : 'Rs. ' + money(price)) + '</span>' +
             '</div>');
  });
  return out.length ? out.join('') : '<div class="item-none">No items recorded</div>';
}

/* ================= Card DOM ================= */
const grid = document.getElementById('orderGrid');
const BOOK_RANGE = <?php echo json_encode($range); ?>;

function buildCard(row){
  const el = document.createElement('div');
  el.className = 'order-card book-card entering';
  el.dataset.key = String(row.key);
  el.innerHTML =
    '<div class="oc-head">' +
      '<div class="oc-ident">' +
        '<div class="oc-table">Table <b>' + esc(row.table) + '</b></div>' +
        '<div class="oc-meta">#' + row.id + ' · ' + esc(row.paid_date) + ' · ' + esc(row.paid_time) + '</div>' +
      '</div>' +
      '<span class="badge badge-paid"><span class="bdot"></span>Paid</span>' +
    '</div>' +
    '<div class="items">' + linesHtml(row.lines) + '</div>' +
    '<div class="oc-foot">' +
      '<span class="oc-items">' + row.count + ' item' + (row.count === 1 ? '' : 's') + '</span>' +
      '<div class="oc-total"><span>Total</span><b>Rs. ' + money(row.total) + '</b></div>' +
    '</div>';
  el.addEventListener('animationend', () => el.classList.remove('entering'), { once:true });
  return el;
}

/* ================= The anti-flash diff =================
   Paid transactions never change, so cards are only reused,
   inserted (fading in) or removed (fading out).            */
function reconcile(rows){
  const pools = new Map();
  grid.querySelectorAll('.order-card').forEach(el => {
    if (el.classList.contains('leaving')) return;
    const k = el.dataset.key || '';
    if (!pools.has(k)) pools.set(k, []);
    pools.get(k).push(el);
  });
  const take = k => {
    const q = pools.get(k);
    const el = q && q.shift();
    if (q && !q.length) pools.delete(k);
    return el || null;
  };

  rows.forEach((row, idx) => {
    const el = take(String(row.key));
    const at = grid.children[idx] || null;
    if (el) {
      if (grid.children[idx] !== el) grid.insertBefore(el, at);
    } else {
      const card = buildCard(row);
      grid.insertBefore(card, at);
    }
  });

  pools.forEach(q => q.forEach(el => {
    el.classList.remove('entering');
    el.classList.add('leaving');
    setTimeout(() => el.remove(), 260);
  }));
}

/* ================= Stats ================= */
const stCount   = document.getElementById('stCount');
const stRevenue = document.getElementById('stRevenue');
const stItems   = document.getElementById('stItems');

function popNum(el, value){
  if (!el || el.textContent === String(value)) return;
  el.textContent = value;
  el.classList.remove('pop');
  void el.offsetWidth;
  el.classList.add('pop');
}
function setStats(s, totalCount){
  popNum(stCount, s.count);
  popNum(stRevenue, 'Rs. ' + money(s.revenue));
  popNum(stItems, s.items);

  const bc = document.getElementById('bookCount');
  if (bc) bc.textContent = s.count;

  // Sidebar badge always shows the all-time Book total, not the filter.
  const sc = document.getElementById('sideCount');
  if (sc) sc.textContent = (totalCount === undefined ? s.count : totalCount);
}

/* ================= Live polling ================= */
const note = document.getElementById('liveNote');
const pill = document.getElementById('livePill');
let lastSync = Date.now();

function refreshNote(){
  if (pill.classList.contains('offline')) return;
  const s = Math.round((Date.now() - lastSync) / 1000);
  note.textContent = s <= 0 ? 'Updated just now' : 'Updated ' + s + 's ago';
}

async function poll(){
  try {
    const res  = await fetch(location.pathname + '?ajax=view&range=' + encodeURIComponent(BOOK_RANGE), { cache:'no-store' });
    const data = await res.json();
    if (data.ok) {
      reconcile(data.rows);
      setStats(data.stats, data.total_count);
      pill.classList.remove('offline');
      lastSync = Date.now();
      refreshNote();
    }
  } catch (e) {
    pill.classList.add('offline');
    note.textContent = 'Reconnecting…';
  }
}

setInterval(() => { if (!document.hidden) poll(); }, 5000);   /* pause when tab hidden */
setInterval(refreshNote, 1000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
document.getElementById('refreshBtn').addEventListener('click', poll);

/* ================= Confirm clearing the Book =================
   Delegated on document so it works with the server-rendered form. */
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (form.dataset.busy) { e.preventDefault(); return; }

  let action = e.submitter ? e.submitter.name : '';
  if (!action) { const b = form.querySelector('button[type=submit][name]'); if (b) action = b.name; }

  if (action === 'clear_book') {
    if (!window.confirm('Clear the ENTIRE Book?\nAll paid transactions will be deleted. History stays served and its orders will show as unpaid again. This cannot be undone.')) {
      e.preventDefault(); return;
    }
  }

  form.dataset.busy = '1';
  setTimeout(() => { delete form.dataset.busy; }, 4000);
});

/* ================= Sidebar (mobile) ================= */
const hamburger = document.getElementById('hamburger');
const sidebar   = document.getElementById('sidebar');
const overlay   = document.getElementById('overlay');

function setMenu(open){
  sidebar.classList.toggle('active', open);
  overlay.classList.toggle('show', open);
  hamburger.classList.toggle('open', open);
}
hamburger.addEventListener('click', () => setMenu(!sidebar.classList.contains('active')));
overlay.addEventListener('click', () => setMenu(false));
</script>

</body>
</html>
