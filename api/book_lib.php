<?php
/* ============================================================
   BOOK STORAGE - paid transactions
   ------------------------------------------------------------
   Shared by:
     - api/history.php  (Paid button on a served order)
     - api/book.php     (the Book page)

   The "book" table is created automatically the first time it
   is needed, so there is no manual database work after deploy.
   ============================================================ */
require_once __DIR__ . '/menu.php';

function book_ensure_table($con) {
    static $done = false;
    if ($done) { return true; }

    // Fast path: the table already exists (the common case).
    if (@$con->query("SELECT 1 FROM book LIMIT 1")) {
        $done = true;
        return true;
    }

    $ok = $con->query("CREATE TABLE IF NOT EXISTS book (
                           ID INT AUTO_INCREMENT PRIMARY KEY,
                           SourceID INT NULL,
                           `Table` VARCHAR(20) NOT NULL DEFAULT '',
                           Items TEXT,
                           Details TEXT,
                           ItemCount INT NOT NULL DEFAULT 0,
                           Total INT NOT NULL DEFAULT 0,
                           PaidAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                           UNIQUE KEY uniq_source (SourceID)
                       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($ok) { $done = true; }
    return (bool)$ok;
}

/* History IDs that are already recorded in the Book. */
function book_paid_ids($con) {
    $ids = array();
    if (!book_ensure_table($con)) { return $ids; }

    $res = $con->query("SELECT SourceID FROM book WHERE SourceID IS NOT NULL");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[(int)$row['SourceID']] = true;
        }
        $res->free();
    }
    return $ids;
}

/* ---------- date ranges ----------
   today = from midnight today
   week  = from Sunday (start of the week in Nepal)
   month = from the 1st of this month
   all   = no filter */
function book_clean_range($range) {
    if (!is_string($range)) { return 'all'; }
    $range = strtolower(trim($range));
    return in_array($range, array('today', 'week', 'month'), true) ? $range : 'all';
}

/* Nepal's week starts on Sunday (date('w') = 0). */
function book_week_start_ts() {
    return strtotime('today') - ((int)date('w') * 86400);
}

function book_range_start($range) {
    $range = book_clean_range($range);
    if ($range === 'today') { return date('Y-m-d 00:00:00'); }
    if ($range === 'week')  { return date('Y-m-d 00:00:00', book_week_start_ts()); }
    if ($range === 'month') { return date('Y-m-01 00:00:00'); }
    return '';
}

function book_range_info($range) {
    $range = book_clean_range($range);

    if ($range === 'today') {
        return array('key' => 'today', 'label' => 'Today', 'hint' => date('D, d M Y'));
    }

    if ($range === 'week') {
        $start_ts = book_week_start_ts();
        $hint = (date('Y-m-d', $start_ts) === date('Y-m-d'))
              ? date('D, d M Y')
              : date('d M', $start_ts) . ' – ' . date('d M Y');
        return array('key' => 'week', 'label' => 'This week', 'hint' => $hint);
    }

    if ($range === 'month') {
        return array('key' => 'month', 'label' => 'This month', 'hint' => date('F Y'));
    }

    return array('key' => 'all', 'label' => 'All time', 'hint' => 'Every paid transaction');
}

