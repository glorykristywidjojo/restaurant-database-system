<?php
require 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $stmt = $db->prepare("SELECT id, name, password, role FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            header('Location: index.php');
            exit;
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — Restaurant</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,600;1,400&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:       #0f0b08;
            --panel:    #1a1410;
            --border:   #3a2e22;
            --gold:     #c9a84c;
            --gold-dim: #8a6e30;
            --cream:    #f5efe3;
            --muted:    #8a7a67;
            --danger:   #c94c4c;
            --input-bg: #130f0c;
        }

        body {
            min-height: 100vh;
            background: var(--bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'DM Sans', sans-serif;
            padding: 2rem 1rem;
            position: relative;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background:
                radial-gradient(ellipse 60% 50% at 15% 20%, rgba(201,168,76,.07) 0%, transparent 70%),
                radial-gradient(ellipse 50% 60% at 85% 80%, rgba(201,168,76,.05) 0%, transparent 70%);
            pointer-events: none;
        }

        .card {
            width: 100%;
            max-width: 420px;
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 4px;
            padding: 3rem 2.5rem;
            position: relative;
            animation: fadeUp .5s ease both;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0; left: 50%; transform: translateX(-50%);
            width: 80px; height: 2px;
            background: linear-gradient(90deg, transparent, var(--gold), transparent);
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .logo {
            text-align: center;
            margin-bottom: 2.25rem;
        }

        .logo-icon {
            font-size: 2.2rem;
            display: block;
            margin-bottom: .4rem;
            filter: drop-shadow(0 0 12px rgba(201,168,76,.4));
        }

        .logo h1 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 2.4rem;
            font-weight: 600;
            color: var(--cream);
            letter-spacing: .04em;
            line-height: 1;
        }

        .logo p {
            font-size: .75rem;
            color: var(--gold);
            letter-spacing: .22em;
            text-transform: uppercase;
            margin-top: .4rem;
        }

        .divider {
            display: flex;
            align-items: center;
            gap: .75rem;
            margin: 0 0 1.75rem;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        .divider span {
            color: var(--gold-dim);
            font-size: .68rem;
            letter-spacing: .15em;
            text-transform: uppercase;
        }

        .alert {
            background: rgba(201,76,76,.12);
            border: 1px solid rgba(201,76,76,.3);
            color: #e88;
            padding: .75rem 1rem;
            border-radius: 3px;
            font-size: .85rem;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .field {
            margin-bottom: 1rem;
        }

        .field label {
            display: block;
            font-size: .72rem;
            font-weight: 500;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: .45rem;
        }

        .field input {
            width: 100%;
            background: var(--input-bg);
            border: 1px solid var(--border);
            border-radius: 3px;
            padding: .8rem 1rem;
            font-family: 'DM Sans', sans-serif;
            font-size: .9rem;
            color: var(--cream);
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .field input:focus {
            border-color: var(--gold-dim);
            box-shadow: 0 0 0 3px rgba(201,168,76,.1);
        }

        .field input::placeholder { color: #4a3e32; }

        .btn {
            width: 100%;
            padding: .9rem;
            background: var(--gold);
            color: #0f0b08;
            border: none;
            border-radius: 3px;
            font-family: 'DM Sans', sans-serif;
            font-size: .82rem;
            font-weight: 500;
            letter-spacing: .14em;
            text-transform: uppercase;
            cursor: pointer;
            margin-top: .75rem;
            transition: background .2s, transform .15s;
        }

        .btn:hover  { background: #d4b55a; transform: translateY(-1px); }
        .btn:active { transform: translateY(0); }

        .footer-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: .83rem;
            color: var(--muted);
        }

        .footer-link a {
            color: var(--gold);
            text-decoration: none;
            font-weight: 500;
            transition: color .2s;
        }

        .footer-link a:hover { color: #d4b55a; }
    </style>
</head>
<body>
<div class="card">
    <div class="logo">
        <span class="logo-icon">🍽️</span>
        <h1>Restaurant</h1>
        <p>Management System</p>
    </div>

    <div class="divider"><span>Sign In</span></div>

    <?php if ($error): ?>
        <div class="alert">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <div class="field">
            <label>Email Address</label>
            <input type="email" name="email" placeholder="you@example.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                   autocomplete="username" required autofocus>
        </div>

        <div class="field">
            <label>Password</label>
            <input type="password" name="password" placeholder="••••••••"
                   autocomplete="current-password" required>
        </div>

        <button type="submit" class="btn">Sign In</button>
    </form>

    <p class="footer-link">No account yet? <a href="register.php">Register here</a></p>
</div>
</body>
</html>