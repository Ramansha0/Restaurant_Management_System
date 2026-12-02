<?php
/* ============================================================
   SHARED MENU CATALOG
   ------------------------------------------------------------
   One place for every dish on costumer.html:
     - "img"   = the exact photo URL used on the menu page
     - "emoji" = fallback used when a dish has no photo (or the
                 photo fails to load)
   The waiter dashboard and the availability endpoint both use
   this list, so adding a dish here is enough for the sold-out
   controls. Remember to also add its price in menu_prices()
   below, so the customer bill and the waiter's Book match.
   ============================================================ */

function menu_catalog() {
    return array(
        // Suggested items
        'Margherita Pizza'   => array(
            'img'   => 'https://images.unsplash.com/photo-1600891964599-f61ba0e24092?auto=format&fit=crop&w=800&q=80',
            'emoji' => '🍕',
        ),
        'Cheese Burger'      => array(
            'img'   => 'https://www.sargento.com/assets/Uploads/Recipe/Image/cheddarbaconcheeseburger__FillWzgwMCw4MDBd.jpg',
            'emoji' => '🍔',
        ),
        'Butter Chicken'     => array(
            'img'   => 'https://nickskitchen.com/wp-content/uploads/2025/08/NK_Butter-Ckn_1-500x500.jpg',
            'emoji' => '🍛',
        ),
        'Newari Khaja Set'   => array(
            'img'   => '', // the menu uses a very large base64 photo; keep the emoji instead
            'emoji' => '🍛',
        ),

        // Popular menu
        'Caesar Salad'       => array(
            'img'   => 'https://static01.nyt.com/images/2024/09/10/multimedia/JG-Parmesan-Crusted-Salmon-Caesar-Saladrex-kjpb/JG-Parmesan-Crusted-Salmon-Caesar-Saladrex-kjpb-mediumSquareAt3X.jpg',
            'emoji' => '🥗',
        ),
        'Chocolate Cake'     => array(
            'img'   => 'https://www.allrecipes.com/thmb/zb8muWE6CQ5XjclY_LQ2i-QwxN0=/1500x0/filters:no_upscale():max_bytes(150000):strip_icc()/17981-one-bowl-chocolate-cake-iii-DDMFS-beauty-4x3-d2e182087e4b42a3a281a0a355ea60d1.jpg',
            'emoji' => '🍫',
        ),
        'Ice Cream Sundae'   => array(
            'img'   => 'https://ticktocktea.com/cdn/shop/articles/Ice-Cream-Sundae-800x800px-min.jpg?v=1657010846',
            'emoji' => '🍨',
        ),
        'French Fries'       => array(
            'img'   => 'https://www.inspiredtaste.net/wp-content/uploads/2022/10/Baked-French-Fries-Recipe-1200.jpg',
            'emoji' => '🍟',
        ),
        'Chicken Tacos'      => array(
            'img'   => 'https://www.modernhoney.com/wp-content/uploads/2023/01/Chipotle-Chicken-Tacos-2-crop-scaled.jpg',
            'emoji' => '🌮',
        ),
        'Sushi Platter'      => array(
            'img'   => 'https://media.istockphoto.com/id/1224916255/photo/sushi-maki-with-salmon-shrimp-cucumber.jpg?s=612x612&w=0&k=20&c=qIu0V_qKpP1R2xWMxID0tRGPDhOivHQ9CJFiZLcXpI8=',
            'emoji' => '🍣',
        ),
        'Grilled Steak'      => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTQcoXWLIiYs_u54dOx8J_1DpCZNKBKcQJe0A&s',
            'emoji' => '🥩',
        ),
        'Pepperoni Pizza'    => array(
            'img'   => 'https://www.shutterstock.com/image-photo/delicious-peperoni-pizza-photo-top-260nw-2517655615.jpg',
            'emoji' => '🍕',
        ),
        'Alfredo Pasta'      => array(
            'img'   => 'https://www.licious.in/blog/wp-content/uploads/2020/12/Penne-Alfredo.jpg',
            'emoji' => '🍝',
        ),

        // Nepali specials
        'Steamed Veg Momo'   => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTfTchu5UE66R9Gb9RoEiM-13iOyGBvaaZ3mbcyuTTzfw&s=10',
            'emoji' => '🥟',
        ),
        'Jhol Momo'          => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/a/a1/Momo_nepal.jpg',
            'emoji' => '🥟',
        ),
        'Fried Momo'         => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQ6yM99me_ACwU3h83grOOMCQPCclVPg1iDH0M8dnrWJA&s',
            'emoji' => '🥟',
        ),
        'Chicken Sekuwa'     => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/thumb/6/67/Sekuwa.jpg/1280px-Sekuwa.jpg',
            'emoji' => '🍢',
        ),
        'Dal Bhat Tarkari'   => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRvnd-AGEnINN7C-uTWYPixpYNcYskfH0LLE4oB2Cu3YA&s=10',
            'emoji' => '🍛',
        ),
        'Chicken Thali'      => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSiO-2nwEN5xKFQnSclAgneWiuY6q1IEDDGf0R5zAoo2A&s=10',
            'emoji' => '🍛',
        ),
        'Mutton Thali'       => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRlPSbXDfWQXhazhuTN-_8qy4n4GpJrhG2pA7QldRdoTQ&s=10',
            'emoji' => '🍛',
        ),
        'Chatamari'          => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/e/e9/Meat_Chatamari.jpg',
            'emoji' => '🫓',
        ),
        'Sel Roti'           => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/c/c0/Sel_Roti.jpg',
            'emoji' => '🍩',
        ),
        'Nepali Chowmein'    => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/a6/Homemade_Chow_mein_with_shrimps_and_meat_with_a_choy_and_Choung.jpg/1280px-Homemade_Chow_mein_with_shrimps_and_meat_with_a_choy_and_Choung.jpg',
            'emoji' => '🍝',
        ),
        'Aloo Tama'          => array(
            'img'   => '', // no photo on the menu; emoji fallback
            'emoji' => '🥘',
        ),
        'Gundruk ko Jhol'    => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/thumb/5/5f/Gundruk_NP.jpg/1280px-Gundruk_NP.jpg',
            'emoji' => '🥣',
        ),

        // Indian favorites
        'Veg Samosa'         => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSKpdZg1nSbLf5RlGngVDuAYLLep--_hQt1it_LlqoCfA&s=10',
            'emoji' => '🥟',
        ),
        'Palak Paneer'       => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRT_MPPoND1Tu3stx2h4m2Ms5fjh56wKTOr1O9jbHaG0w&s=10',
            'emoji' => '🥬',
        ),
        'Chole Bhature'      => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/thumb/9/9e/Chole_Bhature_from_Nagpur.JPG/1280px-Chole_Bhature_from_Nagpur.JPG',
            'emoji' => '🫓',
        ),
        'Masala Dosa'        => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/thumb/b/ba/Masala_Dosa_2023.jpg/1280px-Masala_Dosa_2023.jpg',
            'emoji' => '🌯',
        ),
        'Pav Bhaji'          => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRmRJBxnITiWW6TDH33tGDU_g2Hpo1-WdilumflReBrgw&s=10',
            'emoji' => '🍛',
        ),
        'Tandoori Chicken'   => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/e/e1/Chickentandoori.jpg',
            'emoji' => '🍗',
        ),
        'Butter Naan'        => array(
            'img'   => 'https://upload.wikimedia.org/wikipedia/commons/4/4e/Annapurna_Naan.jpg',
            'emoji' => '🫓',
        ),
        'Aloo Paratha'       => array(
            'img'   => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcS8HiGab6pzo_DwH-6KvrPZCKO8mIFzy2vaNtxYdnt4-A&s=10',
            'emoji' => '🫓',
        ),
    );
}

