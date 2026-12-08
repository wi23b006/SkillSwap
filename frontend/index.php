
<?php

session_start();

header("Cache-Control: no-store, private");

$logged_in = !empty($_SESSION["user_id"]);
$page = "home";

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>SkillSwap</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link href="css/style.css" rel="stylesheet">

</head>

<body class="bg-body-tertiary d-flex flex-column min-vh-100">

    <?php if ($logged_in): ?>

        <?php require __DIR__ . "/navbar.php"; ?>

    <?php else: ?>

        <nav class="navbar bg-white border-bottom">
            <div class="container">

                <a class="navbar-brand fw-semibold fs-4"
                   href="index.php">
                    SkillSwap
                </a>

                <a class="nav-link" href="login.html">
                    Log in
                </a>

            </div>
        </nav>

    <?php endif; ?>

    <main class="container py-5 text-center">

        <?php if ($logged_in): ?>

            <h1 class="display-4 fw-bold">
                Welcome to SkillSwap!
            </h1>

        <?php else: ?>

            <p class="fw-semibold text-body-secondary mb-2">
                Welcome to SkillSwap
            </p>

            <h1 class="display-4 fw-bold">
                Trade what you know.
            </h1>

            <p class="lead text-body-secondary col-lg-6 mx-auto my-4">
                Connect with people who teach what you want to learn.
            </p>

            <div class="d-flex justify-content-center gap-2">

                <a href="registrierung.html"
                   class="btn btn-dark btn-lg">
                    Create account
                </a>

                <a href="login.html"
                   class="btn btn-outline-dark btn-lg">
                    Log in
                </a>

            </div>

        <?php endif; ?>

    </main>

    <?php require __DIR__ . "/footer.php"; ?>

</body>
</html>
