<?php
require 'config.php';
requireLogin();

$user  = currentUser();
$error = '';

$action = $_POST['action'] ?? '';

/* ── Create Order ─────────────────────────────────── */
if ($action === 'create') {
    $table_id     = (int)($_POST['table_id']     ?? 0);
    $customer_name = trim($_POST['customer_name'] ?? '');

    $db->begin_transaction();
    try {
        if ($customer_name === '') throw new Exception('Customer name is required.');
        if ($table_id <= 0)        throw new Exception('Please select a table.');

        $stmt = $db->prepare("INSERT INTO orders (table_id, customer_name) VALUES (?,?)");
        $stmt->bind_param('is', $table_id, $customer_name);
        $stmt->execute();
        $order_id = (int)$db->insert_id;

        $stmtPrice = $db->prepare("SELECT price FROM menu WHERE id=?");
        $stmtItem  = $db->prepare("INSERT INTO order_items (order_id, menu_id, quantity, price) VALUES (?,?,?,?)");
        $hasItem   = false;

        foreach (($_POST['menu_id'] ?? []) as $i => $menu_id) {
            $menu_id = (int)$menu_id;
            $qty     = (int)(($_POST['qty'][$i] ?? 0));
            if ($menu_id <= 0 || $qty <= 0) continue;

            $stmtPrice->bind_param('i', $menu_id);
            $stmtPrice->execute();
            $row = $stmtPrice->get_result()->fetch_assoc();
            if (!$row) continue;

            $price = (float)$row['price'];
            $stmtItem->bind_param('iiid', $order_id, $menu_id, $qty, $price);
            $stmtItem->execute();
            $hasItem = true;
        }

        if (!$hasItem) throw new Exception('Add at least one menu item.');

        $stmt = $db->prepare("UPDATE tables_list SET status='occupied' WHERE id=?");
        $stmt->bind_param('i', $table_id);
        $stmt->execute();

        $db->commit();
    } catch (Exception $e) {
        $db->rollback();
        $error = $e->getMessage();
    }
}

/* ── Update Status ────────────────────────────────── */
if ($action === 'status') {
    $id     = (int)($_POST['id']     ?? 0);
    $status = trim($_POST['status'] ?? '');
    if ($status === 'paid') {
        $error = "Use the Pay button to mark as paid.";
    } else {
        $stmt = $db->prepare("UPDATE orders SET status=? WHERE id=?");
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
    }
}

/* ── Process Payment ──────────────────────────────── */
if ($action === 'pay') {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $method   = trim($_POST['method']   ?? 'cash');
    $paid_raw = (float)($_POST['paid']  ?? 0);

    $db->begin_transaction();
    try {
        $stmt = $db->prepare("SELECT status, table_id FROM orders WHERE id=?");
        $stmt->bind_param('i', $order_id);
        $stmt->execute();
        $ord = $stmt->get_result()->fetch_assoc();

        if (!$ord)                         throw new Exception('Order not found.');
        if ($ord['status'] !== 'served')   throw new Exception('Order must be "served" before payment.');

        $chk = $db->prepare("SELECT id FROM payments WHERE order_id=?");
        $chk->bind_param('i', $order_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) throw new Exception('Already paid.');

        $stmt = $db->prepare("SELECT COALESCE(SUM(quantity*price),0) AS total FROM order_items WHERE order_id=?");
        $stmt->bind_param('i', $order_id);
        $stmt->execute();
        $total = (float)$stmt->get_result()->fetch_assoc()['total'];

        if ($method === 'cash') {
            if ($paid_raw < $total) throw new Exception('Cash amount is less than total.');
            $paid = $paid_raw;
        } else {
            $paid = $total;
        }

        $stmt = $db->prepare("INSERT INTO payments (order_id, method, paid) VALUES (?,?,?)");
        $stmt->bind_param('isd', $order_id, $method, $paid);
        $stmt->execute();

        $stmt = $db->prepare("UPDATE orders SET status='paid' WHERE id=?");
        $stmt->bind_param('i', $order_id);
        $stmt->execute();

        $table_id = (int)$ord['table_id'];
        $stmt = $db->prepare("UPDATE tables_list SET status='available' WHERE id=?");
        $stmt->bind_param('i', $table_id);
        $stmt->execute();

        $db->commit();
    } catch (Exception $e) {
        $db->rollback();
        $error = $e->getMessage();
    }
}

