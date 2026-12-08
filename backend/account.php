
<?php

session_start();

header("Cache-Control: no-store, private");

// Only logged-in users may manage their accounts.
if (empty($_SESSION["user_id"])) {
    header("Location: ../frontend/login.html#login-required");
    exit;
}

// Redirect with an account status message.
function account_error(string $message): void
{
    $_SESSION["account_error"] = $message;

    header("Location: ../frontend/account.php", true, 303);
    exit;
}

// Only accept POST requests.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit;
}

// Check CSRF protection.
$token = $_POST["csrf_token"] ?? "";
$session_token = $_SESSION["account_csrf_token"] ?? "";

if (
    !is_string($token) ||
    $session_token === "" ||
    !hash_equals($session_token, $token)
) {
    account_error("Invalid security token. Please try again.");
}

require_once __DIR__ . "/datenbank.php";
require_once __DIR__ . "/chat_crypto.php";

$user_id = (int) $_SESSION["user_id"];
$action = $_POST["action"] ?? "";

// Retrieve account-related data using prepared statements.
function account_rows(
    mysqli $conn,
    string $sql,
    int ...$ids
): array {

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        str_repeat("i", count($ids)),
        ...$ids
    );

    $stmt->execute();

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    return $rows;
}

$transaction_started = false;

try {

    // DOWNLOAD MY DATA
    if ($action === "export") {

        $conn->begin_transaction(
            MYSQLI_TRANS_START_READ_ONLY |
            MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT
        );

        $transaction_started = true;

        // Export account information without password hashes.
        $account = account_rows(
            $conn,
            "SELECT id, email, user_role,
                    privacy_accepted_at,
                    privacy_policy_version,
                    created_at
             FROM users
             WHERE id = ?",
            $user_id
        );

        if (empty($account)) {
            throw new RuntimeException("Account not found.");
        }

        // Export saved profile information.
        $profile = account_rows(
            $conn,
            "SELECT display_name, bio, city,
                    contact_email, moderation_status, created_at
             FROM profiles
             WHERE user_id = ?",
            $user_id
        );

        // Export offered and wanted skills.
        $skills = account_rows(
            $conn,
            "SELECT s.id AS skill_id, s.name,
                    s.status, us.skill_type
             FROM user_skills AS us
             JOIN skills AS s ON s.id = us.skill_id
             WHERE us.user_id = ?",
            $user_id
        );

        // Export suggested skills.
        $suggested_skills = account_rows(
            $conn,
            "SELECT id, name, status
             FROM skills
             WHERE suggested_by = ?",
            $user_id
        );

        // Export the user's own matching decisions.
        $decisions = account_rows(
            $conn,
            "SELECT to_user_id, decision, created_at
             FROM decisions
             WHERE from_user_id = ?",
            $user_id
        );

        // Export mutual matches.
        $matches = account_rows(
            $conn,
            "SELECT id, user1_id, user2_id, created_at
             FROM matches
             WHERE user1_id = ? OR user2_id = ?",
            $user_id,
            $user_id
        );

        // Export favorites.
        $favorites = account_rows(
            $conn,
            "SELECT favorite_user_id, created_at
             FROM favorites
             WHERE user_id = ?",
            $user_id
        );

        // Export notifications.
        $notifications = account_rows(
            $conn,
            "SELECT match_id, message, is_read, created_at
             FROM notifications
             WHERE user_id = ?",
            $user_id
        );

        // Export message counters.
        $limits = account_rows(
            $conn,
            "SELECT match_id, messages_sent
             FROM chat_message_limits
             WHERE user_id = ?",
            $user_id
        );

        // Export chat messages from authorized matches.
        $stored_messages = account_rows(
            $conn,
            "SELECT msg.id, msg.match_id, msg.sender_id,
                    msg.ciphertext, msg.nonce,
                    msg.is_read, msg.created_at
             FROM messages AS msg
             JOIN matches AS m ON m.id = msg.match_id
             WHERE m.user1_id = ? OR m.user2_id = ?
             ORDER BY msg.id ASC",
            $user_id,
            $user_id
        );

        $messages = [];

        foreach ($stored_messages as $row) {

            $messages[] = [
                "id" => $row["id"],
                "match_id" => $row["match_id"],
                "sender_id" => $row["sender_id"],
                "direction" =>
                    (int) $row["sender_id"] === $user_id
                    ? "sent"
                    : "received",

                "message" => decrypt_chat_message(
                    $row["ciphertext"],
                    $row["nonce"]
                ),

                "is_read" => (bool) $row["is_read"],
                "created_at" => $row["created_at"]
            ];
        }

        $conn->commit();
        $transaction_started = false;

        // Build the personal data export.
        $export = [
            "application" => "SkillSwap",
            "exported_at" => gmdate("c"),
            "account" => $account[0],
            "profile" => $profile[0] ?? null,
            "skills" => $skills,
            "suggested_skills" => $suggested_skills,
            "decisions" => $decisions,
            "matches" => $matches,
            "favorites" => $favorites,
            "notifications" => $notifications,
            "chat_message_limits" => $limits,
            "messages" => $messages
        ];

        $json = json_encode(
            $export,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR
        );

        $filename = "skillswap-my-data-" .
            gmdate("Y-m-d") . ".json";

        header("Content-Type: application/json; charset=utf-8");

        header(
            'Content-Disposition: attachment; filename="' .
            $filename . '"'
        );

        header("X-Content-Type-Options: nosniff");

        echo $json;
        exit;
    }

    // DELETE ACCOUNT
    if ($action === "delete") {

        $password = $_POST["password"] ?? "";

        if (!is_string($password) || $password === "") {
            account_error("Please enter your current password.");
        }

        if (($_POST["confirm_delete"] ?? "") !== "1") {
            account_error("Please confirm account deletion.");
        }

        $conn->begin_transaction();
        $transaction_started = true;

        // Verify the current password and lock the account.
        $stmt = $conn->prepare(
            "SELECT password_hash
             FROM users
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->bind_param("i", $user_id);
        $stmt->execute();

        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (
            !$account ||
            !password_verify(
                $password,
                $account["password_hash"]
            )
        ) {

            $conn->rollback();
            $transaction_started = false;

            account_error("Incorrect password.");
        }

        // Delete only the currently logged-in account.
        // Foreign keys remove associated personal records.
        $stmt = $conn->prepare(
            "DELETE FROM users WHERE id = ?"
        );

        $stmt->bind_param("i", $user_id);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            throw new RuntimeException("Account deletion failed.");
        }

        $stmt->close();

        $conn->commit();
        $transaction_started = false;

        // Clear the login session.
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                "",
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();

        header(
            "Location: ../frontend/login.html#account-deleted",
            true,
            303
        );

        exit;
    }

    account_error("Invalid account action.");

} catch (Throwable $e) {

    if ($transaction_started) {
        $conn->rollback();
    }

    error_log("Account operation: " . $e->getMessage());

    account_error(
        "The operation could not be completed. Please try again."
    );
}
