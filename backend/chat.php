
<?php

require_once __DIR__ . "/chat_crypto.php";

const CHAT_MESSAGE_LIMIT = 20;
const CHAT_MAX_LENGTH = 1000;

// Check if the user belongs to the match.
function require_chat_access(
    mysqli $conn,
    int $user_id,
    int $match_id,
    bool $lock = false
): void {

    $sql = "SELECT id FROM matches
            WHERE id = ?
            AND (user1_id = ? OR user2_id = ?)";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $match_id, $user_id, $user_id);
    $stmt->execute();

    $allowed = $stmt->get_result()->num_rows === 1;
    $stmt->close();

    if (!$allowed) {
        throw new DomainException("Chat access denied.");
    }
}


// Encrypt and save a message.
function send_chat_message(
    mysqli $conn,
    int $user_id,
    int $match_id,
    string $message
): void {

    $message = trim($message);

    if (
        $message === "" ||
        !mb_check_encoding($message, "UTF-8") ||
        mb_strlen($message, "UTF-8") > CHAT_MAX_LENGTH
    ) {
        throw new InvalidArgumentException("Invalid message.");
    }

    $conn->begin_transaction();

    try {

        // Lock the match to prevent simultaneous sends
        // from bypassing the message limit.
        require_chat_access($conn, $user_id, $match_id, true);

        // Check the persistent message counter.
        $stmt = $conn->prepare(
            "SELECT messages_sent FROM chat_message_limits
             WHERE match_id = ? AND user_id = ?"
        );

        $stmt->bind_param("ii", $match_id, $user_id);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (
            (int) ($row["messages_sent"] ?? 0)
            >= CHAT_MESSAGE_LIMIT
        ) {
            throw new DomainException("Message limit reached.");
        }

        // Encrypt the message.
        $data = encrypt_chat_message($message);

        $ciphertext = $data["ciphertext"];
        $nonce = $data["nonce"];

        // Store only the encrypted message.
        $stmt = $conn->prepare(
            "INSERT INTO messages
             (match_id, sender_id, ciphertext, nonce)
             VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "iiss",
            $match_id,
            $user_id,
            $ciphertext,
            $nonce
        );

        $stmt->execute();
        $stmt->close();

        // Increase the persistent message counter.
        $stmt = $conn->prepare(
            "INSERT INTO chat_message_limits
             (match_id, user_id, messages_sent)
             VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE
             messages_sent = messages_sent + 1"
        );

        $stmt->bind_param("ii", $match_id, $user_id);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

    } catch (Throwable $e) {

        $conn->rollback();
        throw $e;

    }
}


// Retrieve and decrypt messages for an authorized user.
function get_chat_messages(
    mysqli $conn,
    int $user_id,
    int $match_id
): array {

    require_chat_access($conn, $user_id, $match_id);

    $stmt = $conn->prepare(
        "SELECT msg.id, msg.sender_id,
                msg.ciphertext, msg.nonce,
                msg.is_read, msg.created_at
         FROM messages AS msg
         JOIN matches AS m ON m.id = msg.match_id
         WHERE m.id = ?
         AND (m.user1_id = ? OR m.user2_id = ?)
         ORDER BY msg.id ASC"
    );

    $stmt->bind_param("iii", $match_id, $user_id, $user_id);
    $stmt->execute();

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $messages = [];

    foreach ($rows as $row) {

        $messages[] = [
            "id" => (string) $row["id"],
            "sender_id" => (int) $row["sender_id"],
            "message" => decrypt_chat_message(
                $row["ciphertext"],
                $row["nonce"]
            ),
            "is_read" => (bool) $row["is_read"],
            "created_at" => $row["created_at"]
        ];

    }

    return $messages;
}


// Mark received messages as read.
function mark_chat_messages_read(
    mysqli $conn,
    int $user_id,
    int $match_id,
    int $last_message_id
): void {

    require_chat_access($conn, $user_id, $match_id);

    $stmt = $conn->prepare(
        "UPDATE messages AS msg
         JOIN matches AS m ON m.id = msg.match_id
         SET msg.is_read = TRUE
         WHERE msg.match_id = ?
         AND msg.sender_id != ?
         AND msg.id <= ?
         AND msg.is_read = FALSE
         AND (m.user1_id = ? OR m.user2_id = ?)"
    );

    $stmt->bind_param(
        "iiiii",
        $match_id,
        $user_id,
        $last_message_id,
        $user_id,
        $user_id
    );

    $stmt->execute();
    $stmt->close();
}
