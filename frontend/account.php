
<?php

session_start();

header("Cache-Control: no-store, private");

// Only logged-in users may access their account.
if (empty($_SESSION["user_id"])) {
    header("Location: login.html#login-required");
    exit;
}

require_once __DIR__ . "/../backend/datenbank.php";

$page = "account";
$user_id = (int) $_SESSION["user_id"];

// Generate a CSRF token for account operations.
if (empty($_SESSION["account_csrf_token"])) {

    $_SESSION["account_csrf_token"] =
        bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["account_csrf_token"];

// Retrieve account error messages.
$error = $_SESSION["account_error"] ?? null;
unset($_SESSION["account_error"]);

// Escape dynamic HTML content.
function escape_account($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

// Load account information.
$stmt = $conn->prepare(
    "SELECT email, user_role, created_at,
            privacy_policy_version
     FROM users
     WHERE id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$account = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$account) {
    header("Location: ../backend/logout.php");
    exit;
}

session_write_close();

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>My account - SkillSwap</title>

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

    <?php require "navbar.php"; ?>

    <main class="container py-5">

        <div class="col-lg-8 mx-auto">

            <h1 class="fw-semibold">
                My account
            </h1>

            <p class="text-body-secondary mb-4">
                Manage your account and personal data.
            </p>

            <!-- Account error messages -->
            <?php if ($error): ?>

                <div class="alert alert-danger" role="alert">

                    <?= escape_account($error) ?>

                </div>

            <?php endif; ?>

            <!-- Account information -->
            <section class="card mb-4"
                     aria-labelledby="account-title">

                <div class="card-body p-4">

                    <h2 id="account-title" class="h4 mb-4">
                        Account information
                    </h2>

                    <div class="row g-4">

                        <div class="col-md-6">

                            <h3 class="h6">
                                Email address
                            </h3>

                            <p class="text-break mb-0">

                                <?= escape_account(
                                    $account["email"]
                                ) ?>

                            </p>

                        </div>

                        <div class="col-md-6">

                            <h3 class="h6">
                                Account type
                            </h3>

                            <p class="mb-0">

                                <?= $account["user_role"] === "admin"
                                    ? "Administrator"
                                    : "User" ?>

                            </p>

                        </div>

                        <div class="col-md-6">

                            <h3 class="h6">
                                Member since
                            </h3>

                            <p class="mb-0">

                                <?= date(
                                    "d M Y",
                                    strtotime($account["created_at"])
                                ) ?>

                            </p>

                        </div>

                        <div class="col-md-6">

                            <h3 class="h6">
                                Accepted privacy policy version
                            </h3>

                            <p class="mb-0">

                                <?= escape_account(
                                    $account["privacy_policy_version"]
                                ) ?>

                            </p>

                        </div>

                    </div>

                </div>

            </section>

            <!-- Download personal data -->
            <section class="card mb-4"
                     aria-labelledby="download-title">

                <div class="card-body p-4">

                    <h2 id="download-title" class="h4 mb-3">
                        Download my data
                    </h2>

                    <p class="text-body-secondary">

                        Download a copy of your personal data
                        stored by SkillSwap in JSON format.

                    </p>

                    <p class="fw-semibold mb-2">
                        Your export includes:
                    </p>

                    <ul class="text-body-secondary">

                        <li>Account and profile information</li>

                        <li>Offered and wanted skills</li>

                        <li>Matching decisions and matches</li>

                        <li>Favorites and notifications</li>

                        <li>Available chat history and message counters</li>

                    </ul>

                    <div class="bg-body-tertiary rounded p-3 mb-4">

                        <p class="fw-semibold mb-1">
                            Privacy reminder
                        </p>

                        <p class="small text-body-secondary mb-0">

                            Your downloaded file contains personal
                            information and readable chat messages.
                            Keep it in a secure location.

                        </p>

                    </div>

                    <form
                        action="../backend/account.php"
                        method="POST"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escape_account($csrf_token) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="export"
                        >

                        <button
                            type="submit"
                            class="btn btn-dark px-4 py-2"
                        >

                            Download my data (.json)

                        </button>

                    </form>

                </div>

            </section>

            <!-- Delete account -->
            <section class="card border-danger mb-4"
                     aria-labelledby="delete-title">

                <div class="card-body p-4">

                    <h2 id="delete-title"
                        class="h4 text-danger mb-3">

                        Delete account

                    </h2>

                    <p class="text-body-secondary">

                        Permanently delete your SkillSwap account
                        and its associated data from the active database.

                    </p>

                    <div class="alert alert-danger">

                        <p class="fw-semibold mb-2">
                            This action cannot be undone.
                        </p>

                        <ul class="mb-0">

                            <li>Your account will be deleted.</li>

                            <li>Your profile and skill selections
                                will be removed.</li>

                            <li>Your matches and chat history
                                will be deleted for both participants.</li>

                            <li>You will be logged out.</li>

                        </ul>

                    </div>

                    <form
                        id="delete-account-form"
                        action="../backend/account.php"
                        method="POST"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escape_account($csrf_token) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="delete"
                        >

                        <div class="mb-3">

                            <label for="password"
                                   class="form-label fw-semibold">

                                Confirm your current password

                            </label>

                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control"
                                autocomplete="current-password"
                                required
                            >

                        </div>

                        <div class="form-check mb-4">

                            <input
                                type="checkbox"
                                class="form-check-input"
                                id="confirm-delete"
                                name="confirm_delete"
                                value="1"
                                required
                            >

                            <label
                                class="form-check-label"
                                for="confirm-delete"
                            >

                                I understand that my account and
                                associated data will be permanently deleted.

                            </label>

                        </div>

                        <button
                            type="submit"
                            class="btn btn-danger px-4 py-2"
                        >

                            Delete my account

                        </button>

                    </form>

                </div>

            </section>

            <p class="small text-body-secondary">

                For more information about how we process your data,
                please read our

                <a href="datenschutz.php">
                    privacy policy
                </a>.

            </p>

        </div>

    </main>

    <?php require "footer.php"; ?>

    <script>

        const deleteForm =
            document.getElementById("delete-account-form");

        // Require final confirmation before account deletion.
        deleteForm.addEventListener("submit", event => {

            const confirmed = window.confirm(
                "Are you sure you want to permanently delete " +
                "your SkillSwap account? This cannot be undone."
            );

            if (!confirmed) {

                event.preventDefault();

            } else {

                const button =
                    deleteForm.querySelector(
                        'button[type="submit"]'
                    );

                button.disabled = true;
                button.textContent = "Deleting account...";

            }
        });

    </script>

</body>
</html>
