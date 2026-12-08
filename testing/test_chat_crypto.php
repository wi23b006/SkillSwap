
<?php

require_once __DIR__ . "/../backend/chat_crypto.php";

$original = "Hello SkillSwap";

$data = encrypt_chat_message($original);

// Test correct encryption and decryption.
$decrypted = decrypt_chat_message(
    $data["ciphertext"],
    $data["nonce"]
);

if ($original !== $decrypted) {
    exit("FAILED: Encryption and decryption");
}

echo "PASSED: Encryption and decryption" . PHP_EOL;

// Test unique nonces.
$second = encrypt_chat_message($original);

if ($data["nonce"] === $second["nonce"]) {
    exit("FAILED: Unique nonce");
}

echo "PASSED: Unique nonce" . PHP_EOL;

// Manipulate the encrypted message.
$tampered = $data["ciphertext"];
$tampered[0] = chr(ord($tampered[0]) ^ 1);

try {

    decrypt_chat_message($tampered, $data["nonce"]);

    exit("FAILED: Manipulated ciphertext accepted");

} catch (RuntimeException $e) {

    if ($e->getMessage() !== "Message decryption failed.") {
        throw $e;
    }

    echo "PASSED: Manipulated ciphertext rejected" . PHP_EOL;
}

// Manipulate the nonce.
$wrong_nonce = $data["nonce"];
$wrong_nonce[0] = chr(ord($wrong_nonce[0]) ^ 1);

try {

    decrypt_chat_message(
        $data["ciphertext"],
        $wrong_nonce
    );

    exit("FAILED: Manipulated nonce accepted");

} catch (RuntimeException $e) {

    if ($e->getMessage() !== "Message decryption failed.") {
        throw $e;
    }

    echo "PASSED: Manipulated nonce rejected" . PHP_EOL;
}

echo PHP_EOL . "ALL CRYPTO TESTS PASSED" . PHP_EOL;