/* ── Data Fetch ───────────────────────────────────── */
$tables = $db->query("SELECT id, table_number, capacity FROM tables_list WHERE status='available' ORDER BY table_number");
$menu_q = $db->query("SELECT id, name, category, price FROM menu WHERE available=1 ORDER BY category, name");

$menu_items = [];
if ($menu_q) {
    while ($m = $menu_q->fetch_assoc()) {
        $menu_items[$m['category']][] = $m;
    }
}

$active_orders = $db->query(
    "SELECT o.id, o.customer_name, o.status, o.created_at,
            t.table_number,
            COALESCE(SUM(oi.quantity * oi.price),0) AS total,
            GROUP_CONCAT(m.name, ' x', oi.quantity ORDER BY oi.id SEPARATOR ', ') AS items_str
     FROM orders o
     LEFT JOIN tables_list t  ON t.id  = o.table_id
     LEFT JOIN order_items oi ON oi.order_id = o.id
     LEFT JOIN menu m         ON m.id  = oi.menu_id
     WHERE o.status IN ('pending','preparing','served')
     GROUP BY o.id
     ORDER BY FIELD(o.status,'pending','preparing','served'), o.created_at ASC"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Cashier — Restaurant</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&family=Bebas+Neue&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  --bg:     #f4f1eb;
  --panel:  #fffef9;
  --panel2: #f0ede5;
  --border: #ddd9ce;
  --text:   #1a1714;
  --muted:  #7a7368;
  --dark:   #1a1714;
  --orange: #d95f2a;
  --green:  #2a7a4f;
  --blue:   #2a5a9a;
  --red:    #b02020;
  --yellow: #b07a00;
  --accent: #d95f2a;
}

html,body{height:100%;overflow-x:hidden}
body{
  font-family:'Plus Jakarta Sans',sans-serif;
  background:var(--bg);
  color:var(--text);
}

/* ── TOPBAR ── */
.topbar{
  background:var(--dark);
  padding:.75rem 1.5rem;
  display:flex;
  align-items:center;
  justify-content:space-between;
  position:sticky;top:0;z-index:100;
}

.brand{
  display:flex;align-items:center;gap:.75rem;
}
.brand-icon{font-size:1.5rem}
.brand-text{
  font-family:'Bebas Neue',sans-serif;
  font-size:1.4rem;
  color:#fff;
  letter-spacing:.08em;
}
.brand-role{
  background:var(--orange);
  color:#fff;
  font-size:.62rem;
  font-weight:700;
  letter-spacing:.12em;
  text-transform:uppercase;
  padding:.15rem .5rem;
  border-radius:2px;
}

