<?php
require 'config.php';
requireAdmin();

$user = currentUser();
if ($user['role'] !== 'admin') {
    header('Location: cashier.php');
    exit;
}

$error   = '';
$success = '';
$action  = $_POST['action'] ?? '';

/* ── User Management ─────────────────────────────── */
if ($action === 'add_user') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = in_array($_POST['role'] ?? '', ['admin','staff']) ? $_POST['role'] : 'staff';

    if ($name === '' || $email === '' || $password === '') {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $chk = $db->prepare("SELECT id FROM users WHERE email=?");
        $chk->bind_param('s', $email);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = 'Email already in use.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)");
            $stmt->bind_param('ssss', $name, $email, $hash, $role);
            $stmt->execute() ? $success = 'User created.' : ($error = 'Failed to create user.');
        }
    }
}

if ($action === 'delete_user') {
    $uid = (int)($_POST['uid'] ?? 0);
    if ($uid === (int)$user['id']) {
        $error = 'You cannot delete your own account.';
    } else {
        $stmt = $db->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $success = 'User deleted.';
    }
}

if ($action === 'change_role') {
    $uid      = (int)($_POST['uid'] ?? 0);
    $new_role = in_array($_POST['new_role'] ?? '', ['admin','staff']) ? $_POST['new_role'] : 'staff';
    if ($uid === (int)$user['id']) {
        $error = 'You cannot change your own role.';
    } else {
        $stmt = $db->prepare("UPDATE users SET role=? WHERE id=?");
        $stmt->bind_param('si', $new_role, $uid);
        $stmt->execute();
        $success = 'Role updated.';
    }
}

/* ── Stats ───────────────────────────────────────── */
$stat_orders   = (int)$db->query("SELECT COUNT(*) FROM orders")->fetch_row()[0];
$stat_today    = (int)$db->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()")->fetch_row()[0];
$stat_revenue  = (float)$db->query("SELECT COALESCE(SUM(oi.quantity*oi.price),0) FROM payments p JOIN order_items oi ON oi.order_id=p.order_id")->fetch_row()[0];
$stat_tables   = (int)$db->query("SELECT COUNT(*) FROM tables_list WHERE status='available'")->fetch_row()[0];
$stat_menu     = (int)$db->query("SELECT COUNT(*) FROM menu WHERE available=1")->fetch_row()[0];
$stat_customers= (int)$db->query("SELECT COUNT(*) FROM customers")->fetch_row()[0];

/* ── Top Menu Items ──────────────────────────────── */
$top_menu = $db->query(
    "SELECT m.name, SUM(oi.quantity) AS sold, SUM(oi.quantity*oi.price) AS revenue
     FROM order_items oi JOIN menu m ON m.id=oi.menu_id
     GROUP BY oi.menu_id ORDER BY sold DESC LIMIT 5"
);

/* ── Revenue by Day (last 7 days) ────────────────── */
$rev_days = $db->query(
    "SELECT DATE(p.paid_at) AS day, COALESCE(SUM(oi.quantity*oi.price),0) AS total
     FROM payments p JOIN order_items oi ON oi.order_id=p.order_id
     WHERE p.paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(p.paid_at) ORDER BY day ASC"
);
$rev_data = [];
if ($rev_days) {
    while ($r = $rev_days->fetch_assoc()) {
        $rev_data[$r['day']] = (float)$r['total'];
    }
}
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    if (!isset($rev_data[$d])) $rev_data[$d] = 0;
}
ksort($rev_data);
$max_rev = max(array_values($rev_data)) ?: 1;

/* ── Recent Orders ───────────────────────────────── */
$recent = $db->query(
    "SELECT o.id, o.status, o.created_at, t.table_number,
            COALESCE(o.customer_name,'-') AS customer_name,
            COALESCE(SUM(oi.quantity*oi.price),0) AS total
     FROM orders o
     LEFT JOIN tables_list t ON t.id=o.table_id
     LEFT JOIN order_items oi ON oi.order_id=o.id
     GROUP BY o.id ORDER BY o.created_at DESC LIMIT 15"
);

