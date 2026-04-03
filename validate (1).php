<?php
declare(strict_types=1);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

$DB_HOST     = 'localhost';
$DB_NAME     = 'library_management_system_db'; 
$DB_USER     = 'root'; // default MySQL user in XAMPP
$DB_PASSWORD = '';     // default password is empty
$DB_CHARSET  = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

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

function createUser(PDO $pdo, string $name, string $email, string $password, string $role): int {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([$name, $email, $hash, $role]);
    return (int)$pdo->lastInsertId();
}

function authenticate(PDO $pdo, string $email, string $password): array|false {
    $stmt = $pdo->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    return ($user && password_verify($password, $user['password'])) ? $user : false;
}

function redirectByRole(string $role): never {
    $paths = [
        'super_admin' => '/lms/admin/dashboard.php',
        'staff'       => '/lms/staff/dashboard.php',
        'student'     => '/lms/student/dashboard.php',
    ];
    header("Location: " . ($paths[$role] ?? '/lms/index.html'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /lms/index.html');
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
        header('Location: /lms/signup.php');
        exit;
    }

    try {
        $userId = createUser($pdo, $name, $email, $password, $role);
    } catch (PDOException $e) {
        $_SESSION['signup_errors'] = ['Signup failed: ' . $e->getMessage()];
        $_SESSION['old_input'] = compact('name', 'email', 'role');
        header('Location: /lms/signup.php');
        exit;
    }

    $_SESSION['user_id']    = $userId;
    $_SESSION['user_name']  = $name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_role']  = $role;
    $_SESSION['logged_in']  = true;
    redirectByRole($role);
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
            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['logged_in']  = true;
            redirectByRole($user['role']);
        }
        $errors[] = 'Invalid email or password.';
    }

    $_SESSION['login_errors'] = $errors;
    $_SESSION['old_email'] = $email;
    header('Location: /lms/login.php');
    exit;
}

header('Location: /lms/index.html');
exit;
