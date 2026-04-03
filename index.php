<?php
// Database connection
$host = "localhost";
$dbname = "library_management_system_db";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grandview Library</title>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="styleindex.css">
</head>

<body>

<!-- Navigation Bar -->
<nav class="navbar">
    <div class="container">
        <div class="logo">
            <i class="fas fa-book-open"></i>
            <span>Library</span>
        </div>

        <ul class="nav-links">
            <li><a href="#home">Home</a></li>
            <li><a href="#about">About Us</a></li>
            <li><a href="#services">Services</a></li>
            <li><a href="#contact">Contact</a></li>
            <li><a href="login.php" class="login-btn">Login</a></li>
            <li><a href="signup.php" class="signup-btn">Sign Up</a></li>
        </ul>
    </div>
</nav>


<!-- Welcome Section -->
<section class="hero" id="home">
    <div class="hero-content">
        <h1>Welcome to Grandview Library</h1>
        <p>Your Digital Gateway to Knowledge and Learning</p>
        <a href="signup.php" class="cta-btn">Get Started</a>
    </div>
</section>


<!-- About Us -->
<section class="about" id="about">
    <div class="container">
        <h2>About Us</h2>

        <div class="about-content">
            <div class="about-text">

                <p>
                An intellectual nexus where knowledge meets innovation. Our platform elevates the traditional library into a dynamic hub of discovery, serving as the scholarly cornerstone for students seeking wisdom, faculty pursuing research, and administrators preserving academic legacy.
                </p>

                <p>
                Founded in 2026, we aim to revolutionize traditional library systems with modern technology and user-friendly interfaces.
                </p>

            </div>
        </div>
    </div>
</section>


<!-- Services -->
<section class="services" id="services">

<div class="container">
<h2>Our Services</h2>

<div class="services-grid">

<div class="service-card">
<i class="fas fa-book-reader"></i>
<h3>Book Management</h3>
<p>Efficient cataloging, tracking, and management of library resources.</p>
</div>

<div class="service-card">
<i class="fas fa-user-tie"></i>
<h3>Role-Based Access</h3>
<p>Customized dashboards for students, staff, and administrators.</p>
</div>

<div class="service-card">
<i class="fas fa-search"></i>
<h3>Advanced Search</h3>
<p>Quick and easy search functionality for books and resources.</p>
</div>

<div class="service-card">
<i class="fas fa-calendar-check"></i>
<h3>Reservation System</h3>
<p>Book reservations and borrowing management with due date tracking.</p>
</div>

</div>
</div>
</section>


<!-- Footer -->
<footer class="footer" id="contact">

<div class="container">

<div class="footer-content">

<div class="footer-section">
<h3>Library</h3>
<p>Digital Library Management System</p>
</div>

<div class="footer-section">
<h4>Quick Links</h4>
<ul>
<li><a href="#home">Home</a></li>
<li><a href="#about">About Us</a></li>
<li><a href="#services">Services</a></li>
<li><a href="#contact">Contact</a></li>
</ul>
</div>

<div class="footer-section">
<h4>Contact Us</h4>

<p>
<i class="fas fa-envelope"></i>
<a href="mailto:info@GrandviewLibrary.com">info@GrandviewLibrary.com</a>
</p>

<p>
<i class="fas fa-phone"></i>
<a href="tel:+254716342344">+254 716 342 344</a>
</p>

</div>


<div class="footer-section">
<h4>Follow Us</h4>

<div class="social-icons">
<a href="#"><i class="fab fa-facebook"></i></a>
<a href="#"><i class="fab fa-twitter"></i></a>
<a href="#"><i class="fab fa-instagram"></i></a>
<a href="#"><i class="fab fa-linkedin"></i></a>
</div>

</div>
</div>


<div class="footer-bottom">
<p>&copy; 2026 Grandview Library. All rights reserved.</p>
</div>

</div>
</footer>


<script>
document.querySelector('.menu-toggle')?.addEventListener('click', function() {
    const nav = document.querySelector('.nav-links');
    if (nav) nav.classList.toggle('active');
});
</script>

</body>
</html>