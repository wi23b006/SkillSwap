<?php

session_start();

header("Cache-Control: no-store, private");

require_once __DIR__ . "/../backend/datenbank.php";
require_once __DIR__ . "/../backend/matches.php";

// Only logged-in users can open the chat.
if (!isset($_SESSION["user_id"])) {
    header("Location: login.html#login-required");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

$match_id = filter_input(
    INPUT_GET,
    "match",
    FILTER_VALIDATE_INT
);

// Check if the match belongs to the logged-in user.
$match = $match_id && $match_id > 0
    ? get_match($conn, $user_id, $match_id)
    : null;

if (!$match) {
    header("Location: chats.php#chat-error");
    exit;
}

// Generate a CSRF token for secure chat requests.
if (empty($_SESSION["chat_csrf_token"])) {
    $_SESSION["chat_csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["chat_csrf_token"];

$page = "chats";

$name = htmlspecialchars(
    $match["display_name"],
    ENT_QUOTES,
    "UTF-8"
);

session_write_close();

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Chat with <?= $name ?> - SkillSwap</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link href="css/style.css" rel="stylesheet">

    <style>
        #chat-messages {
            min-height: 300px;
            max-height: 450px;
            overflow-y: auto;
            padding: 8px;
        }

        .message-text {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>

</head>

<body class="bg-body-tertiary d-flex flex-column min-vh-100">

    <?php require "navbar.php"; ?>

    <main class="container py-5">

        <div class="col-lg-8 mx-auto">

            <p>
                <a href="chats.php">Back to my matches</a>
            </p>

            <div class="card">

                <div class="card-body p-4">

                    <h1 class="h4 d-flex align-items-center gap-3 text-break">

                        <span class="avatar" aria-hidden="true">
                            <?= htmlspecialchars(
                                mb_substr($match["display_name"], 0, 1),
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>
                        </span>

                        Chat with <?= $name ?>

                    </h1>

                    <p class="small text-body-secondary mb-0">
                        Messages are stored encrypted.
                    </p>

                    <hr>

                    <div id="chat-messages"
                         role="log"
                         aria-label="Chat messages"
                         aria-live="polite"
                         tabindex="0">

                        <p id="empty-chat"
                           class="text-body-secondary text-center py-4">
                            Loading messages...
                        </p>

                        <ol id="message-list"
                            class="list-unstyled d-flex flex-column gap-3 mb-0">
                        </ol>

                    </div>

                    <hr>

                    <div id="chat-error"
                         class="alert alert-danger"
                         role="alert"
                         hidden>
                    </div>

                    <form id="chat-form" method="POST">

                        <label for="message"
                               class="form-label fw-semibold">
                            Your message
                        </label>

                        <textarea
                            id="message"
                            class="form-control mb-2"
                            rows="3"
                            maxlength="1000"
                            placeholder="Write a message..."
                            required
                            disabled
                        ></textarea>

                        <div class="d-flex justify-content-between
                                    align-items-center flex-wrap gap-2">

                            <span id="remaining-messages"
                                  class="small text-body-secondary">
                                Loading message limit...
                            </span>

                            <button
                                id="send-button"
                                type="submit"
                                class="btn btn-dark px-4 py-2"
                                disabled
                            >
                                Send
                            </button>

                        </div>

                    </form>

                    <noscript>
                        <p class="alert alert-warning mt-3">
                            JavaScript is required to use the chat.
                        </p>
                    </noscript>

                </div>

            </div>

        </div>

    </main>

    <?php require "footer.php"; ?>

    <script>

        const matchId = <?= (int) $match_id ?>;
        const currentUserId = <?= $user_id ?>;

        const otherUserName = <?= json_encode(
            $match["display_name"],
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_INVALID_UTF8_SUBSTITUTE
        ) ?>;

        const csrfToken = <?= json_encode($csrf_token) ?>;

        const apiUrl = "../backend/chat_api.php";

        const form = document.getElementById("chat-form");
        const input = document.getElementById("message");
        const sendButton = document.getElementById("send-button");
        const messageList = document.getElementById("message-list");
        const chatMessages = document.getElementById("chat-messages");
        const emptyChat = document.getElementById("empty-chat");
        const errorBox = document.getElementById("chat-error");
        const remainingLabel = document.getElementById("remaining-messages");

        let remaining = 0;
        let loading = false;
        let sending = false;
        let ready = false;
        let previousMessages = null;

        function showError(message) {
            errorBox.textContent = message;
            errorBox.hidden = false;
        }

        function clearError() {
            errorBox.hidden = true;
            errorBox.textContent = "";
        }

        function updateControls() {

            input.disabled = !ready || remaining <= 0 || sending;

            sendButton.disabled =
                !ready ||
                remaining <= 0 ||
                sending ||
                input.value.trim() === "";

            if (ready) {
                remainingLabel.textContent =
                    remaining + "/20 messages remaining";
            }

            if (ready && remaining === 0) {
                input.placeholder = "Message limit reached.";
            }
        }

        // Display messages without interpreting them as HTML.
        function renderMessages(messages) {

            const snapshot = JSON.stringify(messages);

            if (snapshot === previousMessages) {
                return;
            }

            const firstLoad = previousMessages === null;

            const nearBottom =
                chatMessages.scrollHeight -
                chatMessages.scrollTop -
                chatMessages.clientHeight < 80;

            previousMessages = snapshot;

            messageList.replaceChildren();

            emptyChat.hidden = messages.length > 0;
            emptyChat.textContent = "No messages yet. Say hello!";

            for (const message of messages) {

                const own =
                    Number(message.sender_id) === currentUserId;

                const item = document.createElement("li");

                item.className = own
                    ? "message message-own"
                    : "message";

                const heading = document.createElement("span");

                heading.className =
                    "d-block small fw-semibold mb-1";

                heading.textContent =
                    (own ? "You" : otherUserName) +
                    " · " +
                    message.created_at;

                const content = document.createElement("div");

                content.className = "message-text";
                content.textContent = message.message;

                item.append(heading, content);
                messageList.appendChild(item);
            }

            if (firstLoad || nearBottom) {
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }
        }

        // Mark displayed incoming messages as read.
        async function markMessagesAsRead(messages) {

            if (document.hidden) {
                return;
            }

            const unreadMessages = messages.filter(message =>
                Number(message.sender_id) !== currentUserId &&
                !message.is_read
            );

            if (unreadMessages.length === 0) {
                return;
            }

            // Messages are already sorted by ID.
            const lastMessageId =
                unreadMessages[unreadMessages.length - 1].id;

            try {

                const response = await fetch(apiUrl, {

                    method: "POST",
                    credentials: "same-origin",
                    cache: "no-store",

                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-Token": csrfToken
                    },

                    body: JSON.stringify({
                        action: "mark_read",
                        match_id: matchId,
                        last_message_id: lastMessageId
                    })

                });

                const data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(
                        data.error || "Could not update read status."
                    );
                }

            } catch (error) {

                // Retry during the next automatic refresh.
                console.error("Read status:", error.message);

            }
        }

        // Load messages from the backend.
        async function loadMessages(afterSend = false) {

            if (loading || (sending && !afterSend)) {
                return;
            }

            loading = true;

            try {

                const response = await fetch(
                    apiUrl + "?match_id=" + matchId,
                    {
                        credentials: "same-origin",
                        cache: "no-store"
                    }
                );

                const data = await response.json();

                if (!response.ok) {
                    throw new Error(
                        data.error || "Could not load messages."
                    );
                }

                renderMessages(data.messages);

                remaining = Number(data.remaining);
                ready = true;

                // Only mark messages returned by this request.
                await markMessagesAsRead(data.messages);

            } catch (error) {

                ready = false;

                showError(
                    "Could not load the chat. " + error.message
                );

            } finally {

                loading = false;
                updateControls();

            }
        }

        // Send a new message.
        form.addEventListener("submit", async (event) => {

            event.preventDefault();

            const message = input.value.trim();

            if (
                !message ||
                sending ||
                loading ||
                !ready ||
                remaining <= 0
            ) {
                return;
            }

            sending = true;

            clearError();
            updateControls();

            try {

                const response = await fetch(apiUrl, {

                    method: "POST",
                    credentials: "same-origin",
                    cache: "no-store",

                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-Token": csrfToken
                    },

                    body: JSON.stringify({
                        action: "send",
                        match_id: matchId,
                        message: message
                    })

                });

                const data = await response.json();

                if (!response.ok) {
                    throw new Error(
                        data.error || "Message could not be sent."
                    );
                }

                input.value = "";

                remaining = Math.max(0, remaining - 1);

                await loadMessages(true);

                chatMessages.scrollTop =
                    chatMessages.scrollHeight;

            } catch (error) {

                showError(error.message);

            } finally {

                sending = false;

                updateControls();

                if (!input.disabled) {
                    input.focus();
                }

            }
        });

        input.addEventListener("input", updateControls);

        // Automatically refresh every five seconds.
        setInterval(() => {

            if (!document.hidden) {
                loadMessages();
            }

        }, 5000);

        // Refresh immediately when returning to the tab.
        document.addEventListener("visibilitychange", () => {

            if (!document.hidden) {
                loadMessages();
            }

        });

        loadMessages();

    </script>

</body>
</html>
