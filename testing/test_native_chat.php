
<?php

// Only allow this test in the local CLI environment.
if (PHP_SAPI !== "cli" || PHP_OS_FAMILY !== "Windows") {
    exit(1);
}

require_once __DIR__ . "/../backend/datenbank.php";
require_once __DIR__ . "/../backend/chat.php";

function check_test(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException("FAILED: " . $name);
    }

    echo "PASSED: " . $name . PHP_EOL;
}

function expect_denied(callable $action, string $expected): bool
{
    try {
        $action();
    } catch (DomainException $e) {
        return $e->getMessage() === $expected;
    }

    return false;
}

// Ensure that we are using the local database.
$database = $conn->query("SELECT DATABASE()")->fetch_row()[0];

if ($database !== "skillswap") {
    exit("Wrong database.");
}

$test_users = [];

try {

    // Create three temporary test users.
    $prefix = bin2hex(random_bytes(8));
    $password = password_hash(
        bin2hex(random_bytes(32)),
        PASSWORD_DEFAULT
    );

    $stmt = $conn->prepare(
        "INSERT INTO users
         (email, password_hash, privacy_accepted_at,
          privacy_policy_version)
         VALUES (?, ?, NOW(), 'test')"
    );

    for ($i = 1; $i <= 3; $i++) {
        $email = "chat-test-$prefix-$i@example.invalid";

        $stmt->bind_param("ss", $email, $password);
        $stmt->execute();

        $test_users[] = (int) $conn->insert_id;
    }

    $stmt->close();

    [$user1, $user2, $outsider] = $test_users;

    // Create a temporary match.
    $stmt = $conn->prepare(
        "INSERT INTO matches (user1_id, user2_id)
         VALUES (?, ?)"
    );

    $stmt->bind_param("ii", $user1, $user2);
    $stmt->execute();

    $match_id = (int) $conn->insert_id;
    $stmt->close();

    // Test message sending.
    $original = "Hello SkillSwap!";

    send_chat_message(
        $conn, $user1, $match_id, $original
    );

    // Test message retrieval and decryption.
    $messages = get_chat_messages(
        $conn, $user2, $match_id
    );

    check_test(
        count($messages) === 1 &&
        $messages[0]["message"] === $original,
        "Message sending and retrieval"
    );

    // Verify encrypted database storage.
    $stmt = $conn->prepare(
        "SELECT ciphertext, nonce FROM messages
         WHERE match_id = ?"
    );

    $stmt->bind_param("i", $match_id);
    $stmt->execute();

    $stored = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    check_test(
        $stored !== null &&
        $stored["ciphertext"] !== $original &&
        strlen($stored["nonce"]) === 24 &&
        decrypt_chat_message(
            $stored["ciphertext"],
            $stored["nonce"]
        ) === $original,
        "Encrypted database storage"
    );

    // Test unauthorized reading.
    check_test(
        expect_denied(
            fn() => get_chat_messages(
                $conn, $outsider, $match_id
            ),
            "Chat access denied."
        ),
        "Unauthorized reading blocked"
    );

    // Test unauthorized sending.
    check_test(
        expect_denied(
            fn() => send_chat_message(
                $conn, $outsider, $match_id, "Unauthorized"
            ),
            "Chat access denied."
        ),
        "Unauthorized sending blocked"
    );

    // Send 19 additional messages.
    for ($i = 2; $i <= 20; $i++) {
        send_chat_message(
            $conn, $user1, $match_id, "Message $i"
        );
    }

    check_test(
        count(get_chat_messages(
            $conn, $user1, $match_id
        )) === 20,
        "20 messages allowed"
    );

    // The 21st message must be rejected.
    check_test(
        expect_denied(
            fn() => send_chat_message(
                $conn, $user1, $match_id, "Message 21"
            ),
            "Message limit reached."
        ),
        "21st message blocked"
    );

    // The second user has an independent limit.
    send_chat_message(
        $conn, $user2, $match_id, "Reply"
    );

    check_test(
        count(get_chat_messages(
            $conn, $user2, $match_id
        )) === 21,
        "Independent message limit per user"
    );

    echo PHP_EOL . "ALL TESTS PASSED" . PHP_EOL;

} finally {

    // Remove only the temporary test users.
    // Related matches and messages are removed by
    // ON DELETE CASCADE.

    $stmt = $conn->prepare(
        "DELETE FROM users WHERE id = ?"
    );

    foreach ($test_users as $id) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
    }

    $stmt->close();

    echo "Temporary test data removed." . PHP_EOL;
}