/* ── Users ───────────────────────────────────────── */
$users_list = $db->query("SELECT * FROM users ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Admin Panel — Restaurant</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=Instrument+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  --bg:       #080b10;
  --sidebar:  #0c1018;
  --panel:    #111520;
  --panel2:   #161b26;
  --border:   #1e2535;
  --accent:   #f0c14b;
  --accent2:  #e07b3f;
  --text:     #e2e8f0;
  --muted:    #64748b;
  --green:    #34d399;
  --red:      #f87171;
  --blue:     #60a5fa;
  --sidebar-w:240px;
}

html,body{height:100%;overflow-x:hidden}
body{
  font-family:'Instrument Sans',sans-serif;
  background:var(--bg);
  color:var(--text);
  display:flex;
}

/* ── SIDEBAR ── */
.sidebar{
  width:var(--sidebar-w);
  min-height:100vh;
  background:var(--sidebar);
  border-right:1px solid var(--border);
  display:flex;
  flex-direction:column;
  position:fixed;
  left:0;top:0;bottom:0;
  z-index:100;
}

.sidebar-brand{
  padding:1.75rem 1.5rem 1.25rem;
  border-bottom:1px solid var(--border);
}

.brand-icon{font-size:1.6rem;display:block;margin-bottom:.3rem}
.brand-name{
  font-family:'Syne',sans-serif;
  font-size:1.15rem;
  font-weight:800;
  color:var(--text);
  letter-spacing:.02em;
}
.brand-badge{
  display:inline-block;
  background:var(--accent);
  color:#08100a;
  font-size:.6rem;
  font-weight:700;
  letter-spacing:.12em;
  text-transform:uppercase;
  padding:.15rem .5rem;
  border-radius:2px;
  margin-top:.35rem;
}

.sidebar-nav{
  padding:1rem 0;
  flex:1;
}

.nav-section{
  font-size:.62rem;
  font-weight:700;
  letter-spacing:.18em;
  text-transform:uppercase;
  color:var(--muted);
  padding:.5rem 1.5rem .3rem;
  margin-top:.5rem;
}

.nav-link{
  display:flex;
  align-items:center;
  gap:.65rem;
  padding:.65rem 1.5rem;
  text-decoration:none;
  color:var(--muted);
  font-size:.87rem;
  font-weight:400;
  transition:color .15s, background .15s;
  border-left:2px solid transparent;
}
.nav-link:hover{color:var(--text);background:rgba(255,255,255,.03)}
.nav-link.active{
  color:var(--accent);
  border-left-color:var(--accent);
  background:rgba(240,193,75,.06);
  font-weight:500;
}
.nav-link .icon{font-size:1rem;width:1.2rem;text-align:center}

.sidebar-footer{
  padding:1rem 1.5rem;
  border-top:1px solid var(--border);
}

.user-chip{
  display:flex;
  align-items:center;
  gap:.65rem;
  margin-bottom:.75rem;
}

