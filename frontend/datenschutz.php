
<?php

session_start();

$page = "";

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Privacy policy - SkillSwap</title>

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

    <?php if (isset($_SESSION["user_id"])): ?>

        <?php require "navbar.php"; ?>

    <?php else: ?>

        <nav class="navbar bg-white border-bottom">
            <div class="container">

                <a class="navbar-brand fw-semibold fs-4"
                   href="index.html">
                    SkillSwap
                </a>

                <div class="d-flex gap-4">
                    <a class="nav-link" href="login.html">
                        Log in
                    </a>
                </div>

            </div>
        </nav>

    <?php endif; ?>

    <main class="container py-5">

        <div class="card col-lg-8 mx-auto">

            <div class="card-body p-4 p-md-5">

                <h1 class="h3 fw-semibold">
                    Privacy policy (draft)
                </h1>

                <p class="text-body-secondary">
                    This notice is a draft for the SkillSwap
                    educational project and its testing environment.
                </p>

                <h2 class="h5 mt-4">What we store</h2>

                <ul>
                    <li>Email and a hashed password for your account.</li>
                    <li>Your profile information, including display name,
                        biography and city.</li>
                    <li>The skills you offer or want to learn.</li>
                    <li>Matching decisions and mutual matches.</li>
                    <li>Encrypted chat messages and related metadata,
                        including sender, timestamp and read status.</li>
                    <li>Message counters used to enforce chat limits.</li>
                </ul>

                <h2 class="h5 mt-4">Purpose of data processing</h2>

                <p>
                    Your information is processed to provide account
                    management, skill-based matching and communication
                    between matched users.
                </p>

                <h2 class="h5 mt-4">Who can access your information</h2>

                <p>
                    Other users can view your visible profile and skills.
                    Chat communication is restricted to users who have
                    mutually matched.
                </p>

                <h2 class="h5 mt-4">Chat security</h2>

                <p>
                    Chat messages are encrypted before being stored
                    in the database using the established libsodium
                    cryptographic library.
                </p>

                <p>
                    Encryption keys are stored separately from the
                    database and source code. Messages are decrypted
                    by the server for authorized chat participants.
                </p>

                <p>
                    This is server-side encryption, not end-to-end
                    encryption.
                </p>

                <p>
                    The native SkillSwap chat does not use external
                    messaging services to process new chat messages.
                </p>

                <h2 class="h5 mt-4">Message limits and retention</h2>

                <p>
                    Each participant can send a maximum of
                    20 messages per match.
                </p>

                <p>
                    The current planned retention period for chat
                    messages is 30 days. Expired messages are intended
                    to be removed automatically from the active database.
                </p>

                <p>
                    Message counters remain stored after individual
                    messages expire to enforce the message limit.
                </p>

                <h2 class="h5 mt-4">Hosting and security</h2>

                <p>
                    The online testing environment is hosted by
                    alwaysdata. The hosted application uses HTTPS
                    and an encrypted database connection.
                </p>

                <h2 class="h5 mt-4">Deleting your data</h2>

                <p>
                    The database is designed to remove associated
                    profiles, matches and chat records when an
                    account is deleted.
                </p>

                <p class="mb-0">
                    This draft will be updated before the final
                    release to include complete information about
                    data processing, retention and user rights.
                </p>

            </div>

        </div>

    </main>

    <?php require "footer.php"; ?>

</body>
</html>
