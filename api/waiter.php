<?php
/* ============================================================
   WAITER DASHBOARD - live orders screen (v4)
   ------------------------------------------------------------
   - Orange & white theme, clean professional layout
   - Safe PREPARED statement for the Serve action
   - Stat cards: Live orders / Tables waiting / Items to deliver
   - Smart sorting: oldest waiting order on top
   - Serve: asks for confirmation, archives the order into the
     history table (history = served orders only), then clears
     the live list
   - AJAX refresh every 5s using a DOM DIFF:
       existing cards update in place (no flashing), only
       genuinely new cards animate, served cards fade out.
     Works without JavaScript too (<noscript> refresh).
   - Menu availability strip: tap a dish to mark it sold out
     (or tap again to put it back on the menu).
   - Fully responsive: safe-area insets, 100dvh, phones from 320px
     and phone landscape; 44px tap targets and a locked drawer.
   - On-device order alarm (Option A): Web Audio siren + vibration
     + flashing screen while this dashboard is open and awake.
   ============================================================ */
include 'config.php';
include 'menu.php';
include 'book_lib.php';

/* ---------- status -> label / badge class / state ----------
   'Pending' rows may still exist from older data; they display
   as an amber badge but there is no Pending button anymore.   */
function status_info($status) {
    $s = strtolower(trim((string)$status));
    if ($s === 'pending') return array('Pending', 'badge-pending', 'pending');
    if ($s === 'serving') return array('Serving', 'badge-serving', 'serving');
    if ($s === '')        return array('New',     'badge-new',     'new');
    return array(ucfirst($s), 'badge-new', 'new');
}

/* ---------- Items text -> "to deliver" list (costumer.php "(2x)" format) ---------- */
function item_rows_html($items_text) {
    $parts = explode(',', (string)$items_text);
    $out   = '';
    $count = 0;
    foreach ($parts as $one) {
        $one = trim($one);
        if ($one === '') { continue; }
        $qty = 0;
        if (preg_match('/^(.*?)\((\d+)x\)$/u', $one, $m)) {
            $one = trim($m[1]);
            $qty = max(1, (int)$m[2]);
        }
        $count++;
        $out .= '<div class="item-row">'
              .   '<span class="item-name">' . htmlspecialchars($one) . '</span>'
              .   ($qty > 1 ? '<span class="item-qty">×' . $qty . '</span>' : '')
              . '</div>';
    }
    return $count ? $out : '<div class="item-none">No items recorded</div>';
}

/* ---------- render cards (initial server render; JS repaints in place) ---------- */
function cards_html(array $rows) {
    if (!$rows) {
        return '<div class="empty"><div class="empty-ico">'
             . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>'
             . '</div><h3>No live orders</h3>'
             . '<p>New customer orders will appear here automatically.</p></div>';
    }
    $html = '';
    foreach ($rows as $row) {
        $badge = status_info($row['status']);
        $html .= '<div class="order-card state-' . $badge[2] . '" data-key="' . htmlspecialchars($row['key']) . '">'
               .   '<div class="oc-head">'
               .     '<div class="oc-ident">'
               .       '<div class="oc-table">Table <b>' . htmlspecialchars($row['table']) . '</b></div>'
               .     '</div>'
               .     '<span class="badge ' . $badge[1] . '"><span class="bdot"></span>' . htmlspecialchars($badge[0]) . '</span>'
               .   '</div>'
               .   '<div class="items">' . item_rows_html($row['items']) . '</div>'
               .   '<form method="POST" class="card-actions">'
               .     '<input type="hidden" name="ID" value="' . (int)$row['id'] . '">'
               .     '<button type="submit" name="serve" class="btn">Serve</button>'
               .   '</form>'
               . '</div>';
    }
    return $html;
}

/* ---------- menu availability strip (server render; JS toggles it in place) ---------- */
function availability_strip_html(array $catalog, array $unavailable) {
    $off  = array_flip($unavailable);
    $html = '';

    foreach ($catalog as $name => $item) {
        $is_off   = isset($off[$name]);
        $esc_name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $emoji    = htmlspecialchars((string)($item['emoji'] ?? '🍽️'), ENT_QUOTES, 'UTF-8');
        $img      = trim((string)($item['img'] ?? ''));
        $title    = $is_off ? 'Sold out — tap to make available' : 'Available — tap to mark sold out';

        $html .= '<button type="button" class="dish-chip' . ($is_off ? ' unavailable' : '') . '"'
               .   ' data-name="' . $esc_name . '"'
               .   ' aria-pressed="' . ($is_off ? 'true' : 'false') . '"'
               .   ' title="' . $title . '">'
               .   '<span class="dish-thumb">'
               .     '<span class="dish-emoji" aria-hidden="true">' . $emoji . '</span>';

        if ($img !== '') {
            $html .= '<img src="' . htmlspecialchars($img, ENT_QUOTES, 'UTF-8') . '" alt="" loading="lazy"'
                   . ' onerror="this.style.display=\'none\'">';
        }

        $html .= '</span>'
               .   '<span class="dish-name">' . $esc_name . '</span>'
               . '</button>';
    }

    return $html;
}

/* ---------- one data load = rows + stats (page + AJAX share this) ---------- */
function load_orders($con) {
    $rows = array();
    // `Table` in backticks (reserved word). Oldest waiting on top (classic queue).
    $sql = "SELECT * FROM orders ORDER BY ID ASC";
    $result = $con->query($sql);
    if ($result) {
        while ($r = $result->fetch_assoc()) {
            $rows[] = array(
                'key'    => 'id' . (int)$r['ID'],
                'id'     => (int)$r['ID'],
                'table'  => (string)$r['Table'],
                'items'  => (string)($r['Items'] ?? ''),
                'status' => (string)($r['status'] ?? ''),
            );
        }
        $result->free();
    }

    // Stats: live count, distinct tables waiting, total item quantities
    $tables = array();
    $items  = 0;
    foreach ($rows as $r) {
        $t = strtolower(trim($r['table']));
        if ($t !== '') { $tables[$t] = true; }
        foreach (explode(',', $r['items']) as $one) {
            $one = trim($one);
            if ($one === '') { continue; }
            $qty = 1;
            if (preg_match('/^(.*?)\((\d+)x\)$/u', $one, $m)) { $qty = max(1, (int)$m[2]); }
            $items += $qty;
        }
    }
    $stats = array('total' => count($rows), 'tables' => count($tables), 'items' => $items);

    return array('ok' => (bool)$result, 'stats' => $stats, 'rows' => $rows);
}

/* ============================================================
   DATABASE + ACTIONS
   ============================================================ */
$con = db_orders();

