<?php
session_start();
$errors = $_SESSION['signup_errors'] ?? [];
$oldInput = $_SESSION['old_input'] ?? [];
unset($_SESSION['signup_errors'], $_SESSION['old_input']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - Library</title>
    <link rel="stylesheet" href="style2.css">
</head>
<body>
    <div class="form-container">
        <div class="form-wrapper">
            <h2>Create Account</h2>

            <?php if (!empty($errors)): ?>
                <div class="error-messages">
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

          <form action="validate.php" method="POST">

                <div class="form-group">
                    <label for="name">Full Name</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($oldInput['name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($oldInput['email'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>

                <div class="form-group">
                    <label for="role">Select Role</label>
                    <select id="role" name="role" required>
                        <option value="">Choose your role</option>
                        <option value="staff" <?= (isset($oldInput['role']) && $oldInput['role'] === 'staff') ? 'selected' : '' ?>>Staff</option>
                        <option value="student" <?= (isset($oldInput['role']) && $oldInput['role'] === 'student') ? 'selected' : '' ?>>Student</option>
                    </select>
                </div>

                <input type="hidden" name="action" value="signup">
                <button type="submit">Create Account</button>
            </form>

            <div class="form-footer">
                <p>Already have an account? <a href="login.php">Login</a></p>
                <p><a href="index.php">← Back to Home</a></p>
            </div>
        </div>
    </div>
</body>
</html>
