
<?php

session_start();

header("Cache-Control: no-store, private");

// Check whether this is an unread count request.
$unread_request = isset($_GET["unread"]);

// Only allow logged-in users.
if (!isset($_SESSION["user_id"])) {

    if ($unread_request) {
        header("Content-Type: application/json; charset=utf-8");
        http_response_code(401);
        echo json_encode(["error" => "Login required."]);
        exit;
    }

    header("Location: login.html#login-required");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

session_write_close();

require_once __DIR__ . "/../backend/datenbank.php";
require_once __DIR__ . "/../backend/matches.php";

$page = "chats";

$matches = get_matches($conn, $user_id);

// Return unread message counts for automatic refresh.
if ($unread_request) {

    header("Content-Type: application/json; charset=utf-8");
    header("X-Content-Type-Options: nosniff");

    $counts = [];

    foreach ($matches as $match) {

        $counts[] = [
            "match_id" => (int) $match["id"],
            "unread_count" => (int) $match["unread_count"]
        ];

    }

    echo json_encode([
        "success" => true,
        "counts" => $counts
    ]);

    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>My matches - SkillSwap</title>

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

            <h1 class="fw-semibold">My matches</h1>

            <p class="text-body-secondary mb-4">
                Choose a match to open the chat.
            </p>

            <div class="card overflow-hidden">

                <!-- No matches yet -->
                <?php if (count($matches) == 0): ?>

                    <div class="card-body p-5 text-center">

                        <h2 class="h4">No matches yet</h2>

                        <p class="text-body-secondary">
                            Like someone. If they like you too,
                            they will appear here.
                        </p>

                        <a href="match.php" class="btn btn-dark">
                            Discover people
                        </a>

                    </div>

                <?php endif; ?>

                <!-- Show real matches -->
                <?php foreach ($matches as $match): ?>

                    <?php
                    $unread = (int) $match["unread_count"];
                    ?>

                    <div class="p-4 border-bottom d-flex
                                align-items-center gap-3">

                        <span class="avatar" aria-hidden="true">

                            <?= htmlspecialchars(
                                mb_substr(
                                    $match["display_name"], 0, 1
                                ),
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </span>

                        <span class="flex-grow-1 text-break">

                            <span class="d-block fw-semibold">

                                <?= htmlspecialchars(
                                    $match["display_name"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>

                            </span>

                            <span class="d-block text-body-secondary small">

                                Matched on <?= date(
                                    "d M Y",
                                    strtotime($match["created_at"])
                                ) ?>

                            </span>

                            <!-- Unread message notification -->
                            <span
                                class="d-block small text-danger fw-semibold"
                                data-unread-match="<?= (int) $match["id"] ?>"
                                aria-live="polite"
                            ><?= $unread > 0
                                ? $unread . (
                                    $unread === 1
                                    ? " unread message"
                                    : " unread messages"
                                )
                                : "" ?></span>

                        </span>

                        <!-- Open the chat -->
                        <a href="chat.php?match=<?= (int) $match["id"] ?>"
                           class="btn btn-dark btn-sm">

                            Open chat

                        </a>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </main>

    <?php require "footer.php"; ?>

    <script>

        let loading = false;
        let pollingStopped = false;

        // Update unread message notifications.
        async function refreshUnreadMessages() {

            if (loading || document.hidden || pollingStopped) {
                return;
            }

            loading = true;

            try {

                const response = await fetch(
                    "chats.php?unread=1",
                    {
                        credentials: "same-origin",
                        cache: "no-store"
                    }
                );

                if (response.status === 401) {
                    pollingStopped = true;
                    return;
                }

                if (!response.ok) {
                    throw new Error(
                        "Could not load unread message counts."
                    );
                }

                const data = await response.json();

                if (!data.success) {
                    return;
                }

                for (const match of data.counts) {

                    const element = document.querySelector(
                        '[data-unread-match="' +
                        Number(match.match_id) +
                        '"]'
                    );

                    if (!element) {
                        continue;
                    }

                    const count = Number(match.unread_count);

                    const label = count > 0
                        ? count + (
                            count === 1
                            ? " unread message"
                            : " unread messages"
                        )
                        : "";

                    if (element.textContent !== label) {
                        element.textContent = label;
                    }

                }

            } catch (error) {

                console.error(
                    "Unread notifications:",
                    error.message
                );

            } finally {

                loading = false;

            }
        }

        // Refresh notifications every five seconds.
        setInterval(refreshUnreadMessages, 5000);

        // Refresh when returning to the browser tab.
        document.addEventListener("visibilitychange", () => {

            if (!document.hidden) {
                refreshUnreadMessages();
            }

        });

        // Refresh when returning to the page.
        window.addEventListener(
            "pageshow",
            refreshUnreadMessages
        );

    </script>

</body>
</html>