/* Summary used by the Book page and sidebar badges. */
function book_stats($con) {
    $empty = array('count' => 0, 'revenue' => 0, 'items' => 0);
    if (!book_ensure_table($con)) { return $empty; }

    $res = $con->query("SELECT COUNT(*) AS cnt,
                               COALESCE(SUM(Total), 0) AS revenue,
                               COALESCE(SUM(ItemCount), 0) AS items
                        FROM book");
    if (!$res) { return $empty; }

    $row = $res->fetch_assoc();
    $res->free();

    return array(
        'count'   => (int)($row['cnt'] ?? 0),
        'revenue' => (int)($row['revenue'] ?? 0),
        'items'   => (int)($row['items'] ?? 0),
    );
}

/* Paid transactions for one range, newest first. */
function book_load($con, $range = 'all') {
    $rows        = array();
    $stats       = array('count' => 0, 'revenue' => 0, 'items' => 0);
    $range       = book_clean_range($range);
    $total_count = 0;

    if (!book_ensure_table($con)) {
        return array('ok' => false, 'range' => $range, 'stats' => $stats, 'total_count' => 0, 'rows' => $rows);
    }

    // All-time count for the sidebar badge (independent of the filter).
    $count_res = $con->query("SELECT COUNT(*) AS c FROM book");
    if ($count_res) {
        $count_row   = $count_res->fetch_assoc();
        $total_count = (int)($count_row['c'] ?? 0);
        $count_res->free();
    }

    $where = '';
    $start = book_range_start($range);
    if ($start !== '') {
        $where = " WHERE PaidAt >= '" . $con->real_escape_string($start) . "'";
    }

    $res = $con->query("SELECT * FROM book" . $where . " ORDER BY PaidAt DESC, ID DESC");
    if (!$res) {
        return array('ok' => false, 'range' => $range, 'stats' => $stats, 'total_count' => $total_count, 'rows' => $rows);
    }

    while ($r = $res->fetch_assoc()) {
        $lines = array();
        if (!empty($r['Details'])) {
            $decoded = json_decode((string)$r['Details'], true);
            if (is_array($decoded)) { $lines = $decoded; }
        }
        if (!$lines) {
            $b     = order_breakdown((string)($r['Items'] ?? ''));
            $lines = $b['lines'];
        }

        $ts    = strtotime((string)$r['PaidAt']);
        $total = (int)$r['Total'];
        $count = (int)$r['ItemCount'];

        $rows[] = array(
            'key'       => 'id' . (int)$r['ID'],
            'id'        => (int)$r['ID'],
            'table'     => (string)$r['Table'],
            'items'     => (string)($r['Items'] ?? ''),
            'lines'     => $lines,
            'count'     => $count,
            'total'     => $total,
            'paid_at'   => (string)$r['PaidAt'],
            'paid_date' => $ts ? date('d M Y', $ts) : '',
            'paid_time' => $ts ? date('h:i A', $ts) : '',
        );

        $stats['count']   += 1;
        $stats['revenue'] += $total;
        $stats['items']   += $count;
    }
    $res->free();

    return array(
        'ok'          => true,
        'range'       => $range,
        'stats'       => $stats,
        'total_count' => $total_count,
        'rows'        => $rows,
    );
}

/* Remove every paid transaction (History stays untouched). */
function book_clear($con) {
    if (!book_ensure_table($con)) { return false; }
    return (bool)$con->query("DELETE FROM book");
}

/* Record one served History order as a paid transaction.
   Returns array(ok, duplicate?, total?, count?, table?, error?) */
function book_record_payment($con, $history_id) {
    $history_id = (int)$history_id;
    if ($history_id <= 0) {
        return array('ok' => false, 'error' => 'invalid');
    }
    if (!book_ensure_table($con)) {
        return array('ok' => false, 'error' => 'table');
    }

    // Already paid? (the unique SourceID key also covers a race)
    $stmt = $con->prepare("SELECT ID FROM book WHERE SourceID = ? LIMIT 1");
    if (!$stmt) {
        return array('ok' => false, 'error' => 'prepare');
    }
    $stmt->bind_param('i', $history_id);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();

    if ($exists) {
        return array('ok' => false, 'duplicate' => true, 'error' => 'duplicate');
    }

    // Read the served order from History.
    $stmt = $con->prepare("SELECT `Table`, `Items` FROM history WHERE ID = ? LIMIT 1");
    if (!$stmt) {
        return array('ok' => false, 'error' => 'prepare');
    }
    $stmt->bind_param('i', $history_id);
    $stmt->execute();
    $stmt->bind_result($table, $items);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        return array('ok' => false, 'error' => 'missing');
    }

    $breakdown = order_breakdown((string)$items);
    $details   = json_encode($breakdown['lines'], JSON_UNESCAPED_UNICODE);
    if ($details === false) { $details = '[]'; }
    $paid_at   = date('Y-m-d H:i:s');

    $stmt = $con->prepare("INSERT INTO book
                             (SourceID, `Table`, Items, Details, ItemCount, Total, PaidAt)
                           VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return array('ok' => false, 'error' => 'prepare');
    }

    $count = (int)$breakdown['count'];
    $total = (int)$breakdown['total'];
    $stmt->bind_param('isssiis', $history_id, $table, $items, $details, $count, $total, $paid_at);
    $ok    = $stmt->execute();
    $errno = (int)$stmt->errno;
    $stmt->close();

    if (!$ok) {
        if ($errno === 1062) {
            return array('ok' => false, 'duplicate' => true, 'error' => 'duplicate');
        }
        return array('ok' => false, 'error' => 'insert');
    }

    return array(
        'ok'    => true,
        'table' => (string)$table,
        'count' => $count,
        'total' => $total,
    );
}