.topbar-right{
  display:flex;align-items:center;gap:.75rem;
}
.user-info{text-align:right}
.user-name{font-size:.85rem;font-weight:600;color:#fff}
.user-role{font-size:.7rem;color:rgba(255,255,255,.5)}

.btn-topbar{
  padding:.45rem 1rem;
  border-radius:4px;
  font-size:.78rem;
  font-weight:600;
  cursor:pointer;
  border:none;
  font-family:'Plus Jakarta Sans',sans-serif;
  text-decoration:none;
  transition:opacity .15s;
}
.btn-topbar:hover{opacity:.8}
.btn-admin{background:rgba(255,255,255,.12);color:#fff}
.btn-logout{background:rgba(217,95,42,.8);color:#fff}

/* ── LAYOUT ── */
.layout{
  display:grid;
  grid-template-columns:1fr 420px;
  height:calc(100vh - 52px);
  overflow:hidden;
}

/* ── LEFT: NEW ORDER ── */
.order-panel{
  overflow-y:auto;
  padding:1.25rem;
  border-right:1px solid var(--border);
  display:flex;
  flex-direction:column;
  gap:1rem;
}

.panel-title{
  font-size:.7rem;
  font-weight:700;
  letter-spacing:.15em;
  text-transform:uppercase;
  color:var(--muted);
  display:flex;align-items:center;gap:.4rem;
}

/* Order meta */
.order-meta{
  background:var(--panel);
  border:1px solid var(--border);
  border-radius:8px;
  padding:1rem;
}
.meta-grid{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}

.field label{
  display:block;
  font-size:.7rem;font-weight:600;
  letter-spacing:.08em;text-transform:uppercase;
  color:var(--muted);margin-bottom:.3rem;
}
.field input,
.field select{
  width:100%;
  background:var(--panel2);
  border:1px solid var(--border);
  border-radius:5px;
  padding:.6rem .85rem;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.88rem;
  color:var(--text);
  outline:none;
  transition:border-color .15s, box-shadow .15s;
}
.field input:focus,
.field select:focus{border-color:var(--orange);box-shadow:0 0 0 3px rgba(217,95,42,.12)}
.field select option{background:#fffef9}

/* Categories */
.category-tabs{
  display:flex;gap:.4rem;flex-wrap:wrap;
}
.cat-tab{
  padding:.35rem .85rem;
  border-radius:20px;
  font-size:.78rem;font-weight:600;
  cursor:pointer;
  border:1.5px solid var(--border);
  background:var(--panel);
  color:var(--muted);
  transition:all .15s;
}
.cat-tab.active,
.cat-tab:hover{
  background:var(--dark);
  color:#fff;
  border-color:var(--dark);
}

/* Menu grid */
.menu-grid{
  display:grid;
  grid-template-columns:repeat(auto-fill,minmax(130px,1fr));
  gap:.6rem;
}

.menu-tile{
  background:var(--panel);
  border:1.5px solid var(--border);
  border-radius:8px;
  padding:.75rem;
  cursor:pointer;
  transition:border-color .15s, transform .1s, box-shadow .15s;
  text-align:left;
  position:relative;
  user-select:none;
}
.menu-tile:hover{
  border-color:var(--orange);
  transform:translateY(-1px);
  box-shadow:0 4px 12px rgba(0,0,0,.08);
}
.menu-tile:active{transform:scale(.97)}
.menu-tile.selected{
  border-color:var(--orange);
  background:#fff8f4;
}
.tile-name{font-size:.83rem;font-weight:600;line-height:1.25;margin-bottom:.25rem}
.tile-cat{font-size:.65rem;text-transform:uppercase;letter-spacing:.08em;color:var(--muted)}
.tile-price{
  font-size:.82rem;font-weight:700;
  color:var(--orange);margin-top:.35rem;
}
.tile-qty{
  position:absolute;
  top:.4rem;right:.4rem;
  background:var(--orange);
  color:#fff;
  font-size:.65rem;font-weight:700;
  width:18px;height:18px;
  border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  opacity:0;transition:opacity .15s;
}
.menu-tile.selected .tile-qty{opacity:1}

/* Order Summary */
.order-summary{
  background:var(--dark);
  border-radius:8px;
  padding:1rem;
  position:sticky;bottom:0;
}
.summary-items{margin-bottom:.75rem;max-height:160px;overflow-y:auto}
.summary-item{
  display:flex;align-items:center;gap:.5rem;
  padding:.3rem 0;
  border-bottom:1px solid rgba(255,255,255,.08);
  font-size:.82rem;
  color:rgba(255,255,255,.8);
}
.summary-item:last-child{border-bottom:none}
.si-name{flex:1}
.si-qty{
  display:flex;align-items:center;gap:.25rem;
}
.qty-btn{
  width:22px;height:22px;
  border-radius:3px;
  border:none;
  background:rgba(255,255,255,.15);
  color:#fff;
  font-size:.9rem;
  cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  transition:background .1s;
}
.qty-btn:hover{background:rgba(255,255,255,.25)}
.qty-num{
  font-weight:700;color:#fff;
  min-width:1.2rem;text-align:center;font-size:.82rem;
}
.si-subtotal{font-weight:600;color:#fff;white-space:nowrap;font-size:.8rem}
.si-remove{
  background:none;border:none;color:rgba(255,100,100,.7);cursor:pointer;font-size:.9rem;padding:0 .1rem;
}
.si-remove:hover{color:#f87171}

.summary-empty{
  text-align:center;padding:1rem;
  color:rgba(255,255,255,.3);font-size:.82rem;
}

.summary-total{
  display:flex;justify-content:space-between;align-items:center;
  padding:.5rem 0;
  border-top:1px solid rgba(255,255,255,.15);
  margin-bottom:.75rem;
}
.total-label{font-size:.75rem;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.5)}
.total-val{
  font-family:'Bebas Neue',sans-serif;
  font-size:1.6rem;
  color:#fff;letter-spacing:.04em;
}

.btn-order{
  width:100%;
  padding:.9rem;
  background:var(--orange);
  color:#fff;
  border:none;
  border-radius:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.88rem;font-weight:700;
  letter-spacing:.06em;text-transform:uppercase;
  cursor:pointer;
  transition:background .15s,transform .1s;
}
.btn-order:hover{background:#c45220;transform:translateY(-1px)}
.btn-order:active{transform:translateY(0)}

/* ── RIGHT: ACTIVE ORDERS QUEUE ── */
.queue-panel{
  background:var(--panel2);
  overflow-y:auto;
  display:flex;
  flex-direction:column;
}

.queue-header{
  padding:1rem 1.25rem .75rem;
  border-bottom:1px solid var(--border);
  background:var(--panel);
  position:sticky;top:0;z-index:10;
}
.queue-title{
  font-family:'Bebas Neue',sans-serif;
  font-size:1.2rem;letter-spacing:.06em;
  color:var(--dark);
  display:flex;align-items:center;gap:.5rem;
}
.queue-count{
  background:var(--orange);color:#fff;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.65rem;font-weight:700;
  padding:.15rem .45rem;border-radius:20px;
  letter-spacing:0;
}

.queue-body{padding:.75rem}

.order-card{
  background:var(--panel);
  border:1.5px solid var(--border);
  border-radius:8px;
  margin-bottom:.6rem;
  overflow:hidden;
  transition:border-color .15s;
  animation:fadeIn .3s ease both;
}
.order-card:hover{border-color:rgba(0,0,0,.2)}

@keyframes fadeIn{from{opacity:0;transform:translateY(5px)}to{opacity:1;transform:translateY(0)}}

.oc-head{
  display:flex;align-items:center;gap:.6rem;
  padding:.7rem .9rem .5rem;
}
.oc-num{
  font-family:'Bebas Neue',sans-serif;
  font-size:1.1rem;letter-spacing:.04em;
  color:var(--dark);
}
.oc-table{
  font-size:.78rem;font-weight:600;
  color:var(--muted);
}
.oc-customer{
  flex:1;
  font-size:.82rem;font-weight:600;
  color:var(--text);
  overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
}
.oc-time{font-size:.68rem;color:var(--muted)}

.badge{
  display:inline-flex;align-items:center;gap:.25rem;
  padding:.22rem .6rem;
  border-radius:20px;
  font-size:.65rem;font-weight:700;
  letter-spacing:.06em;text-transform:uppercase;
  white-space:nowrap;
}
.badge.pending  {background:#fff3cd;color:#856404;border:1px solid #ffd166}
.badge.preparing{background:#cfe2ff;color:#084298;border:1px solid #9ec5fe}
.badge.served   {background:#d1e7dd;color:#0f5132;border:1px solid #a3cfbb}
.badge.paid     {background:#d1e7dd;color:#0f5132;border:1px solid #a3cfbb}

.oc-items{
  padding:0 .9rem .5rem;
  font-size:.78rem;color:var(--muted);
  border-bottom:1px solid var(--border);
  padding-bottom:.6rem;
}

.oc-footer{
  padding:.6rem .9rem;
  display:flex;align-items:center;gap:.5rem;
}
.oc-total{
  font-size:.85rem;font-weight:700;
  color:var(--orange);
  margin-right:auto;
}

/* Status form inside card */
.status-form{display:flex;align-items:center;gap:.4rem;flex:1;justify-content:flex-end;flex-wrap:wrap}
.status-select{
  background:var(--panel2);
  border:1px solid var(--border);
  border-radius:4px;
  padding:.3rem .5rem;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.75rem;font-weight:600;
  color:var(--text);
  cursor:pointer;
}
.btn-update{
  padding:.3rem .75rem;
  background:var(--dark);
  color:#fff;
  border:none;border-radius:4px;
  font-size:.72rem;font-weight:700;
  cursor:pointer;font-family:'Plus Jakarta Sans',sans-serif;
  transition:opacity .15s;
}
.btn-update:hover{opacity:.75}

/* Pay modal */
.pay-btn{
  padding:.32rem .85rem;
  background:var(--green);
  color:#fff;
  border:none;border-radius:4px;
  font-size:.72rem;font-weight:700;
  cursor:pointer;
  font-family:'Plus Jakarta Sans',sans-serif;
  letter-spacing:.04em;
  transition:opacity .15s;
}
.pay-btn:hover{opacity:.8}

/* Modal */
.modal-overlay{
  display:none;
  position:fixed;inset:0;
  background:rgba(0,0,0,.55);
  z-index:1000;
  align-items:center;justify-content:center;
}
.modal-overlay.open{display:flex}
.modal{
  background:var(--panel);
  border-radius:10px;
  padding:2rem;
  width:360px;max-width:90vw;
  border:1px solid var(--border);
  animation:fadeUp .25s ease;
}
@keyframes fadeUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}

.modal-title{
  font-family:'Bebas Neue',sans-serif;
  font-size:1.4rem;letter-spacing:.06em;
  margin-bottom:1.25rem;
  color:var(--dark);
}
.modal .field{margin-bottom:.85rem}
.modal-total{
  font-size:1.1rem;font-weight:700;
  color:var(--orange);
  margin-bottom:1rem;
  padding:.6rem .8rem;
  background:var(--panel2);
  border-radius:5px;
  text-align:center;
}
.modal-actions{display:flex;gap:.6rem;margin-top:1.25rem}
.btn-modal-pay{
  flex:1;padding:.75rem;
  background:var(--orange);color:#fff;
  border:none;border-radius:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.85rem;font-weight:700;
  cursor:pointer;transition:background .15s;
}
.btn-modal-pay:hover{background:#c45220}
.btn-modal-cancel{
  padding:.75rem 1.2rem;
  background:var(--panel2);color:var(--muted);
  border:1px solid var(--border);border-radius:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.85rem;font-weight:600;
  cursor:pointer;transition:background .15s;
}
.btn-modal-cancel:hover{background:var(--border)}

.change-display{
  margin-top:.75rem;padding:.5rem .75rem;
  background:#e8f5e9;border:1px solid #a5d6a7;border-radius:5px;
  font-size:.85rem;font-weight:600;color:var(--green);
  display:none;
}

.alert{
  padding:.65rem 1rem;
  border-radius:5px;font-size:.83rem;
  margin-bottom:1rem;
  display:flex;align-items:center;gap:.4rem;
}
.alert-error  {background:#fde8e8;border:1px solid #f5c6cb;color:var(--red)}
.alert-success{background:#d1e7dd;border:1px solid #a3cfbb;color:var(--green)}
</style>
</head>
<body>

<!-- TOPBAR -->
<div class="topbar">
  <div class="brand">
    <span class="brand-icon">🏪</span>
    <span class="brand-text">Cashier POS</span>
    <span class="brand-role">Staff</span>
  </div>
  <div class="topbar-right">
    <div class="user-info">
      <div class="user-name"><?= htmlspecialchars($user['name']) ?></div>
      <div class="user-role"><?= ucfirst($user['role']) ?></div>
    </div>
    <?php if ($user['role'] === 'admin'): ?>
    <a href="admin.php" class="btn-topbar btn-admin">⚙ Admin</a>
    <?php endif; ?>
    <a href="logout.php" class="btn-topbar btn-logout">Sign Out</a>
  </div>
</div>

<!-- LAYOUT -->
<div class="layout">

  <!-- LEFT: NEW ORDER -->
  <div class="order-panel" id="orderPanel">

    <?php if ($error): ?>
    <div class="alert alert-error">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="panel-title">🧾 New Order</div>

    <!-- Meta: table + customer -->
    <div class="order-meta">
      <div class="meta-grid">
        <div class="field">
          <label>Table</label>
          <select id="sel_table">
            <option value="">-- select --</option>
            <?php if ($tables): while ($t = $tables->fetch_assoc()): ?>
            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['table_number']) ?> (<?= $t['capacity'] ?> seats)</option>
            <?php endwhile; endif; ?>
          </select>
        </div>
        <div class="field">
          <label>Customer</label>
          <input type="text" id="inp_customer" placeholder="Customer name">
        </div>
      </div>
    </div>

    <!-- Category filter -->
    <div>
      <div class="panel-title" style="margin-bottom:.6rem">📋 Menu</div>
      <div class="category-tabs" id="catTabs">
        <button class="cat-tab active" onclick="filterCat(event,'all')">All</button>
        <?php foreach (array_keys($menu_items) as $cat): ?>
        <button class="cat-tab" onclick="filterCat(event,'<?= htmlspecialchars($cat) ?>')"><?= htmlspecialchars($cat) ?></button>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Menu tiles -->
    <div class="menu-grid" id="menuGrid">
      <?php foreach ($menu_items as $cat => $items): ?>
        <?php foreach ($items as $m): ?>
        <button class="menu-tile" data-id="<?= $m['id'] ?>" data-name="<?= htmlspecialchars($m['name']) ?>"
                data-price="<?= (float)$m['price'] ?>" data-cat="<?= htmlspecialchars($cat) ?>"
                onclick="toggleItem(this)">
          <div class="tile-name"><?= htmlspecialchars($m['name']) ?></div>
          <div class="tile-cat"><?= htmlspecialchars($cat) ?></div>
          <div class="tile-price">Rp <?= number_format((float)$m['price'],0,',','.') ?></div>
          <div class="tile-qty" id="tq_<?= $m['id'] ?>">1</div>
        </button>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>

    <!-- Order Summary -->
    <div class="order-summary">
      <div class="panel-title" style="color:rgba(255,255,255,.4);margin-bottom:.6rem">🛒 Order Summary</div>
      <div class="summary-items" id="summaryItems">
        <div class="summary-empty" id="summaryEmpty">Tap menu items to add</div>
      </div>
      <div class="summary-total">
        <span class="total-label">Total</span>
        <span class="total-val" id="totalDisplay">Rp 0</span>
      </div>
      <button class="btn-order" onclick="submitOrder()">Place Order →</button>
    </div>

  </div>

  <!-- HIDDEN FORM (submitted via JS) -->
  <form method="post" id="orderForm" style="display:none">
    <input type="hidden" name="action" value="create">
    <input type="hidden" name="table_id" id="hid_table">
    <input type="hidden" name="customer_name" id="hid_customer">
    <div id="hid_items"></div>
  </form>

  <!-- RIGHT: ORDER QUEUE -->
  <div class="queue-panel">
    <div class="queue-header">
      <div class="queue-title">
        Active Orders
        <?php
        $cnt = 0;
        if ($active_orders) {
            // We need to count. Since we already fetched with fetch, let's count now
        }
        ?>
        <span class="queue-count" id="queueCount">...</span>
      </div>
    </div>
    <div class="queue-body" id="queueBody">
      <?php
      $orderCount = 0;
      if ($active_orders): while ($r = $active_orders->fetch_assoc()):
        $orderCount++;
        $statusColors = ['pending'=>'pending','preparing'=>'preparing','served'=>'served'];
        $sc = $statusColors[$r['status']] ?? 'pending';
      ?>
      <div class="order-card">
        <div class="oc-head">
          <span class="oc-num">#<?= $r['id'] ?></span>
          <span class="oc-table"><?= htmlspecialchars($r['table_number'] ?? '-') ?></span>
          <span class="oc-customer"><?= htmlspecialchars($r['customer_name'] ?? '-') ?></span>
          <span class="badge <?= $sc ?>"><?= ucfirst($r['status']) ?></span>
          <span class="oc-time"><?= date('H:i', strtotime($r['created_at'])) ?></span>
        </div>
        <div class="oc-items"><?= htmlspecialchars($r['items_str'] ?? '-') ?></div>
        <div class="oc-footer">
          <span class="oc-total">Rp <?= number_format((float)$r['total'],0,',','.') ?></span>

          <form method="post" class="status-form">
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= $r['id'] ?>">
            <select name="status" class="status-select">
              <?php foreach(['pending','preparing','served'] as $s): ?>
              <option <?= $r['status']===$s?'selected':'' ?>><?= $s ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-update">Update</button>
          </form>

          <?php if ($r['status'] === 'served'): ?>
          <button class="pay-btn" onclick="openPay(<?= $r['id'] ?>,'<?= htmlspecialchars($r['table_number'],ENT_QUOTES) ?>',<?= (float)$r['total'] ?>)">
            💳 Pay
          </button>
          <?php endif; ?>
        </div>
      </div>
      <?php endwhile; endif; ?>

      <?php if ($orderCount === 0): ?>
      <div style="text-align:center;padding:2.5rem 1rem;color:var(--muted)">
        <div style="font-size:2rem;margin-bottom:.5rem">✅</div>
        <div style="font-size:.88rem;font-weight:600">No active orders</div>
      </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- PAYMENT MODAL -->
<div class="modal-overlay" id="payModal">
  <div class="modal">
    <div class="modal-title">💳 Process Payment</div>
    <div class="modal-total" id="modalTotal">Rp 0</div>
    <form method="post" id="payForm">
      <input type="hidden" name="action" value="pay">
      <input type="hidden" name="order_id" id="modal_order_id">
      <div class="field">
        <label>Payment Method</label>
        <select name="method" id="modal_method" onchange="toggleCashInput()">
          <option value="cash">Cash</option>
          <option value="card">Card</option>
          <option value="gopay">GoPay</option>
          <option value="ovo">OVO</option>
          <option value="qris">QRIS</option>
        </select>
      </div>
      <div class="field" id="cashField">
        <label>Amount Received</label>
        <input type="number" name="paid" id="modal_paid" placeholder="Enter cash amount"
               step="1000" min="0">
      </div>
      <div class="change-display" id="changeDisplay"></div>
      <div class="modal-actions">
        <button type="button" class="btn-modal-cancel" onclick="closePay()">Cancel</button>
        <button type="submit" class="btn-modal-pay">Confirm Payment</button>
      </div>
    </form>
  </div>
</div>

<script>
/* ── Queue count ── */
document.getElementById('queueCount').textContent = <?= $orderCount ?>;

/* ── Menu State ── */
const cart = {}; // { menu_id: { name, price, qty } }

function toggleItem(tile) {
  const id    = tile.dataset.id;
  const name  = tile.dataset.name;
  const price = parseFloat(tile.dataset.price);

  if (cart[id]) {
    cart[id].qty++;
  } else {
    cart[id] = { name, price, qty: 1 };
    tile.classList.add('selected');
  }
  document.getElementById('tq_' + id).textContent = cart[id].qty;
  renderSummary();
}

function changeQty(id, delta) {
  if (!cart[id]) return;
  cart[id].qty += delta;
  if (cart[id].qty <= 0) {
    delete cart[id];
    const tile = document.querySelector(`.menu-tile[data-id="${id}"]`);
    if (tile) {
      tile.classList.remove('selected');
      document.getElementById('tq_' + id).textContent = 1;
    }
  } else {
    document.getElementById('tq_' + id).textContent = cart[id].qty;
  }
  renderSummary();
}

function removeItem(id) {
  const tile = document.querySelector(`.menu-tile[data-id="${id}"]`);
  if (tile) {
    tile.classList.remove('selected');
    document.getElementById('tq_' + id).textContent = 1;
  }
  delete cart[id];
  renderSummary();
}

function fmt(n) {
  return 'Rp ' + n.toLocaleString('id-ID');
}

function renderSummary() {
  const container = document.getElementById('summaryItems');
  const empty     = document.getElementById('summaryEmpty');
  const totalEl   = document.getElementById('totalDisplay');
  const keys      = Object.keys(cart);

  if (keys.length === 0) {
    container.innerHTML = '<div class="summary-empty" id="summaryEmpty">Tap menu items to add</div>';
    totalEl.textContent = 'Rp 0';
    return;
  }

  let html  = '';
  let total = 0;
  for (const id of keys) {
    const { name, price, qty } = cart[id];
    const sub = price * qty;
    total += sub;
    html += `<div class="summary-item">
      <span class="si-name">${name}</span>
      <span class="si-qty">
        <button class="qty-btn" onclick="changeQty('${id}',-1)">−</button>
        <span class="qty-num">${qty}</span>
        <button class="qty-btn" onclick="changeQty('${id}',1)">+</button>
      </span>
      <span class="si-subtotal">${fmt(sub)}</span>
      <button class="si-remove" onclick="removeItem('${id}')">✕</button>
    </div>`;
  }

  container.innerHTML = html;
  totalEl.textContent = fmt(total);
}

/* ── Category filter ── */
function filterCat(e, cat) {
  document.querySelectorAll('.cat-tab').forEach(b => b.classList.remove('active'));
  e.currentTarget.classList.add('active');
  document.querySelectorAll('.menu-tile').forEach(tile => {
    tile.style.display = (cat === 'all' || tile.dataset.cat === cat) ? '' : 'none';
  });
}

/* ── Submit Order ── */
function submitOrder() {
  const tableId  = document.getElementById('sel_table').value;
  const customer = document.getElementById('inp_customer').value.trim();
  const keys     = Object.keys(cart);

  if (!tableId)        return alert('Please select a table.');
  if (!customer)       return alert('Please enter a customer name.');
  if (keys.length ===0) return alert('Please add at least one item.');

  document.getElementById('hid_table').value    = tableId;
  document.getElementById('hid_customer').value = customer;

  let hidden = '';
  keys.forEach(id => {
    hidden += `<input type="hidden" name="menu_id[]" value="${id}">`;
    hidden += `<input type="hidden" name="qty[]" value="${cart[id].qty}">`;
  });
  document.getElementById('hid_items').innerHTML = hidden;
  document.getElementById('orderForm').submit();
}

/* ── Payment Modal ── */
let modalTotal = 0;
function openPay(order_id, table_num, total) {
  modalTotal = total;
  document.getElementById('modal_order_id').value = order_id;
  document.getElementById('modalTotal').textContent =
    'Order #' + order_id + ' · Table ' + table_num + ' · ' + fmt(total);
  document.getElementById('modal_paid').value = '';
  document.getElementById('modal_paid').min   = total;
  document.getElementById('changeDisplay').style.display = 'none';
  toggleCashInput();
  document.getElementById('payModal').classList.add('open');
}
function closePay() {
  document.getElementById('payModal').classList.remove('open');
}
function toggleCashInput() {
  const method   = document.getElementById('modal_method').value;
  const cashField = document.getElementById('cashField');
  cashField.style.display = method === 'cash' ? '' : 'none';
}
document.getElementById('modal_paid').addEventListener('input', function() {
  const paid   = parseFloat(this.value) || 0;
  const change = paid - modalTotal;
  const el     = document.getElementById('changeDisplay');
  if (paid > 0 && change >= 0) {
    el.textContent    = 'Change: ' + fmt(change);
    el.style.display  = 'block';
  } else {
    el.style.display  = 'none';
  }
});
document.getElementById('payModal').addEventListener('click', function(e) {
  if (e.target === this) closePay();
});
</script>

</body>
</html>