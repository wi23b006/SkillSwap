
<?php

session_start();

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/chat.php";

// Return a JSON response.
function chat_response(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Check if the user is logged in.
if (empty($_SESSION["user_id"])) {
    chat_response(["error" => "Login required."], 401);
}

$user_id = (int) $_SESSION["user_id"];
$method = $_SERVER["REQUEST_METHOD"];

// Check CSRF token for requests that change data.
if ($method === "POST") {

    $token = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";
    $session_token = $_SESSION["chat_csrf_token"] ?? "";

    if (
        $session_token === "" ||
        !hash_equals($session_token, $token)
    ) {
        chat_response(["error" => "Invalid security token."], 403);
    }
}

// Release the session lock before database operations.
session_write_close();

if (!in_array($method, ["GET", "POST"], true)) {
    header("Allow: GET, POST");
    chat_response(["error" => "Method not allowed."], 405);
}

require_once __DIR__ . "/datenbank.php";

try {

    // GET: retrieve chat messages.
    if ($method === "GET") {

        $match_id = filter_input(
            INPUT_GET,
            "match_id",
            FILTER_VALIDATE_INT
        );

        if (!$match_id || $match_id < 1) {
            chat_response(["error" => "Invalid match."], 400);
        }

        $messages = get_chat_messages(
            $conn,
            $user_id,
            $match_id
        );

        // Retrieve the user's remaining message allowance.
        $stmt = $conn->prepare(
            "SELECT messages_sent FROM chat_message_limits
             WHERE match_id = ? AND user_id = ?"
        );

        $stmt->bind_param("ii", $match_id, $user_id);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $sent = (int) ($row["messages_sent"] ?? 0);

        chat_response([
            "success" => true,
            "messages" => $messages,
            "remaining" => max(0, CHAT_MESSAGE_LIMIT - $sent)
        ]);
    }

    // POST: send messages or mark messages as read.
    if ($method === "POST") {

        $raw = file_get_contents(
            "php://input",
            false,
            null,
            0,
            16385
        );

        if ($raw === false || strlen($raw) > 16384) {
            chat_response(["error" => "Invalid request size."], 413);
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            chat_response(["error" => "Invalid request."], 400);
        }

        $match_id = filter_var(
            $data["match_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$match_id || $match_id < 1) {
            chat_response(["error" => "Invalid match."], 400);
        }

        $action = $data["action"] ?? "send";

        // Mark received messages as read.
        if ($action === "mark_read") {

            $last_message_id = filter_var(
                $data["last_message_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$last_message_id || $last_message_id < 1) {
                chat_response(
                    ["error" => "Invalid message ID."],
                    400
                );
            }

            mark_chat_messages_read(
                $conn,
                $user_id,
                $match_id,
                $last_message_id
            );

            chat_response(["success" => true]);
        }

        // Reject unsupported actions.
        if ($action !== "send") {
            chat_response(["error" => "Invalid action."], 400);
        }

        // Send a new message.
        $message = $data["message"] ?? null;

        if (!is_string($message)) {
            chat_response(["error" => "Invalid input."], 400);
        }

        send_chat_message(
            $conn,
            $user_id,
            $match_id,
            $message
        );

        chat_response(["success" => true], 201);
    }

} catch (DomainException $e) {

    if ($e->getMessage() === "Message limit reached.") {
        chat_response(["error" => "Message limit reached."], 409);
    }

    chat_response(["error" => "Chat access denied."], 403);

} catch (InvalidArgumentException $e) {

    chat_response(["error" => "Invalid message."], 422);

} catch (Throwable $e) {

    error_log("Chat API: " . $e->getMessage());

    chat_response(["error" => "Internal server error."], 500);
}