.avatar{
  width:32px;height:32px;
  border-radius:50%;
  background:linear-gradient(135deg, var(--accent), var(--accent2));
  display:flex;align-items:center;justify-content:center;
  font-family:'Syne',sans-serif;
  font-size:.75rem;font-weight:800;
  color:#0c0a00;
  flex-shrink:0;
}
.user-info{overflow:hidden}
.user-name{font-size:.82rem;font-weight:500;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.user-role{font-size:.68rem;color:var(--accent);letter-spacing:.08em;text-transform:uppercase}

.logout-btn{
  width:100%;
  display:block;
  text-align:center;
  padding:.55rem;
  background:rgba(248,113,113,.1);
  border:1px solid rgba(248,113,113,.2);
  border-radius:4px;
  color:var(--red);
  text-decoration:none;
  font-size:.78rem;
  font-weight:500;
  letter-spacing:.06em;
  transition:background .15s;
}
.logout-btn:hover{background:rgba(248,113,113,.18)}

/* ── MAIN ── */
.main{
  margin-left:var(--sidebar-w);
  flex:1;
  min-height:100vh;
  display:flex;
  flex-direction:column;
}

.topbar{
  background:var(--sidebar);
  border-bottom:1px solid var(--border);
  padding:1rem 2rem;
  display:flex;
  align-items:center;
  justify-content:space-between;
  position:sticky;top:0;z-index:50;
}

.topbar-title{
  font-family:'Syne',sans-serif;
  font-size:1.15rem;
  font-weight:700;
  color:var(--text);
}
.topbar-sub{font-size:.78rem;color:var(--muted);margin-top:.1rem}

.topbar-actions{display:flex;gap:.75rem;align-items:center}

.btn-sm{
  padding:.45rem 1rem;
  border-radius:4px;
  font-size:.78rem;
  font-weight:500;
  cursor:pointer;
  border:none;
  font-family:'Instrument Sans',sans-serif;
  text-decoration:none;
  display:inline-flex;align-items:center;gap:.35rem;
  transition:opacity .15s,transform .1s;
}
.btn-sm:hover{opacity:.85;transform:translateY(-1px)}
.btn-accent{background:var(--accent);color:#080b10}
.btn-outline{background:transparent;border:1px solid var(--border);color:var(--text)}

.content{padding:1.75rem 2rem;flex:1}

/* ── ALERTS ── */
.alert{
  padding:.7rem 1rem;
  border-radius:4px;
  font-size:.85rem;
  margin-bottom:1.25rem;
  display:flex;align-items:center;gap:.5rem;
}
.alert-error{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.3);color:#fca5a5}
.alert-success{background:rgba(52,211,153,.1);border:1px solid rgba(52,211,153,.3);color:#6ee7b7}

/* ── SECTION TITLE ── */
.section-header{
  display:flex;align-items:baseline;gap:.75rem;
  margin-bottom:1.25rem;margin-top:.25rem;
}
.section-title{
  font-family:'Syne',sans-serif;
  font-size:1.05rem;font-weight:700;
  color:var(--text);
}
.section-count{
  font-size:.75rem;color:var(--muted);
  background:var(--panel2);
  padding:.15rem .5rem;
  border-radius:20px;
  border:1px solid var(--border);
}

/* ── STATS GRID ── */
.stats-grid{
  display:grid;
  grid-template-columns:repeat(6,1fr);
  gap:.75rem;
  margin-bottom:1.75rem;
}
@media(max-width:1200px){.stats-grid{grid-template-columns:repeat(3,1fr)}}

.stat-card{
  background:var(--panel);
  border:1px solid var(--border);
  border-radius:6px;
  padding:1rem 1.1rem;
  position:relative;
  overflow:hidden;
  animation:fadeUp .4s ease both;
}
.stat-card::after{
  content:'';
  position:absolute;
  bottom:0;left:0;right:0;
  height:2px;
}
.stat-card.c1::after{background:var(--accent)}
.stat-card.c2::after{background:var(--accent2)}
.stat-card.c3::after{background:var(--green)}
.stat-card.c4::after{background:var(--blue)}
.stat-card.c5::after{background:#a78bfa}
.stat-card.c6::after{background:#fb7185}

.stat-icon{font-size:1.3rem;margin-bottom:.4rem}
.stat-val{
  font-family:'Syne',sans-serif;
  font-size:1.5rem;font-weight:800;
  color:var(--text);
  line-height:1;
}
.stat-val.small{font-size:1.1rem}
.stat-label{font-size:.72rem;color:var(--muted);margin-top:.3rem;letter-spacing:.04em}

/* ── TWO COL ── */
.two-col{display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.75rem}
@media(max-width:900px){.two-col{grid-template-columns:1fr}}

/* ── PANEL ── */
.panel{
  background:var(--panel);
  border:1px solid var(--border);
  border-radius:6px;
  overflow:hidden;
}
.panel-head{
  padding:.85rem 1.25rem;
  border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;
}
.panel-title{
  font-family:'Syne',sans-serif;
  font-size:.88rem;font-weight:700;
  color:var(--text);letter-spacing:.02em;
}
.panel-body{padding:1.25rem}

/* ── CHART ── */
.chart-bars{
  display:flex;align-items:flex-end;gap:.5rem;
  height:100px;
  padding-top:.5rem;
}
.bar-wrap{flex:1;display:flex;flex-direction:column;align-items:center;gap:.3rem}
.bar{
  width:100%;
  background:linear-gradient(to top,var(--accent2),var(--accent));
  border-radius:3px 3px 0 0;
  min-height:3px;
  transition:height .5s ease;
  position:relative;
}
.bar:hover::after{
  content:attr(data-val);
  position:absolute;
  bottom:calc(100%+4px);
  left:50%;transform:translateX(-50%);
  background:var(--panel2);
  border:1px solid var(--border);
  color:var(--text);
  font-size:.65rem;
  padding:.2rem .4rem;
  border-radius:3px;
  white-space:nowrap;
}
.bar-label{font-size:.62rem;color:var(--muted)}

/* ── TOP MENU ── */
.top-item{
  display:flex;align-items:center;gap:.75rem;
  padding:.55rem 0;
  border-bottom:1px solid var(--border);
}
.top-item:last-child{border-bottom:none}
.top-rank{
  font-family:'Syne',sans-serif;
  font-size:.9rem;font-weight:800;
  color:var(--muted);
  width:1.5rem;text-align:center;
}
.top-rank.r1{color:var(--accent)}
.top-rank.r2{color:#94a3b8}
.top-rank.r3{color:#cd7f32}
.top-name{flex:1;font-size:.85rem;font-weight:500}
.top-sold{font-size:.78rem;color:var(--muted)}
.top-rev{font-size:.78rem;color:var(--green);font-weight:500}

/* ── TABLES ── */
.data-table{width:100%;border-collapse:collapse}
.data-table th{
  font-size:.68rem;font-weight:600;
  letter-spacing:.1em;text-transform:uppercase;
  color:var(--muted);
  padding:.6rem 1rem;
  border-bottom:1px solid var(--border);
  text-align:left;
  background:var(--panel2);
}
.data-table td{
  padding:.7rem 1rem;
  font-size:.85rem;
  border-bottom:1px solid rgba(30,37,53,.6);
  vertical-align:middle;
}
.data-table tr:last-child td{border-bottom:none}
.data-table tr:hover td{background:rgba(255,255,255,.02)}

.badge{
  display:inline-block;
  padding:.2rem .55rem;
  border-radius:20px;
  font-size:.68rem;
  font-weight:600;
  letter-spacing:.05em;
  text-transform:uppercase;
}
.badge.pending {background:rgba(251,191,36,.15);color:#fbbf24}
.badge.preparing{background:rgba(96,165,250,.15);color:#60a5fa}
.badge.served   {background:rgba(167,139,250,.15);color:#a78bfa}
.badge.paid     {background:rgba(52,211,153,.15);color:#34d399}
.badge.admin    {background:rgba(240,193,75,.15);color:var(--accent)}
.badge.staff    {background:rgba(100,116,139,.15);color:#94a3b8}

/* ── USER FORM ── */
.add-user-form{
  display:grid;
  grid-template-columns:1fr 1fr 1fr auto auto;
  gap:.65rem;
  align-items:end;
  margin-bottom:1.25rem;
  padding:1rem;
  background:var(--panel2);
  border:1px solid var(--border);
  border-radius:5px;
}
@media(max-width:1100px){.add-user-form{grid-template-columns:1fr 1fr}}

.field label{
  display:block;
  font-size:.68rem;font-weight:600;
  letter-spacing:.1em;text-transform:uppercase;
  color:var(--muted);margin-bottom:.35rem;
}
.field input,.field select{
  width:100%;
  background:#0c1018;
  border:1px solid var(--border);
  border-radius:4px;
  padding:.6rem .85rem;
  font-family:'Instrument Sans',sans-serif;
  font-size:.85rem;
  color:var(--text);
  outline:none;
  transition:border-color .15s;
}
.field input:focus,.field select:focus{border-color:var(--accent)}
.field input::placeholder{color:#2a3545}
.field select option{background:#0c1018}

.btn-danger{
  background:rgba(248,113,113,.1);
  border:1px solid rgba(248,113,113,.2);
  color:var(--red);
  padding:.38rem .75rem;
  border-radius:4px;
  font-size:.75rem;
  font-weight:500;
  cursor:pointer;
  font-family:'Instrument Sans',sans-serif;
  transition:background .15s;
}
.btn-danger:hover{background:rgba(248,113,113,.2)}

.role-form{display:flex;align-items:center;gap:.4rem}
.role-form select{
  background:#0c1018;
  border:1px solid var(--border);
  border-radius:3px;
  color:var(--text);
  font-size:.78rem;
  padding:.28rem .5rem;
  font-family:'Instrument Sans',sans-serif;
}
.btn-ghost{
  background:transparent;
  border:1px solid var(--border);
  color:var(--muted);
  padding:.28rem .65rem;
  border-radius:3px;
  font-size:.75rem;
  cursor:pointer;
  font-family:'Instrument Sans',sans-serif;
  transition:color .15s,border-color .15s;
}
.btn-ghost:hover{color:var(--text);border-color:var(--text)}

@keyframes fadeUp{
  from{opacity:0;transform:translateY(10px)}
  to{opacity:1;transform:translateY(0)}
}

.anim-1{animation-delay:.05s}
.anim-2{animation-delay:.1s}
.anim-3{animation-delay:.15s}
.anim-4{animation-delay:.2s}
.anim-5{animation-delay:.25s}
.anim-6{animation-delay:.3s}

.section-tabs{
  display:flex;gap:.5rem;
  margin-bottom:1.5rem;
  border-bottom:1px solid var(--border);
  padding-bottom:.5rem;
}
.tab-btn{
  background:none;
  border:none;
  color:var(--muted);
  font-family:'Instrument Sans',sans-serif;
  font-size:.87rem;
  font-weight:500;
  padding:.5rem 1rem;
  cursor:pointer;
  border-radius:4px 4px 0 0;
  position:relative;
  transition:color .15s;
}
.tab-btn:hover{color:var(--text)}
.tab-btn.active{
  color:var(--accent);
}
.tab-btn.active::after{
  content:'';
  position:absolute;
  bottom:-9px;left:0;right:0;
  height:2px;
  background:var(--accent);
}
.tab-panel{display:none}
.tab-panel.active{display:block}
</style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <span class="brand-icon">🍽️</span>
    <div class="brand-name">Restaurant</div>
    <div class="brand-badge">Admin Panel</div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section">Management</div>
    <a class="nav-link active" href="admin.php"><span class="icon">📊</span> Dashboard</a>
    <a class="nav-link" href="menu.php"><span class="icon">📋</span> Menu</a>
    <a class="nav-link" href="tables.php"><span class="icon">🪑</span> Tables</a>
    <a class="nav-link" href="orders.php"><span class="icon">🧾</span> Orders</a>
    <a class="nav-link" href="payments.php"><span class="icon">💳</span> Payments</a>
    <a class="nav-link" href="customers.php"><span class="icon">👥</span> Customers</a>
  </nav>

  <div class="sidebar-footer">
    <div class="user-chip">
      <div class="avatar"><?= strtoupper(substr($user['name'],0,1)) ?></div>
      <div class="user-info">
        <div class="user-name"><?= htmlspecialchars($user['name']) ?></div>
        <div class="user-role">Administrator</div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">Sign Out</a>
  </div>
</aside>

<!-- MAIN -->
<main class="main">
  <div class="topbar">
    <div>
      <div class="topbar-title">Admin Dashboard</div>
      <div class="topbar-sub"><?= date('l, d F Y') ?></div>
    </div>
    <div class="topbar-actions">
      <a href="logout.php"  class="btn-sm btn-accent">Sign Out</a>
    </div>
  </div>

  <div class="content">

    <?php if ($error):   ?><div class="alert alert-error">⚠ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div><?php endif; ?>

    <!-- STATS -->
    <div class="stats-grid">
      <div class="stat-card c1 anim-1">
        <div class="stat-icon">🧾</div>
        <div class="stat-val"><?= $stat_today ?></div>
        <div class="stat-label">Orders Today</div>
      </div>
      <div class="stat-card c2 anim-2">
        <div class="stat-icon">📦</div>
        <div class="stat-val"><?= $stat_orders ?></div>
        <div class="stat-label">Total Orders</div>
      </div>
      <div class="stat-card c3 anim-3">
        <div class="stat-icon">💰</div>
        <div class="stat-val small">Rp <?= number_format($stat_revenue,0,',','.') ?></div>
        <div class="stat-label">All-time Revenue</div>
      </div>
      <div class="stat-card c4 anim-4">
        <div class="stat-icon">🪑</div>
        <div class="stat-val"><?= $stat_tables ?></div>
        <div class="stat-label">Free Tables</div>
      </div>
      <div class="stat-card c5 anim-5">
        <div class="stat-icon">📋</div>
        <div class="stat-val"><?= $stat_menu ?></div>
        <div class="stat-label">Active Menu</div>
      </div>
      <div class="stat-card c6 anim-6">
        <div class="stat-icon">👥</div>
        <div class="stat-val"><?= $stat_customers ?></div>
        <div class="stat-label">Customers</div>
      </div>
    </div>

    <!-- CHARTS ROW -->
    <div class="two-col">
      <div class="panel">
        <div class="panel-head">
          <span class="panel-title">📈 Revenue — Last 7 Days</span>
        </div>
        <div class="panel-body">
          <div class="chart-bars">
            <?php foreach ($rev_data as $day => $val): ?>
              <?php $h = max(4, round(($val/$max_rev)*90)); ?>
              <div class="bar-wrap">
                <div class="bar" style="height:<?= $h ?>px"
                     data-val="Rp <?= number_format($val,0,',','.') ?>"></div>
                <span class="bar-label"><?= date('d/m', strtotime($day)) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <span class="panel-title">🏆 Top Selling Items</span>
        </div>
        <div class="panel-body">
          <?php
          $rank = 0;
          if ($top_menu): while ($tm = $top_menu->fetch_assoc()):
            $rank++;
            $rc = $rank <= 3 ? "r{$rank}" : '';
          ?>
          <div class="top-item">
            <div class="top-rank <?= $rc ?>"><?= $rank ?></div>
            <div class="top-name"><?= htmlspecialchars($tm['name']) ?></div>
            <div class="top-sold"><?= $tm['sold'] ?> sold</div>
            &nbsp;
            <div class="top-rev">Rp <?= number_format((float)$tm['revenue'],0,',','.') ?></div>
          </div>
          <?php endwhile; endif; ?>
        </div>
      </div>
    </div>

    <!-- TABS: Orders + Users -->
    <div class="section-tabs">
      <button class="tab-btn active" onclick="switchTab(event,'tab-orders')">🧾 Recent Orders</button>
      <button class="tab-btn"        onclick="switchTab(event,'tab-users')">👤 User Management</button>
    </div>

    <!-- TAB: Orders -->
    <div class="tab-panel active" id="tab-orders">
      <div class="panel">
        <div class="panel-head">
          <span class="panel-title">Recent Orders</span>
          <a href="orders.php" class="btn-sm btn-outline" style="font-size:.75rem;padding:.35rem .8rem">View All →</a>
        </div>
        <table class="data-table">
          <thead>
            <tr>
              <th>#</th><th>Table</th><th>Customer</th>
              <th>Status</th><th>Total</th><th>Time</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($recent): while ($r = $recent->fetch_assoc()): ?>
            <tr>
              <td style="color:var(--muted)">#<?= $r['id'] ?></td>
              <td><?= htmlspecialchars($r['table_number'] ?? '-') ?></td>
              <td><?= htmlspecialchars($r['customer_name']) ?></td>
              <td><span class="badge <?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
              <td style="color:var(--green)">Rp <?= number_format((float)$r['total'],0,',','.') ?></td>
              <td style="color:var(--muted);font-size:.78rem"><?= date('d M H:i', strtotime($r['created_at'])) ?></td>
            </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TAB: Users -->
    <div class="tab-panel" id="tab-users">
      <!-- Add User Form -->
      <form method="post" class="add-user-form">
        <input type="hidden" name="action" value="add_user">
        <div class="field">
          <label>Full Name</label>
          <input type="text" name="name" placeholder="Full name" required>
        </div>
        <div class="field">
          <label>Email</label>
          <input type="email" name="email" placeholder="email@example.com" required>
        </div>
        <div class="field">
          <label>Password</label>
          <input type="password" name="password" placeholder="Min. 6 chars" required>
        </div>
        <div class="field">
          <label>Role</label>
          <select name="role">
            <option value="staff">Staff</option>
            <option value="admin">Admin</option>
          </select>
        </div>
        <div class="field" style="padding-top:1.4rem">
          <button type="submit" class="btn-sm btn-accent" style="width:100%;justify-content:center">+ Add User</button>
        </div>
      </form>

      <!-- Users Table -->
      <div class="panel">
        <div class="panel-head">
          <span class="panel-title">All Staff Accounts</span>
        </div>
        <table class="data-table">
          <thead>
            <tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Joined</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if ($users_list): while ($u = $users_list->fetch_assoc()): $isSelf = ((int)$u['id'] === (int)$user['id']); ?>
            <tr>
              <td style="color:var(--muted)"><?= $u['id'] ?></td>
              <td>
                <div style="display:flex;align-items:center;gap:.5rem">
                  <div class="avatar" style="width:26px;height:26px;font-size:.65rem">
                    <?= strtoupper(substr($u['name'],0,1)) ?>
                  </div>
                  <?= htmlspecialchars($u['name']) ?>
                  <?php if ($isSelf): ?><span style="font-size:.68rem;color:var(--accent)">(you)</span><?php endif; ?>
                </div>
              </td>
              <td style="color:var(--muted)"><?= htmlspecialchars($u['email']) ?></td>
              <td>
                <?php if (!$isSelf): ?>
                <form method="post" class="role-form">
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                  <select name="new_role">
                    <option value="staff" <?= $u['role']==='staff'?'selected':'' ?>>Staff</option>
                    <option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option>
                  </select>
                  <button type="submit" class="btn-ghost">Save</button>
                </form>
                <?php else: ?>
                  <span class="badge <?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span>
                <?php endif; ?>
              </td>
              <td style="color:var(--muted);font-size:.78rem"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
              <td>
                <?php if (!$isSelf): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Delete <?= htmlspecialchars($u['name']) ?>?')">
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                  <button type="submit" class="btn-danger">Delete</button>
                </form>
                <?php else: ?>
                  <span style="color:var(--muted);font-size:.75rem">—</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div><!-- /content -->
</main>

<script>
function switchTab(e, id) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  e.currentTarget.classList.add('active');
  document.getElementById(id).classList.add('active');
}
</script>
</body>
</html>