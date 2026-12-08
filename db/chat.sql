-- Encrypted chat messages
CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    sender_id INT NOT NULL,
    ciphertext BLOB NOT NULL,
    nonce BINARY(24) NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (match_id)
        REFERENCES matches(id) ON DELETE CASCADE,

    FOREIGN KEY (sender_id)
        REFERENCES users(id) ON DELETE CASCADE,

    INDEX idx_match_messages (match_id, id),
    INDEX idx_message_retention (created_at)
);

-- Persistent message limit per user and match
CREATE TABLE IF NOT EXISTS chat_message_limits (
    match_id INT NOT NULL,
    user_id INT NOT NULL,
    messages_sent INT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (match_id, user_id),

    FOREIGN KEY (match_id)
        REFERENCES matches(id) ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE,

    CHECK (messages_sent <= 20)
);