/* --- Serve: archive a copy into history (served-only archive),
       then clear the order from the live list --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['ID']) ? (int)$_POST['ID'] : 0;

    if ($id > 0 && isset($_POST['serve'])) {
        // 1) read the order
        $stmt = $con->prepare("SELECT `Table`, `Items` FROM orders WHERE ID = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($t_val, $i_val);
        $found = $stmt->fetch();
        $stmt->close();

        if ($found) {
            // 2) archive into history (only SERVED orders land here)
            $ins = $con->prepare("INSERT INTO history (`Table`, `Items`) VALUES (?, ?)");
            $ins->bind_param('ss', $t_val, $i_val);
            $ins->execute();
            $ins->close();

            // 3) remove from the live list
            $del = $con->prepare("DELETE FROM orders WHERE ID = ?");
            $del->bind_param('i', $id);
            $del->execute();
            $del->close();
        }
    }

    // Post/Redirect/Get: no "resend form?" popup on refresh
    $con->close();
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

/* --- AJAX endpoint: rows + stats as JSON (client diffs the DOM) --- */
if (($_GET['ajax'] ?? '') === 'view') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(load_orders($con), JSON_UNESCAPED_UNICODE);
    $con->close();
    exit;
}

/* --- normal page load --- */
$view = load_orders($con);

$menu_catalog     = menu_catalog();
$menu_unavailable = menu_unavailable_names($con);
if (!is_array($menu_unavailable)) { $menu_unavailable = array(); }
$menu_soldout_count = count($menu_unavailable);

$book_stats = book_stats($con);
$book_count = (int)$book_stats['count'];

