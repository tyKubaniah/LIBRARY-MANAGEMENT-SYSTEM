<?php
session_start();
$errors = isset($_SESSION['login_errors']) ? $_SESSION['login_errors'] : [];
$oldEmail = isset($_SESSION['old_email']) ? $_SESSION['old_email'] : '';
$signupSuccess = isset($_SESSION['signup_success']) ? $_SESSION['signup_success'] : '';
$suspended = isset($_GET['suspended']) && $_GET['suspended'] === '1';
$pending = isset($_GET['pending']) && $_GET['pending'] === '1';
$timedOut = isset($_GET['timeout']) && $_GET['timeout'] === '1';
unset($_SESSION['login_errors']);
unset($_SESSION['old_email']);
unset($_SESSION['signup_success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Library</title>
    <link rel="stylesheet" href="stylelogin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="form-container">
        <div class="form-wrapper">
            <h2 class="form-title">Hello, welcome back</h2>
            
            <?php if ($suspended): ?>
                <div class="alert alert-danger" style="background-color: #fee; border-left: 4px solid #f44336; padding: 1rem; margin-bottom: 1rem; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 0.8rem;">
                        <i class="fas fa-exclamation-circle" style="font-size: 1.3rem; color: #f44336;"></i>
                        <div>
                            <strong style="color: #d32f2f;">Account Suspended</strong>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem;">Your account has been suspended by an administrator. Please contact the administrator for approval to regain access.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($pending): ?>
                <div class="alert alert-warning" style="background-color: #fff5e6; border-left: 4px solid #ff9800; padding: 1rem; margin-bottom: 1rem; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 0.8rem;">
                        <i class="fas fa-hourglass-half" style="font-size: 1.3rem; color: #ff9800;"></i>
                        <div>
                            <strong style="color: #e65100;">Awaiting Approval</strong>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem;">Your account is pending administrator validation. You will be able to log in once approved.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($signupSuccess)): ?>
                <div class="alert alert-success" style="background-color: #e8f5e9; border-left: 4px solid #4CAF50; padding: 1rem; margin-bottom: 1rem; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 0.8rem;">
                        <i class="fas fa-check-circle" style="font-size: 1.3rem; color: #4CAF50;"></i>
                        <div>
                            <strong style="color: #388e3c;">Signup Received</strong>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem;"><?php echo htmlspecialchars($signupSuccess); ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($timedOut): ?>
                <div class="alert alert-warning" style="background-color: #fff3cd; border-left: 4px solid #ff9800; padding: 1rem; margin-bottom: 1rem; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 0.8rem;">
                        <i class="fas fa-clock" style="font-size: 1.3rem; color: #ff9800;"></i>
                        <div>
                            <strong style="color: #e65100;">Session Expired</strong>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem;">Your session expired due to inactivity (30 minutes). Please log in again.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="error-messages">
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form action="validate.php" method="POST">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        value="<?php echo htmlspecialchars($oldEmail); ?>"
                        required
                        <?php if ($suspended || $pending): ?>disabled<?php endif; ?>
                    >
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" required <?php if ($suspended || $pending): ?>disabled<?php endif; ?> >
                </div>
                
                <input type="hidden" name="action" value="login">
                
                <button type="submit" class="btn" <?php if ($suspended || $pending): ?>disabled<?php endif; ?>>Login</button>
            </form>
            
            <div class="form-footer">
                <p>Don't have an account? <a href="signup.php">Sign Up</a></p>
                <p><a href="index.php">← Back to Home</a></p>
            </div>
        </div>
    </div>
    
    
</body>
</html>