/* ---------- dish prices (Rs.) ----------
   The customer bill and the waiter's Book both read from here,
   so a paid transaction always uses the same prices as the menu. */
function menu_prices() {
    return array(
        // Suggested items
        'Margherita Pizza'   => 950,
        'Cheese Burger'      => 850,
        'Butter Chicken'     => 950,
        'Newari Khaja Set'   => 750,
        // Popular menu
        'Caesar Salad'       => 780,
        'Chocolate Cake'     => 550,
        'Ice Cream Sundae'   => 450,
        'French Fries'       => 300,
        'Chicken Tacos'      => 720,
        'Sushi Platter'      => 2200,
        'Grilled Steak'      => 2600,
        'Pepperoni Pizza'    => 1150,
        'Alfredo Pasta'      => 1050,
        // Nepali specials
        'Steamed Veg Momo'   => 250,
        'Jhol Momo'          => 350,
        'Fried Momo'         => 320,
        'Chicken Sekuwa'     => 650,
        'Dal Bhat Tarkari'   => 450,
        'Chicken Thali'      => 620,
        'Mutton Thali'       => 850,
        'Chatamari'          => 400,
        'Sel Roti'           => 120,
        'Nepali Chowmein'    => 320,
        'Aloo Tama'          => 350,
        'Gundruk ko Jhol'    => 250,
        // Indian favorites
        'Veg Samosa'         => 160,
        'Palak Paneer'       => 750,
        'Chole Bhature'      => 580,
        'Masala Dosa'        => 420,
        'Pav Bhaji'          => 550,
        'Tandoori Chicken'   => 950,
        'Butter Naan'        => 150,
        'Aloo Paratha'       => 220,
    );
}

