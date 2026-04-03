<?php
declare(strict_types=1);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();

// Use central PDO config
require_once __DIR__ . '/config.php'; // provides $pdo

function sanitize(string $value): string {
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

function validEmail(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validPassword(string $password): bool {
    return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $password) === 1;
}

function emailExists(PDO $pdo, string $email): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM users WHERE email = ?");
    $stmt->execute([$email]);
    return (bool)$stmt->fetchColumn();
}

function createUser(PDO $pdo, string $name, string $email, string $password, string $role, string $status = 'pending'): int {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$name, $email, $hash, $role, $status]);
    return (int)$pdo->lastInsertId();
}

function authenticate(PDO $pdo, string $email, string $password): array|false {
    $stmt = $pdo->prepare("SELECT id, name, email, password, role, status FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    return ($user && password_verify($password, $user['password'])) ? $user : false;
}

function redirectByRole(string $role): never {
    $paths = [
        'super_admin' => 'admin dashboard (1).php',
        'admin'       => 'admin dashboard (1).php',
        'staff'       => 'staff dashboard.php',
        'student'     => 'student dashboard.php',
    ];
    header("Location: " . ($paths[$role] ?? 'index.php'));
    exit;
}

function logAuthActivity(PDO $pdo, ?int $userId, string $action, string $details = ''): void {
    $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$userId, $action, $details]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'signup') {
    $errors = [];
    $name     = sanitize($_POST['name'] ?? '');
    $email    = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $role     = sanitize($_POST['role'] ?? '');
    $allowedRoles = ['staff', 'student'];

    if ($name === '') $errors[] = 'Full name is required.';
    if (!validEmail($email)) $errors[] = 'Valid email is required.';
    elseif (emailExists($pdo, $email)) $errors[] = 'Email already registered.';
    if (!validPassword($password)) $errors[] = 'Password must be 8+ chars, include upper, lower and number.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';
    if (!in_array($role, $allowedRoles, true)) $errors[] = 'Invalid role selected.';

    if ($errors) {
        $_SESSION['signup_errors'] = $errors;
        $_SESSION['old_input'] = compact('name', 'email', 'role');
        header('Location: signup.php');
        exit;
    }

    try {
        $userId = createUser($pdo, $name, $email, $password, $role, 'pending');
    } catch (PDOException $e) {
        $_SESSION['signup_errors'] = ['Signup failed: ' . $e->getMessage()];
        $_SESSION['old_input'] = compact('name', 'email', 'role');
        header('Location: signup.php');
        exit;
    }

    logAuthActivity($pdo, $userId, 'user_signup', "New {$role} signup pending approval: {$email}");
    $_SESSION['signup_success'] = 'Your account was created successfully. An administrator will verify your account before you can use the library.';
    header('Location: login.php?pending=1');
    exit;
}

if ($action === 'login') {
    $errors = [];
    $email    = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!validEmail($email)) $errors[] = 'Valid email is required.';
    if ($password === '') $errors[] = 'Password is required.';

    if (!$errors) {
        $user = authenticate($pdo, $email, $password);
        if ($user) {
            $status = (string)($user['status'] ?? 'active');
            if ($status === 'suspended') {
                $_SESSION['login_errors'] = ['Your account has been suspended. Please contact the administrator for approval.'];
                $_SESSION['old_email'] = $email;
                header('Location: login.php?suspended=1');
                exit;
            }
            if ($status === 'pending') {
                $_SESSION['login_errors'] = ['Your account is pending administrator approval. Please wait until your registration is validated.'];
                $_SESSION['old_email'] = $email;
                header('Location: login.php?pending=1');
                exit;
            }

            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['logged_in']  = true;
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            logAuthActivity($pdo, (int)$user['id'], 'user_login', "Login: {$user['email']}");
            redirectByRole($user['role']);
        }
        if (empty($errors)) {
            $errors[] = 'Invalid email or password.';
        }
    }

    $_SESSION['login_errors'] = $errors;
    $_SESSION['old_email'] = $email;
    header('Location: login.php');
    exit;
}

header('Location: index.php');
exit;
