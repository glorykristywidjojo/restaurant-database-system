<?php
require 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm']  ?? '');
    $role     = in_array($_POST['role'] ?? '', ['admin', 'staff']) ? $_POST['role'] : 'staff';

    if ($name === '' || $email === '' || $password === '' || $confirm === '') {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $check = $db->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param('s', $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = 'This email is already registered.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('ssss', $name, $email, $hash, $role);
            if ($stmt->execute()) {
                $success = 'Account created! You can now log in.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — Restaurant</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,600;1,400&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:        #0f0b08;
            --panel:     #1a1410;
            --border:    #3a2e22;
            --gold:      #c9a84c;
            --gold-dim:  #8a6e30;
            --cream:     #f5efe3;
            --muted:     #8a7a67;
            --danger:    #c94c4c;
            --success:   #4caf79;
            --input-bg:  #130f0c;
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
            overflow-x: hidden;
        }

        /* Decorative background */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background:
                radial-gradient(ellipse 60% 50% at 15% 20%, rgba(201,168,76,0.07) 0%, transparent 70%),
                radial-gradient(ellipse 50% 60% at 85% 80%, rgba(201,168,76,0.05) 0%, transparent 70%);
            pointer-events: none;
        }

        .card {
            width: 100%;
            max-width: 460px;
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
            margin-bottom: 2rem;
        }

        .logo-icon {
            font-size: 2rem;
            margin-bottom: .4rem;
            display: block;
        }

        .logo h1 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 2rem;
            font-weight: 600;
            color: var(--cream);
            letter-spacing: .04em;
            line-height: 1;
        }

        .logo p {
            font-size: .8rem;
            color: var(--gold);
            letter-spacing: .2em;
            text-transform: uppercase;
            margin-top: .35rem;
        }

        .divider {
            display: flex;
            align-items: center;
            gap: .75rem;
            margin: 1.5rem 0;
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
            font-size: .7rem;
            letter-spacing: .15em;
            text-transform: uppercase;
        }

        .alert {
            padding: .75rem 1rem;
            border-radius: 3px;
            font-size: .85rem;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .alert-error {
            background: rgba(201, 76, 76, .12);
            border: 1px solid rgba(201, 76, 76, .3);
            color: #e88;
        }

        .alert-success {
            background: rgba(76, 175, 121, .12);
            border: 1px solid rgba(76, 175, 121, .3);
            color: #7dcca0;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: .75rem;
        }

        .field {
            margin-bottom: 1rem;
        }

        .field label {
            display: block;
            font-size: .75rem;
            font-weight: 500;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: .45rem;
        }

        .field input,
        .field select {
            width: 100%;
            background: var(--input-bg);
            border: 1px solid var(--border);
            border-radius: 3px;
            padding: .75rem 1rem;
            font-family: 'DM Sans', sans-serif;
            font-size: .9rem;
            color: var(--cream);
            outline: none;
            transition: border-color .2s, box-shadow .2s;
            appearance: none;
            -webkit-appearance: none;
        }

        .field select {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%238a7a67' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right .9rem center;
            padding-right: 2.5rem;
            cursor: pointer;
        }

        .field select option {
            background: #1a1410;
            color: var(--cream);
        }

        .field input:focus,
        .field select:focus {
            border-color: var(--gold-dim);
            box-shadow: 0 0 0 3px rgba(201,168,76,.1);
        }

        .field input::placeholder { color: #4a3e32; }

        .btn {
            width: 100%;
            padding: .85rem;
            background: var(--gold);
            color: #0f0b08;
            border: none;
            border-radius: 3px;
            font-family: 'DM Sans', sans-serif;
            font-size: .85rem;
            font-weight: 500;
            letter-spacing: .12em;
            text-transform: uppercase;
            cursor: pointer;
            margin-top: .5rem;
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
        <p>Create Account</p>
    </div>

    <div class="divider"><span>Staff Registration</span></div>

    <?php if ($error): ?>
        <div class="alert alert-error">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <div class="field">
            <label>Full Name</label>
            <input type="text" name="name" placeholder="Your full name"
                   value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
        </div>

        <div class="field">
            <label>Email Address</label>
            <input type="email" name="email" placeholder="you@example.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="form-row">
            <div class="field">
                <label>Password</label>
                <input type="password" name="password" placeholder="Min. 6 chars" required>
            </div>
            <div class="field">
                <label>Confirm</label>
                <input type="password" name="confirm" placeholder="Repeat password" required>
            </div>
        </div>

        <div class="field">
            <label>Role</label>
            <select name="role">
                <option value="staff"  <?= ($_POST['role'] ?? '') === 'staff'  ? 'selected' : '' ?>>Staff</option>
                <option value="admin"  <?= ($_POST['role'] ?? '') === 'admin'  ? 'selected' : '' ?>>Admin</option>
            </select>
        </div>

        <button type="submit" class="btn">Create Account</button>
    </form>

    <p class="footer-link">Already have an account? <a href="login.php">Sign in</a></p>
</div>
</body>
</html>