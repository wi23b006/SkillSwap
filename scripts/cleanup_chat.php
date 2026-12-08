<?php

// Only allow execution from the command line.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require_once __DIR__ . "/../backend/datenbank.php";

const CHAT_RETENTION_DAYS = 30;

$apply = in_array("--apply", $argv, true);

try {

    $days = CHAT_RETENTION_DAYS;

    if ($apply) {

        // Permanently delete expired messages.
        $stmt = $conn->prepare(
            "DELETE FROM messages
             WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)"
        );

        $stmt->bind_param("i", $days);
        $stmt->execute();

        echo "Deleted messages: "
            . $stmt->affected_rows
            . PHP_EOL;

    } else {

        // Preview expired messages without deleting anything.
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS expired
             FROM messages
             WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)"
        );

        $stmt->bind_param("i", $days);
        $stmt->execute();

        $result = $stmt->get_result()->fetch_assoc();

        echo "Retention period: " . $days . " days" . PHP_EOL;
        echo "Expired messages: " . $result["expired"] . PHP_EOL;
        echo "Dry run - no messages deleted." . PHP_EOL;

    }

    $stmt->close();

} catch (Throwable $e) {

    error_log("Chat cleanup: " . $e->getMessage());

    exit(1);
}