$con->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Waiter Dashboard · Raman Restaurant</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="icon" type="image/png" sizes="64x64" href="/favicon.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta name="theme-color" content="#ff6347">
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
    --head-h:60px;                       /* header height, overridden per breakpoint */
  }
  *{ margin:0; padding:0; box-sizing:border-box; font-family:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; }
  html{ scroll-behavior:smooth; -webkit-text-size-adjust:100%; text-size-adjust:100%; }
  body{
    background:var(--bg); color:var(--ink);
    min-height:100vh; min-height:100dvh;
    overflow-x:hidden; overflow-x:clip;
  }
  body.menu-open, body.alarm-open{ overflow:hidden; }
  [hidden]{ display:none !important; }
  a{ text-decoration:none; -webkit-tap-highlight-color:transparent; }
  button{ font-family:inherit; -webkit-tap-highlight-color:transparent; touch-action:manipulation; }
  /* iOS zooms focused inputs under 16px - keep all form controls at 16px+ */
  input, select, textarea{ font-size:16px; }
  a:focus-visible, button:focus-visible{ outline:2px solid var(--brand-dark); outline-offset:2px; border-radius:8px; }

  /* ---------- Top bar ---------- */
  header{
    position:sticky; top:0; z-index:700; background:var(--card);
    height:calc(var(--head-h) + env(safe-area-inset-top));
    padding:env(safe-area-inset-top) calc(18px + env(safe-area-inset-right)) 0 calc(18px + env(safe-area-inset-left));
    display:flex; align-items:center; justify-content:space-between; gap:12px;
    border-bottom:1px solid var(--line);
  }
  .head-top{ display:flex; align-items:center; justify-content:space-between; gap:10px; min-width:0; flex:1 1 auto; }
  .brand{ display:flex; align-items:center; gap:11px; min-width:0; }
  .brand .logo{
    width:34px; height:34px; border-radius:9px; background:var(--brand-soft);
    display:grid; place-items:center; color:var(--brand-dark); flex:0 0 auto;
  }
  .brand h1{ font-size:15px; font-weight:600; letter-spacing:-.1px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .brand p{ font-size:11.5px; color:var(--muted); margin-top:1px; white-space:nowrap; }
  .head-right{ display:flex; align-items:center; gap:9px; flex:0 0 auto; min-width:0; }
  .live-pill{
    position:relative;
    display:flex; align-items:center; gap:7px; background:var(--card);
    border:1px solid var(--line); padding:6px 11px; border-radius:999px;
    font-size:11.5px; font-weight:500; color:var(--muted); white-space:nowrap;
  }
  .live-pill .dot{ width:7px; height:7px; border-radius:50%; background:var(--green-dot); animation:pulse 2s infinite; flex:0 0 auto; }
  @keyframes pulse{ 0%,100%{ box-shadow:0 0 0 0 rgba(34,197,94,.4); } 50%{ box-shadow:0 0 0 5px rgba(34,197,94,0); } }
  .live-pill.offline .dot{ background:#ef4444; animation:none; }
  .live-pill.offline{ color:var(--red); border-color:var(--red-line); }
  .icon-btn{
    background:var(--card); border:1px solid var(--line); color:var(--ink2);
    width:44px; height:44px; border-radius:10px; display:grid; place-items:center;
    cursor:pointer; transition:.15s; flex:0 0 auto;
  }
  .icon-btn:hover{ background:var(--line2); }
  .alarm-btn{
    display:inline-flex; align-items:center; justify-content:center; gap:7px;
    height:44px; padding:0 13px; border-radius:999px; cursor:pointer; white-space:nowrap;
    border:1px solid var(--brand-line); background:var(--brand-soft); color:var(--brand-dark);
    font-size:12.5px; font-weight:600; transition:.15s; flex:0 0 auto;
  }
  .alarm-btn:hover{ background:#ffe3d9; }
  .alarm-btn svg{ flex:0 0 auto; }
  .alarm-btn.is-on{
    background:linear-gradient(120deg,var(--brand),var(--brand-dark)); color:#fff;
    border-color:transparent; box-shadow:0 3px 10px rgba(255,99,71,.3);
  }
  .alarm-btn.needs-arm{
    background:#fff7ed; border-color:#fdba74; color:#9a3412;
    animation:rearmNudge 2s infinite;
  }
  @keyframes rearmNudge{ 0%,100%{ box-shadow:0 0 0 0 rgba(249,115,22,.3); } 50%{ box-shadow:0 0 0 5px rgba(249,115,22,0); } }
  .alarm-test{
    width:44px; height:44px; border-radius:999px; flex:0 0 auto; cursor:pointer;
    border:1px solid var(--line); background:var(--card); color:var(--ink2);
    display:grid; place-items:center; transition:.15s;
  }
  .alarm-test:hover{ background:var(--line2); }
  .hamburger{
    display:none; flex-direction:column; align-items:center; justify-content:center; gap:4px;
    width:44px; height:44px; padding:0; background:none; border:none; border-radius:10px;
    cursor:pointer; flex:0 0 auto;
  }
  .hamburger span{ width:16px; height:2px; background:var(--ink2); border-radius:2px; display:block; transition:.25s; }
  .hamburger.open span:nth-child(1){ transform:translateY(6px) rotate(45deg); }
  .hamburger.open span:nth-child(2){ opacity:0; }
  .hamburger.open span:nth-child(3){ transform:translateY(-6px) rotate(-45deg); }

  /* ---------- Layout ---------- */
  .container{
    display:grid; grid-template-columns:222px minmax(0,1fr);
    min-height:calc(100vh - var(--head-h));
    min-height:calc(100dvh - var(--head-h) - env(safe-area-inset-top));
  }

  /* ---------- Sidebar (warm peach) ---------- */
  .sidebar{
    background: linear-gradient(180deg,#fff5f0,#ffece5); border-right:1px solid var(--brand-line);
    display:flex; flex-direction:column;
    position:sticky; top:calc(var(--head-h) + env(safe-area-inset-top));
    height:calc(100vh - var(--head-h));
    height:calc(100dvh - var(--head-h) - env(safe-area-inset-top));
    overflow:auto; overscroll-behavior:contain;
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
    display:flex; align-items:center; gap:10px; padding:11px 11px; margin:2px 0;
    border-radius:8px; font-size:13.5px; font-weight:500; color:var(--ink2);
    min-height:44px; transition:.15s;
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
  .side-count.warn{ background:var(--red-soft); color:var(--red); }
  .sidebar nav a.active .side-count{ background:rgba(255,255,255,.22); color:#fff; }
  .side-foot{ margin-top:auto; padding:14px 18px; font-size:10.5px; color:var(--faint); border-top:1px solid var(--brand-line); }

  .main{ padding:22px calc(24px + env(safe-area-inset-right)) 22px calc(24px + env(safe-area-inset-left)); min-width:0; }
  .page{ max-width:1200px; margin:0 auto; }

  /* ---------- Stats ---------- */
  .stats{ display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:22px; }
  .stat{
    background:var(--card); border:1px solid var(--line); border-radius:12px; padding:14px 16px;
    display:flex; align-items:center; gap:13px; min-width:0;
  }
  .stat > div{ min-width:0; }
  .s-ico{ width:38px; height:38px; border-radius:9px; display:grid; place-items:center; flex:0 0 auto; }
  .stat.total  .s-ico{ background:var(--brand-soft); color:var(--brand-dark); }
  .stat.tables .s-ico{ background:var(--amber-soft); color:var(--amber-dot); }
  .stat.items  .s-ico{ background:var(--green-soft); color:var(--green-dot); }
  .s-label{ font-size:10.5px; font-weight:600; letter-spacing:.5px; text-transform:uppercase; color:var(--muted); line-height:1.15; }
  .s-num{ font-size:22px; font-weight:700; letter-spacing:-.3px; margin-top:2px; font-variant-numeric:tabular-nums; }
  .s-num.pop{ animation:pop .3s ease; }
  @keyframes pop{ 0%{ transform:scale(1); } 45%{ transform:scale(1.14); } 100%{ transform:scale(1); } }

  /* ---------- Menu availability ---------- */
  .avail-section{
    background:var(--card); border:1px solid var(--line); border-radius:12px;
    padding:14px 16px 10px; margin-bottom:22px; scroll-margin-top:calc(var(--head-h) + 16px);
  }
  .avail-section:target{ border-color:var(--brand-line); box-shadow:0 0 0 3px rgba(255,99,71,.12); }
  .avail-section .section-title{ margin-bottom:9px; flex-wrap:wrap; }
  .avail-hint{ font-size:11px; color:var(--faint); margin-left:2px; line-height:1.4; }
  .avail-strip{
    display:flex; gap:8px; overflow-x:auto; padding:3px 2px 8px;
    scrollbar-width:thin; scrollbar-color:#ffd9cc transparent;
  }
  .avail-strip::-webkit-scrollbar{ height:5px; }
  .avail-strip::-webkit-scrollbar-thumb{ background:#ffd9cc; border-radius:999px; }
  .dish-chip{
    flex:0 0 76px; width:76px; border:none; background:none; cursor:pointer;
    display:flex; flex-direction:column; align-items:center; gap:6px;
    padding:4px 2px 5px; border-radius:10px; transition:.15s;
  }
  .dish-chip:hover{ background:var(--brand-soft); }
  .dish-chip:active{ transform:scale(.96); }
  .dish-thumb{
    position:relative; width:44px; height:44px; border-radius:50%; overflow:hidden;
    display:grid; place-items:center; background:linear-gradient(135deg,#ffe8dd,#ffd0ba);
    border:2px solid #fff; box-shadow:0 2px 8px rgba(120,72,50,.16); flex:0 0 auto;
  }
  .dish-thumb img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
  .dish-emoji{ font-size:20px; line-height:1; }
  .dish-name{
    font-size:10.5px; font-weight:500; color:var(--ink2); text-align:center;
    line-height:1.25; max-width:76px; display:-webkit-box;
    -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;
  }
  .dish-chip.unavailable .dish-thumb{ background:#ece9e7; }
  .dish-chip.unavailable .dish-thumb img{ filter:grayscale(1); opacity:.4; }
  .dish-chip.unavailable .dish-emoji{ filter:grayscale(1); opacity:.4; }
  .dish-chip.unavailable .dish-thumb::after{
    content:''; position:absolute; left:-30%; right:-30%; top:50%; height:3px;
    background:#dc2626; border-radius:3px; transform:translateY(-50%) rotate(-45deg);
    box-shadow:0 0 0 1px rgba(255,255,255,.65); z-index:2;
  }
  .dish-chip.unavailable .dish-name{ color:var(--faint); }
  .dish-chip[aria-busy="true"]{ opacity:.55; pointer-events:none; }
  .dish-toast{
    position:fixed; left:50%; bottom:calc(24px + env(safe-area-inset-bottom)); z-index:950;
    transform:translate(-50%,16px); opacity:0; pointer-events:none;
    background:var(--ink); color:#fff; font-size:12.5px; font-weight:500;
    padding:9px 16px; border-radius:999px; box-shadow:0 8px 24px rgba(0,0,0,.28);
    max-width:calc(100vw - 32px); text-align:center; transition:opacity .2s, transform .2s;
  }
  .dish-toast.show{ opacity:1; transform:translate(-50%,0); }

  /* ---------- Section title ---------- */
  .section-title{ display:flex; align-items:center; gap:10px; margin-bottom:14px; }
  .section-title h2{ font-size:15.5px; font-weight:600; }
  .section-sub{ font-size:12px; color:var(--muted); }

  /* ---------- Order cards ---------- */
  .orders{ display:grid; gap:14px; grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr)); }
  .order-card{
    background:var(--card); border:1px solid var(--line); border-left:3px solid var(--faint);
    border-radius:12px; padding:15px 16px 13px; display:flex; flex-direction:column;
    transition:transform .15s, box-shadow .15s, opacity .25s;
  }
  .order-card:hover{ transform:translateY(-1px); box-shadow:0 4px 14px rgba(120,72,50,.08); }
  .state-new     { border-left-color:var(--brand); }
  .state-pending { border-left-color:var(--amber-dot); }
  .state-serving { border-left-color:var(--green-dot); }
  .order-card.entering{ animation:enter .3s ease; }
  @keyframes enter{ from{ opacity:0; transform:translateY(8px); } to{ opacity:1; transform:none; } }
  .order-card.leaving{ opacity:0; transform:scale(.98); }

  .oc-head{ display:flex; align-items:flex-start; justify-content:space-between; gap:10px; }
  .oc-table{ font-size:15px; font-weight:600; }
  .oc-table b{ font-weight:700; }

  .badge{
    display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px;
    font-size:11.5px; font-weight:600; white-space:nowrap; flex:0 0 auto;
  }
  .badge .bdot{ width:6px; height:6px; border-radius:50%; background:currentColor; opacity:.55; }
  .badge-new{ background:var(--brand-soft); color:var(--brand-dark); }
  .badge-pending{ background:var(--amber-soft); color:var(--amber); }
  .badge-serving{ background:var(--green-soft); color:var(--green); }

  .items{ margin-top:4px; }
  .item-row{
    display:flex; align-items:baseline; justify-content:space-between; gap:10px;
    padding:7px 0; border-bottom:1px dashed var(--line); font-size:13.5px;
  }
  .item-row:last-child{ border-bottom:none; }
  .item-name{ color:var(--ink2); font-weight:500; }
  .item-qty{ color:var(--brand-dark); font-weight:700; font-size:12.5px; font-variant-numeric:tabular-nums; }
  .item-none{ font-size:12px; color:var(--faint); font-style:italic; padding:6px 0; }

  .card-actions{ display:flex; gap:8px; margin-top:auto; padding-top:13px; }
  .btn{
    width:100%; height:44px; border:none; border-radius:8px; cursor:pointer;
    background:linear-gradient(120deg,var(--brand),var(--brand-dark)); color:#fff;
    font-weight:600; font-size:14px; transition:.15s; box-shadow:0 3px 10px rgba(255,99,71,.3);
  }
  .btn:hover{ box-shadow:0 5px 14px rgba(255,99,71,.4); transform:translateY(-1px); }
  button:disabled{ opacity:.55; cursor:wait; }

  /* ---------- Empty state ---------- */
  .empty{ grid-column:1/-1; text-align:center; background:var(--card); border:1px solid var(--line); border-radius:12px; padding:44px 20px; }
  .empty-ico{ width:46px; height:46px; border-radius:50%; background:var(--brand-soft); color:var(--brand-dark); display:grid; place-items:center; margin:0 auto 10px; }
  .empty h3{ font-size:15px; font-weight:600; color:var(--ink); }
  .empty p{ color:var(--muted); font-size:12.5px; margin-top:4px; }

  footer{
    text-align:center; padding:16px calc(16px + env(safe-area-inset-right)) calc(16px + env(safe-area-inset-bottom)) calc(16px + env(safe-area-inset-left));
    font-size:11.5px; color:var(--faint);
    border-top:1px solid var(--line2);
  }

  /* ---------- On-device order alarm overlay ---------- */
  .alarm-overlay{
    position:fixed; inset:0; z-index:1200; display:grid; place-items:center; text-align:center;
    background:#8e1b12;
    padding:calc(18px + env(safe-area-inset-top)) calc(18px + env(safe-area-inset-right)) calc(18px + env(safe-area-inset-bottom)) calc(18px + env(safe-area-inset-left));
  }
  .alarm-overlay::before{
    content:''; position:absolute; inset:0; pointer-events:none;
    background:radial-gradient(circle at 50% 25%, #ff8a50 0%, #ff3d00 48%, #9e1b0e 100%);
    animation:alarmFlash .75s ease-in-out infinite alternate;
  }
  @keyframes alarmFlash{ from{ opacity:.45; } to{ opacity:1; } }
  .alarm-box{
    position:relative; z-index:1; width:min(560px,100%); color:var(--ink);
    max-height:calc(100vh - 36px);
    max-height:calc(100dvh - 36px - env(safe-area-inset-top) - env(safe-area-inset-bottom));
    overflow:auto; background:#fff; border-radius:18px;
    padding:24px 20px calc(20px + env(safe-area-inset-bottom));
    box-shadow:0 24px 80px rgba(0,0,0,.45), 0 0 0 4px rgba(255,255,255,.35);
  }
  .alarm-kicker{ font-size:12px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:var(--brand-dark); }
  .alarm-box h2{ font-size:clamp(26px,7vw,42px); line-height:1.05; letter-spacing:-.5px; margin-top:6px; }
  .alarm-items{ margin-top:14px; text-align:left; max-height:38vh; overflow:auto; border-top:1px solid var(--line); }
  .alarm-order{ padding-top:10px; }
  .alarm-order + .alarm-order{ border-top:1px solid var(--line); margin-top:6px; }
  .alarm-order-table{ font-size:13px; font-weight:700; color:var(--brand-dark); padding:2px 0; }
  .alarm-items .item-row{ font-size:14.5px; padding:8px 0; }
  .alarm-items .item-name{ color:var(--ink); }
  .alarm-ack{
    width:100%; min-height:56px; margin-top:18px; border:none; border-radius:12px; cursor:pointer;
    background:linear-gradient(120deg,#ff5a36,#c62828); color:#fff;
    font-size:18px; font-weight:700; letter-spacing:.2px;
    box-shadow:0 6px 18px rgba(198,40,40,.4);
  }
  .alarm-ack:active{ transform:scale(.99); }
  .alarm-arm{
    width:100%; min-height:48px; margin-top:16px; border-radius:12px; cursor:pointer;
    border:1px solid #fdba74; background:#fff7ed; color:#9a3412;
    font-size:15px; font-weight:700;
  }
  .alarm-arm[hidden]{ display:none !important; }
  .alarm-foot{ margin-top:10px; font-size:11px; line-height:1.45; color:var(--muted); }

  /* ---------- Responsive: tablets and below ---------- */
  @media (max-width:1024px){
    .container{ grid-template-columns:200px minmax(0,1fr); }
  }

  .overlay{ display:none; }

  @media (max-width:768px){
    .container{ grid-template-columns:1fr; }
    .hamburger{ display:flex; }
    .brand .logo{ width:32px; height:32px; }
    .main{ padding:18px calc(18px + env(safe-area-inset-right)) 20px calc(18px + env(safe-area-inset-left)); }
    .sidebar{
      position:fixed; top:0; left:calc(-1 * min(82vw,280px) - 24px);
      width:min(82vw,280px); max-width:280px; height:100vh; height:100dvh;
      z-index:800; transition:left .28s ease; box-shadow:0 0 40px rgba(0,0,0,.25);
      padding-top:env(safe-area-inset-top); padding-bottom:env(safe-area-inset-bottom);
    }
    .sidebar.active{ left:0; }
    .overlay.show{ display:block; position:fixed; inset:0; background:rgba(56,48,43,.4); z-index:750; }
    .orders{ grid-template-columns:repeat(auto-fill,minmax(min(280px,100%),1fr)); }
  }

  /* ---------- Responsive: phones ---------- */
  @media (max-width:600px){
    :root{ --head-h:108px; }
    header{
      flex-direction:column; align-items:stretch; justify-content:center; gap:6px;
      padding:calc(6px + env(safe-area-inset-top)) calc(12px + env(safe-area-inset-right)) 6px calc(12px + env(safe-area-inset-left));
    }
    .head-top{ flex:0 0 auto; width:100%; }
    .head-right{ width:100%; justify-content:space-between; gap:6px; }
    .brand{ gap:9px; }
    .brand h1{ font-size:13.5px; } .brand p{ font-size:10px; }
    .live-pill{ font-size:10.5px; padding:5px 9px; }
    .main{ padding:16px calc(14px + env(safe-area-inset-right)) 18px calc(14px + env(safe-area-inset-left)); }
    .stats{ gap:9px; margin-bottom:16px; }
    .stat{ padding:10px 11px; gap:9px; }
    .s-ico{ width:32px; height:32px; border-radius:8px; }
    .s-ico svg{ width:15px; height:15px; }
    .s-num{ font-size:18px; }
    .s-label{ font-size:9px; }
    .avail-section{ padding:12px 12px 8px; margin-bottom:16px; }
    .avail-hint{ font-size:10px; }
    .dish-chip{ flex-basis:70px; width:70px; }
    .dish-name{ font-size:9.5px; max-width:70px; }
    .section-title{ margin-bottom:12px; }
    .section-title h2{ font-size:14.5px; }
    .section-sub{ font-size:11.5px; }
    .orders{ grid-template-columns:1fr; gap:12px; }
    .order-card{ padding:14px 14px 12px; }
    footer{ font-size:11px; padding-top:14px; }
    .alarm-box{ border-radius:14px; padding:20px 16px calc(16px + env(safe-area-inset-bottom)); }
    .alarm-items{ max-height:34vh; }
  }

  @media (max-width:430px){
    header{ padding-left:calc(10px + env(safe-area-inset-left)); padding-right:calc(10px + env(safe-area-inset-right)); }
    .head-right{ gap:5px; }
    .alarm-btn{ padding:0 10px; font-size:12px; }
    .stat{ padding:9px 10px; gap:8px; }
    .s-ico{ width:30px; height:30px; }
    .s-num{ font-size:17px; }
    .s-label{ font-size:8.5px; letter-spacing:.3px; }
    .avail-hint{ display:block; margin-left:0; }
  }

  /* 2 + 1 stat layout on the narrowest phones */
  @media (max-width:380px){
    .stats{ grid-template-columns:repeat(2,1fr); }
    .stat.items{ grid-column:1/-1; }
  }

  /* Tiny phones: keep the status dot, hide its text visually (still read by screen readers) */
  @media (max-width:340px){
    .live-pill{ width:36px; height:36px; padding:0; justify-content:center; }
    .live-pill #liveNote{
      position:absolute; width:1px; height:1px; margin:-1px; padding:0;
      overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0;
    }
  }

  @media (max-width:360px){
    :root{ --head-h:104px; }
    header{ gap:4px; padding-top:calc(4px + env(safe-area-inset-top)); padding-bottom:4px; }
    .brand p{ display:none; }
    .brand h1{ font-size:13px; }
    .alarm-btn{ padding:0 8px; gap:5px; font-size:11.5px; }
    .head-right{ gap:4px; }
    .main{ padding:14px calc(11px + env(safe-area-inset-right)) 16px calc(11px + env(safe-area-inset-left)); }
    .stats{ gap:8px; }
    .s-ico{ width:28px; height:28px; }
    .dish-chip{ flex-basis:64px; width:64px; }
    .dish-name{ max-width:64px; font-size:9px; }
    .order-card{ padding:12px 12px 10px; }
    .item-row{ font-size:13px; }
    .empty{ padding:34px 14px; }
  }

  /* ---------- Responsive: phone landscape (short viewport) ---------- */
  @media (max-height:520px) and (orientation:landscape){
    :root{ --head-h:56px; }
    header{
      flex-direction:row; align-items:center; gap:10px;
      height:calc(56px + env(safe-area-inset-top));
      padding:env(safe-area-inset-top) calc(12px + env(safe-area-inset-right)) 0 calc(12px + env(safe-area-inset-left));
    }
    .head-top{ flex:1 1 auto; width:auto; }
    .head-right{ flex:0 0 auto; width:auto; justify-content:flex-end; gap:6px; }
    .brand .logo{ width:30px; height:30px; }
    .brand h1{ font-size:13px; }
    .brand p{ display:none; }
    .live-pill{ display:none; }
    .main{ padding-top:10px; padding-bottom:12px; }
    .stats{ margin-bottom:12px; gap:9px; }
    .stat{ padding:8px 10px; gap:8px; }
    .s-ico{ width:30px; height:30px; }
    .s-num{ font-size:17px; }
    .s-label{ font-size:8.5px; }
    .avail-section{ padding:10px 12px 6px; margin-bottom:12px; }
    .avail-strip{ padding-bottom:4px; }
    .dish-thumb{ width:40px; height:40px; }
    .dish-name{ font-size:9.5px; }
    .section-title{ margin-bottom:8px; }
    .order-card{ padding:11px 12px 10px; }
    .item-row{ padding:5px 0; }
    .alarm-box{ padding-top:16px; }
    .alarm-box h2{ font-size:clamp(22px,5vw,34px); }
    .alarm-items{ max-height:30vh; }
  }

  @media (prefers-reduced-motion:reduce){
    .order-card.entering, .live-pill .dot, .s-num.pop, .alarm-btn.needs-arm{ animation:none !important; }
    .order-card{ transition:none; }
    .sidebar{ transition:none; }
    /* keep a clear static warning instead of the flashing overlay */
    .alarm-overlay::before{ animation:none !important; opacity:1; }
  }
</style>
</head>
<body>

<header>
  <div class="head-top">
    <div class="brand">
      <span class="logo">
        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="3.5"/></svg>
      </span>
      <div>
        <h1>Waiter Dashboard</h1>
        <p>Raman Restaurant</p>
      </div>
    </div>
    <button class="hamburger" id="hamburger" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="sidebar"><span></span><span></span><span></span></button>
  </div>
  <div class="head-right">
    <span class="live-pill" id="livePill"><span class="dot"></span><span id="liveNote">Live</span></span>
    <button class="alarm-btn" id="alarmBtn" type="button" aria-pressed="false" title="Enable the on-device order alarm">
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/></svg>
      <span id="alarmBtnText">Enable alerts</span>
    </button>
    <button class="alarm-test" id="alarmTestBtn" type="button" title="Test alarm sound and vibration" aria-label="Test alarm">
      <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/></svg>
    </button>
    <button class="icon-btn" id="refreshBtn" title="Refresh now" aria-label="Refresh">
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v5h-5"/></svg>
    </button>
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
      <a class="active" href="/api/waiter.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M9 5h12M9 12h12M9 19h12M4 5h.01M4 12h.01M4 19h.01"/></svg>
        Orders <span class="side-count" id="sideCount"><?php echo (int)$view['stats']['total']; ?></span>
      </a>
      <a href="#menuAvailability" id="navAvailability">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5h12M9 12h12M9 19h12"/><path d="m3 5 1.5 1.5L7 4"/><path d="m3 12 1.5 1.5L7 11"/><path d="m3 19 1.5 1.5L7 18"/></svg>
        Menu availability <span class="side-count<?php echo $menu_soldout_count ? ' warn' : ''; ?>" id="availCount"><?php echo (int)$menu_soldout_count; ?></span>
      </a>
      <a href="/api/history.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v4l2.5 2"/></svg>
        History
      </a>
      <a href="/api/book.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg>
        Book <span class="side-count" id="sideBook"><?php echo $book_count; ?></span>
      </a>
    </nav>
    <div class="side-foot">Staff view · QR ordering system</div>
  </aside>

  <main class="main">
    <div class="page">

      <div class="stats">
        <div class="stat total">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 9h6M9 13h6M9 17h4"/></svg></span>
          <div><div class="s-label">Live orders</div><div class="s-num" id="stTotal"><?php echo (int)$view['stats']['total']; ?></div></div>
        </div>
        <div class="stat tables">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg></span>
          <div><div class="s-label">Tables waiting</div><div class="s-num" id="stTables"><?php echo (int)$view['stats']['tables']; ?></div></div>
        </div>
        <div class="stat items">
          <span class="s-ico"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 10 5-10 5L2 7l10-5z"/><path d="m2 12 10 5 10-5"/><path d="m2 17 10 5 10-5"/></svg></span>
          <div><div class="s-label">Items to deliver</div><div class="s-num" id="stItems"><?php echo (int)$view['stats']['items']; ?></div></div>
        </div>
      </div>

      <section class="avail-section" id="menuAvailability" aria-labelledby="availTitle">
        <div class="section-title">
          <h2 id="availTitle">Menu availability</h2>
          <span class="avail-hint">tap to hide a dish from the customer menu · tap again to re-enable</span>
        </div>
        <div class="avail-strip" id="availStrip"><?php echo availability_strip_html($menu_catalog, $menu_unavailable); ?></div>
      </section>

      <div class="section-title">
        <h2>Live Orders</h2>
        <span class="section-sub">oldest waiting on top</span>
      </div>

      <div class="orders" id="orderGrid"><?php echo cards_html($view['rows']); ?></div>

    </div>
  </main>
</div>

<div class="overlay" id="overlay"></div>
<div class="dish-toast" id="dishToast" role="status" aria-live="polite"></div>

<!-- On-device alarm overlay: sound + vibration + flashing screen while the dashboard is open -->
<div class="alarm-overlay" id="alarmOverlay" role="alertdialog" aria-modal="true" aria-labelledby="alarmTitle" aria-describedby="alarmBody" hidden>
  <div class="alarm-box">
    <div class="alarm-kicker">🔔 New order</div>
    <h2 id="alarmTitle">New order</h2>
    <div class="alarm-items" id="alarmBody"></div>
    <button type="button" class="alarm-arm" id="alarmArm" hidden>🔊 Tap to arm sound</button>
    <button type="button" class="alarm-ack" id="alarmAck">Acknowledge</button>
    <p class="alarm-foot">The alarm works while this dashboard is open and awake. Browsers cannot switch on the camera torch — sound, vibration and screen flash are the on-device alert.</p>
  </div>
</div>

<footer>Raman Restaurant · Staff interface</footer>

<script>
/* ================= Helpers ================= */
function esc(s){ return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

/* Same status mapping as the PHP side */
function statusOf(s){
  s = String(s || '').toLowerCase().trim();
  if (s === 'pending') return { label:'Pending', badge:'badge-pending', state:'pending' };
  if (s === 'serving') return { label:'Serving', badge:'badge-serving', state:'serving' };
  if (!s)              return { label:'New',     badge:'badge-new',     state:'new' };
  return { label: s.charAt(0).toUpperCase() + s.slice(1), badge:'badge-new', state:'new' };
}

/* Same "(2x)" parsing as the PHP side -> "to deliver" list */
function itemsHtml(items){
  const out = [];
  let count = 0;
  String(items || '').split(',').forEach(part => {
    part = part.trim();
    if (!part) return;
    let name = part, qty = 0;
    const m = part.match(/^(.*?)\((\d+)x\)$/u);
    if (m) { name = m[1].trim(); qty = Math.max(1, parseInt(m[2], 10)); }
    count++;
    out.push('<div class="item-row">' +
               '<span class="item-name">' + esc(name) + '</span>' +
               (qty > 1 ? '<span class="item-qty">×' + qty + '</span>' : '') +
             '</div>');
  });
  return count ? out.join('') : '<div class="item-none">No items recorded</div>';
}

/* ================= Card DOM ================= */
const grid = document.getElementById('orderGrid');

function buildCard(row){
  const st = statusOf(row.status);
  const el = document.createElement('div');
  el.className = 'order-card state-' + st.state + ' entering';
  el.dataset.key = String(row.key);
  el.innerHTML =
    '<div class="oc-head">' +
      '<div class="oc-ident">' +
        '<div class="oc-table">Table <b>' + esc(row.table) + '</b></div>' +
      '</div>' +
      '<span class="badge ' + st.badge + '"><span class="bdot"></span>' + esc(st.label) + '</span>' +
    '</div>' +
    '<div class="items">' + itemsHtml(row.items) + '</div>' +
    '<form method="POST" class="card-actions">' +
      '<input type="hidden" name="ID" value="' + row.id + '">' +
      '<button type="submit" name="serve" class="btn">Serve</button>' +
    '</form>';
  el.addEventListener('animationend', () => el.classList.remove('entering'), { once:true });
  return el;
}

/* Update an existing card in place - no re-animation */
function paintCard(el, row){
  const st = statusOf(row.status);
  el.dataset.key = String(row.key);
  el.classList.remove('state-new', 'state-pending', 'state-serving');
  el.classList.add('state-' + st.state);
  el.querySelector('.oc-table b').textContent = row.table;
  const badge = el.querySelector('.badge');
  badge.className = 'badge ' + st.badge;
  badge.textContent = '';
  const dot = document.createElement('span'); dot.className = 'bdot';
  badge.append(dot, document.createTextNode(st.label));
  el.querySelector('.items').innerHTML = itemsHtml(row.items);
  const f = el.querySelector('input[name=ID]'); if (f) f.value = row.id;
}

/* ================= The anti-flash diff =================
   Only NEW cards animate. Changed cards update in place.
   Served orders fade out. Order is mirrored from the data. */
function reconcile(rows){
  const pools = new Map();
  grid.querySelectorAll('.order-card').forEach(el => {
    if (el.classList.contains('leaving')) return;
    const k = el.dataset.key || el.dataset.id || '';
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
      paintCard(el, row);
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
const stTotal  = document.getElementById('stTotal');
const stTables = document.getElementById('stTables');
const stItems  = document.getElementById('stItems');

function popNum(el, value){
  if (!el || el.textContent === String(value)) return;
  el.textContent = value;
  el.classList.remove('pop');
  void el.offsetWidth;
  el.classList.add('pop');
}
function setStats(s){
  popNum(stTotal, s.total);
  popNum(stTables, s.tables);
  popNum(stItems, s.items);
  const sc = document.getElementById('sideCount');
  if (sc) sc.textContent = s.total;
}

/* ================= On-device order alarm (Option A) =================
   Scope: the buzzer/flash works while this dashboard is open and awake.
   Browsers cannot wake a locked phone or fire the camera torch, so sound
   + vibration + a flashing screen is the accepted on-device alert.
   The 5s poll/reconcile stays untouched: this code only reads its rows. */
const ALARM_STORE = 'waiterAlarmEnabled';
const ALARM_VIBE  = [600, 180, 600, 180, 900, 300];
const ALARM_ARM_TEXT = '🔊 Tap to arm sound';
const pageTitle   = document.title;

const alarmBtn     = document.getElementById('alarmBtn');
const alarmBtnText = document.getElementById('alarmBtnText');
const alarmTestBtn = document.getElementById('alarmTestBtn');
const alarmOverlay = document.getElementById('alarmOverlay');
const alarmTitle   = document.getElementById('alarmTitle');
const alarmBody    = document.getElementById('alarmBody');
const alarmArm     = document.getElementById('alarmArm');
const alarmAck     = document.getElementById('alarmAck');

let alarmEnabled = false;
try { alarmEnabled = localStorage.getItem(ALARM_STORE) === '1'; } catch (e) {}
let audioCtx = null, siren = null, sirenTimer = null;
let vibrateTimer = null, titleTimer = null, titleOn = false;
let reringTimer = null, testStopTimer = null, wakeLock = null;
let alarmRows = [], lastFocus = null;
const knownKeys = new Set();     /* order keys already seen */
let alarmSeeded = false;         /* true after the first successful poll */

function getAudioCtx(){
  const Ctx = window.AudioContext || window.webkitAudioContext;
  if (!Ctx) return null;
  if (!audioCtx) audioCtx = new Ctx();
  return audioCtx;
}

async function unlockAudio(){
  const ctx = getAudioCtx();
  if (!ctx) return false;
  if (ctx.state === 'suspended') {
    try { await ctx.resume(); } catch (e) {}
  }
  return ctx.state === 'running';
}

function updateAlarmButton(){
  const running = !!(alarmEnabled && audioCtx && audioCtx.state === 'running');
  alarmBtnText.textContent = running ? 'Alerts on' : (alarmEnabled ? 'Tap to re-arm' : 'Enable alerts');
  alarmBtn.classList.toggle('is-on', running);
  alarmBtn.classList.toggle('needs-arm', alarmEnabled && !running);
  alarmBtn.setAttribute('aria-pressed', running ? 'true' : 'false');
  alarmBtn.title = running
    ? 'Order alarm is armed'
    : (alarmEnabled ? 'Tap to re-arm the alarm sound' : 'Enable the on-device order alarm');
  if (alarmArm) {
    const showArm = alarmEnabled && !running && !alarmOverlay.hidden;
    alarmArm.hidden = !showArm;
    if (showArm) alarmArm.textContent = ALARM_ARM_TEXT;
  }
}

/* Loud looping two-tone siren (Web Audio oscillator + gain) */
function startSiren(){
  const ctx = getAudioCtx();
  if (!ctx || ctx.state !== 'running' || siren) return;
  const now  = ctx.currentTime;
  const gain = ctx.createGain();
  gain.gain.setValueAtTime(0.0001, now);
  gain.gain.exponentialRampToValueAtTime(0.22, now + 0.06);
  gain.connect(ctx.destination);

  const osc = ctx.createOscillator();
  osc.type = 'sawtooth';
  osc.frequency.setValueAtTime(880, now);
  osc.connect(gain);
  osc.start(now);

  siren = { ctx, osc, gain };
  let high = true;
  sirenTimer = setInterval(() => {
    if (!siren) return;
    high = !high;
    siren.osc.frequency.setValueAtTime(high ? 880 : 620, siren.ctx.currentTime);
  }, 420);
}

function stopSiren(){
  clearInterval(sirenTimer); sirenTimer = null;
  if (!siren) return;
  const s = siren; siren = null;
  try {
    const t = s.ctx.currentTime;
    s.gain.gain.cancelScheduledValues(t);
    s.gain.gain.setValueAtTime(Math.max(0.0001, s.gain.gain.value), t);
    s.gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.08);
    s.osc.stop(t + 0.1);
  } catch (e) { try { s.osc.stop(); } catch (e2) {} }
}

function startVibration(){
  if (!navigator.vibrate) return;
  navigator.vibrate(ALARM_VIBE);
  clearInterval(vibrateTimer);
  vibrateTimer = setInterval(() => { navigator.vibrate(ALARM_VIBE); }, 3000);
}

function stopVibration(){
  clearInterval(vibrateTimer); vibrateTimer = null;
  if (navigator.vibrate) navigator.vibrate(0);
}

function startTitleFlash(){
  clearInterval(titleTimer);
  titleOn = false;
  titleTimer = setInterval(() => {
    titleOn = !titleOn;
    document.title = titleOn ? '🔔 NEW ORDER' : pageTitle;
  }, 900);
}

function stopTitleFlash(){
  clearInterval(titleTimer); titleTimer = null;
  document.title = pageTitle;
}

/* Wake lock: keep the screen awake, re-acquire when the tab returns */
async function keepAwake(){
  if (!alarmEnabled || !('wakeLock' in navigator) || document.hidden) return;
  try {
    if (wakeLock && !wakeLock.released) return;
    wakeLock = await navigator.wakeLock.request('screen');
    wakeLock.addEventListener('release', () => { wakeLock = null; });
  } catch (e) {}
}

function renderAlarmOverlay(){
  const tables = [];
  alarmRows.forEach(r => {
    const t = String(r.table);
    if (!tables.includes(t)) tables.push(t);
  });
  alarmTitle.textContent = tables.length === 1 ? 'Table ' + tables[0] : 'Tables ' + tables.join(', ');
  alarmBody.innerHTML = alarmRows.map(r =>
    '<div class="alarm-order">' +
      '<div class="alarm-order-table">Table ' + esc(r.table) + '</div>' +
      '<div class="items">' + itemsHtml(r.items) + '</div>' +
    '</div>'
  ).join('');
}

function triggerOrderAlarm(rows){
  if (!alarmEnabled) return;
  const wasRinging = !alarmOverlay.hidden;

  rows.forEach(r => {
    const hit = alarmRows.find(x => x.key === r.key);
    if (hit) Object.assign(hit, r); else alarmRows.push(r);
  });
  renderAlarmOverlay();

  if (!wasRinging) lastFocus = document.activeElement;
  alarmOverlay.hidden = false;
  document.body.classList.add('alarm-open');

  /* A reload leaves the AudioContext suspended until a user gesture.
     Try anyway; the header (and overlay) shows "Tap to re-arm" if it stays locked. */
  if (audioCtx && audioCtx.state === 'suspended') {
    audioCtx.resume().then(() => {
      updateAlarmButton();
      if (!alarmOverlay.hidden) startSiren();
    }).catch(() => {});
  }
  startSiren();

  if (!wasRinging) {
    startVibration();
    startTitleFlash();
    clearInterval(reringTimer);
    reringTimer = setInterval(ringAgain, 60000);   /* re-ring every 60s */
    alarmAck.focus({ preventScroll:true });
  } else if (navigator.vibrate) {
    navigator.vibrate(ALARM_VIBE);                 /* new order: keep ringing */
  }

  keepAwake();
  updateAlarmButton();
}

function ringAgain(){
  if (alarmOverlay.hidden) return;
  stopSiren();
  startSiren();
  if (navigator.vibrate) navigator.vibrate(ALARM_VIBE);
  if (!titleTimer) startTitleFlash();
}

function acknowledgeAlarm(){
  stopSiren();
  stopVibration();
  stopTitleFlash();
  clearInterval(reringTimer); reringTimer = null;
  alarmRows = [];
  alarmBody.innerHTML = '';
  alarmOverlay.hidden = true;
  document.body.classList.remove('alarm-open');
  if (lastFocus && document.contains(lastFocus) && typeof lastFocus.focus === 'function') {
    try { lastFocus.focus({ preventScroll:true }); } catch (e) {}
  }
  lastFocus = null;
}

function playConfirmTone(){
  const ctx = getAudioCtx();
  if (!ctx || ctx.state !== 'running') return;
  const t0 = ctx.currentTime;
  [660, 990].forEach((freq, i) => {
    const osc = ctx.createOscillator(), g = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    const t = t0 + i * 0.14;
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(0.2, t + 0.02);
    g.gain.exponentialRampToValueAtTime(0.0001, t + 0.12);
    osc.connect(g); g.connect(ctx.destination);
    osc.start(t); osc.stop(t + 0.14);
  });
}

async function armAlerts(feedback){
  const ok = await unlockAudio();
  if (!ok) {
    if (feedback) showDishToast('Sound is blocked by the browser — tap "Enable alerts" again');
    updateAlarmButton();
    return false;
  }
  alarmEnabled = true;
  try { localStorage.setItem(ALARM_STORE, '1'); } catch (e) {}
  updateAlarmButton();
  keepAwake();
  if (!alarmOverlay.hidden) { startSiren(); startVibration(); }
  if (feedback) showDishToast('Alerts on — keep this dashboard open');
  return true;
}

alarmBtn.addEventListener('click', async () => {
  if (alarmEnabled && audioCtx && audioCtx.state === 'running') {
    showDishToast('Alerts are on — new orders will ring');
    return;
  }
  if (await armAlerts(true)) playConfirmTone();
});

alarmTestBtn.addEventListener('click', async () => {
  if (!(alarmEnabled && audioCtx && audioCtx.state === 'running')) {
    if (!await armAlerts(false)) {
      showDishToast('Sound is blocked — tap "Enable alerts" first');
      return;
    }
  }
  if (!alarmOverlay.hidden) return;              /* a real alarm is ringing */
  startSiren();
  clearTimeout(testStopTimer);
  testStopTimer = setTimeout(() => { if (alarmOverlay.hidden) stopSiren(); }, 1600);
  if (navigator.vibrate) navigator.vibrate([350, 120, 350]);
  showDishToast('Test alarm — sound + vibration');
});

alarmAck.addEventListener('click', acknowledgeAlarm);
alarmArm.addEventListener('click', async () => {
  if (!await armAlerts(false)) {
    alarmArm.textContent = 'Sound blocked — tap again';
    return;
  }
  if (alarmOverlay.hidden) return;
  startSiren();
  startVibration();
  if (!titleTimer) startTitleFlash();
  updateAlarmButton();
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && !alarmOverlay.hidden) {
    e.preventDefault();
    acknowledgeAlarm();
  }
});
document.addEventListener('visibilitychange', () => {
  if (!document.hidden && alarmEnabled) keepAwake();   /* re-acquire wake lock */
});

/* Persisted state: after reload the sound needs one gesture to re-arm */
if (alarmEnabled) { try { getAudioCtx(); } catch (e) {} }
if (audioCtx) audioCtx.addEventListener('statechange', updateAlarmButton);
updateAlarmButton();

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
    const res  = await fetch(location.pathname + '?ajax=view', { cache:'no-store' });
    const data = await res.json();
    if (data.ok) {
      /* Alarm: compare against order keys seen on earlier polls.
         The first successful poll only seeds the Set - it never rings. */
      const incoming = [];
      data.rows.forEach(row => {
        const key = String(row.key);
        if (alarmSeeded && !knownKeys.has(key)) incoming.push(row);
        knownKeys.add(key);
      });
      if (!alarmSeeded) alarmSeeded = true;

      reconcile(data.rows);
      setStats(data.stats);
      pill.classList.remove('offline');
      lastSync = Date.now();
      refreshNote();

      if (incoming.length) triggerOrderAlarm(incoming);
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
poll();                                                       /* seed known order keys */

/* ================= Confirm before serving =================
   Delegated on document so it still works after DOM updates. */
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (form.dataset.busy) { e.preventDefault(); return; }      /* double-click guard */

  let action = e.submitter ? e.submitter.name : '';
  if (!action) { const b = form.querySelector('button[type=submit][name]'); if (b) action = b.name; }

  if (action === 'serve') {
    if (!window.confirm('Mark this order as SERVED?\nIt will be cleared from the live list.')) {
      e.preventDefault(); return;
    }
  }
  form.dataset.busy = '1';
  setTimeout(() => { delete form.dataset.busy; }, 4000);
});

/* ================= Menu availability =================
   Separate from the order poll: tapping a dish updates just that
   chip, so the live-order diff is never disturbed. */
const availStrip = document.getElementById('availStrip');
const availCount = document.getElementById('availCount');
const dishToast  = document.getElementById('dishToast');
let dishToastTimer = null;

function updateAvailCount(){
  if (!availStrip || !availCount) return;
  const n = availStrip.querySelectorAll('.dish-chip.unavailable').length;
  availCount.textContent = n;
  availCount.classList.toggle('warn', n > 0);
}

function showDishToast(message){
  if (!dishToast) return;
  dishToast.textContent = message;
  dishToast.classList.add('show');
  clearTimeout(dishToastTimer);
  dishToastTimer = setTimeout(() => dishToast.classList.remove('show'), 2600);
}

if (availStrip) {
  availStrip.addEventListener('click', async (e) => {
    const chip = e.target.closest('.dish-chip');
    if (!chip || chip.getAttribute('aria-busy') === 'true') return;

    const name = chip.dataset.name || '';
    if (!name) return;

    // Currently unavailable -> make available (1); otherwise mark sold out (0)
    const makeAvailable = chip.classList.contains('unavailable') ? '1' : '0';
    chip.setAttribute('aria-busy', 'true');

    try {
      const body = new URLSearchParams();
      body.append('name', name);
      body.append('available', makeAvailable);

      const res  = await fetch('/api/availability.php', {
        method: 'POST',
        body,
        headers: { 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Update failed');

      chip.classList.toggle('unavailable', !data.available);
      chip.setAttribute('aria-pressed', data.available ? 'false' : 'true');
      chip.title = data.available
        ? 'Available — tap to mark sold out'
        : 'Sold out — tap to make available';
      showDishToast(data.available ? name + ' is available again' : name + ' marked as sold out');
      updateAvailCount();
    } catch (err) {
      showDishToast('Could not update ' + name + ' — please try again');
    } finally {
      chip.removeAttribute('aria-busy');
    }
  });
}
updateAvailCount();

/* ================= Sidebar (mobile) ================= */
const hamburger = document.getElementById('hamburger');
const sidebar   = document.getElementById('sidebar');
const overlay   = document.getElementById('overlay');

function setMenu(open){
  sidebar.classList.toggle('active', open);
  overlay.classList.toggle('show', open);
  hamburger.classList.toggle('open', open);
  hamburger.setAttribute('aria-expanded', open ? 'true' : 'false');
  hamburger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
  document.body.classList.toggle('menu-open', open);   /* lock page scroll */
}
hamburger.addEventListener('click', () => setMenu(!sidebar.classList.contains('active')));
overlay.addEventListener('click', () => setMenu(false));

// Every sidebar link closes the mobile drawer (smooth, no stale backdrop)
document.querySelectorAll('.sidebar nav a').forEach(link => {
  link.addEventListener('click', () => {
    if (window.innerWidth <= 768) setMenu(false);
  });
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') setMenu(false);
});
window.addEventListener('resize', () => {
  if (window.innerWidth > 768) setMenu(false);
});
</script>

</body>
</html>
