<?php

// Load the encryption key from outside the web root.
function get_chat_key(): string
{
    if (!extension_loaded("sodium")) {
        throw new RuntimeException("Sodium is not available.");
    }

    if (str_starts_with(__DIR__, "/home/skillswap/")) {
        $path = "/home/skillswap/skillswap-private/chat-key";
    } else {
        $path = "C:/xampp/skillswap-private/chat-key";
    }

    if (!is_readable($path)) {
        throw new RuntimeException("Chat encryption key unavailable.");
    }

    $hex = file_get_contents($path);

    if ($hex === false || !preg_match('/\A[0-9a-fA-F]{64}\z/', $hex)) {
        throw new RuntimeException("Invalid chat encryption key.");
    }

    return hex2bin($hex);
}

// Encrypt a message before storing it in the database.
function encrypt_chat_message(string $message): array
{
    $key = get_chat_key();
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

    try {
        $ciphertext = sodium_crypto_secretbox(
            $message,
            $nonce,
            $key
        );

        return [
            "ciphertext" => $ciphertext,
            "nonce" => $nonce
        ];
    } finally {
        sodium_memzero($key);
    }
}

// Decrypt and authenticate a stored message.
function decrypt_chat_message(
    string $ciphertext,
    string $nonce
): string {
    $key = get_chat_key();

    try {
        $message = sodium_crypto_secretbox_open(
            $ciphertext,
            $nonce,
            $key
        );

        if ($message === false) {
            throw new RuntimeException("Message decryption failed.");
        }

        return $message;
    } finally {
        sodium_memzero($key);
    }
}