/* Lowercase name -> price map, so lookups are not case-sensitive. */
function menu_price_lookup() {
    static $lookup = null;
    if ($lookup !== null) { return $lookup; }

    $lookup = array();
    foreach (menu_prices() as $name => $price) {
        $lookup[strtolower(trim($name))] = (int)$price;
    }
    return $lookup;
}

/* Turn "Butter Chicken(2x), French Fries(1x)" into priced lines.
   Used by History (total + Paid button) and Book (transaction bill). */
function order_breakdown($items_text) {
    $lookup  = menu_price_lookup();
    $lines   = array();
    $total   = 0;
    $count   = 0;
    $unknown = false;

    foreach (explode(',', (string)$items_text) as $part) {
        $part = trim($part);
        if ($part === '') { continue; }

        $name = $part;
        $qty  = 1;
        if (preg_match('/^(.*?)\((\d+)x\)$/u', $part, $m)) {
            $name = trim($m[1]);
            $qty  = max(1, (int)$m[2]);
        }

        $unit       = null;
        $line_total = null;
        $key        = strtolower($name);
        if (isset($lookup[$key])) {
            $unit       = $lookup[$key];
            $line_total = $unit * $qty;
            $total     += $line_total;
        } else {
            $unknown = true;
        }

        $count += $qty;
        $lines[] = array(
            'name'  => $name,
            'qty'   => $qty,
            'unit'  => $unit,
            'price' => $line_total,
        );
    }

    return array(
        'lines'   => $lines,
        'total'   => $total,
        'count'   => $count,
        'unknown' => $unknown,
    );
}

/* ---------- sold-out storage ----------
   The table is created automatically the first time it is needed,
   so there is no manual database work after deploying. */
function menu_ensure_table($con) {
    static $done = false;
    if ($done) { return true; }

    $ok = $con->query("CREATE TABLE IF NOT EXISTS menu_unavailable (
                           Name VARCHAR(100) NOT NULL PRIMARY KEY
                       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if ($ok) { $done = true; }
    return (bool)$ok;
}

/* Returns an array of dish names, or null when the table cannot be read. */
function menu_unavailable_names($con) {
    // Fast path: the table already exists (the common case).
    $res = $con->query("SELECT Name FROM menu_unavailable ORDER BY Name ASC");

    // First run ever: create it automatically, then retry the read.
    if (!$res) {
        if (!menu_ensure_table($con)) { return null; }
        $res = $con->query("SELECT Name FROM menu_unavailable ORDER BY Name ASC");
        if (!$res) { return null; }
    }

    $names = array();
    while ($row = $res->fetch_assoc()) {
        $names[] = (string)$row['Name'];
    }
    $res->free();

    return $names;
}
