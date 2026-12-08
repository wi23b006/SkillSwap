
<?php

function get_matches($conn, $user_id) {

    // Find all matches and count unread incoming messages.
    $sql = "SELECT m.id, p.user_id, p.display_name,
                   p.city, m.created_at,
                   (
                       SELECT COUNT(*)
                       FROM messages AS msg
                       WHERE msg.match_id = m.id
                       AND msg.sender_id = p.user_id
                       AND msg.is_read = FALSE
                   ) AS unread_count
            FROM matches AS m
            JOIN profiles AS p
                ON p.user_id = IF(
                    m.user1_id = ?,
                    m.user2_id,
                    m.user1_id
                )
            WHERE m.user1_id = ?
               OR m.user2_id = ?
            ORDER BY m.created_at DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $user_id, $user_id, $user_id);
    $stmt->execute();

    // Return all matches with unread message counts.
    $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $matches;
}


// Get a specific match and check access.
function get_match($conn, $user_id, $match_id) {

    $matches = get_matches($conn, $user_id);

    foreach ($matches as $match) {

        if ($match["id"] == $match_id) {
            return $match;
        }
    }

    return null;
}
