<?php

session_start();

if (empty($_SESSION["user_id"])) {
    header("Location: ../frontend/login.html#login-required");
    exit;
}

require_once __DIR__ . "/datenbank.php";

// Check if the logged-in user is an admin.
$user_id = (int) $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT user_role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || $user["user_role"] !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit;
}

// Check the security token.
$token = $_POST["csrf_token"] ?? "";

if (empty($_SESSION["admin_csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["admin_csrf_token"], $token)) {
    http_response_code(403);
    exit("Invalid security token.");
}

$profile_id = filter_var($_POST["profile_id"] ?? null, FILTER_VALIDATE_INT);
$status = $_POST["status"] ?? "";

if (!$profile_id || $profile_id < 1 ||
    !in_array($status, ["visible", "hidden"], true)) {
    http_response_code(400);
    exit("Invalid profile or status.");
}

// Update normal user profiles only.
$stmt = $conn->prepare(
    "UPDATE profiles p
     JOIN users u ON u.id = p.user_id
     SET p.moderation_status = ?
     WHERE p.id = ? AND u.user_role = 'user'"
);

$stmt->bind_param("si", $status, $profile_id);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    $_SESSION["admin_message"] = "Profile visibility updated.";
} else {
    $_SESSION["admin_message"] = "No profile was changed.";
}

$stmt->close();

header("Location: ../frontend/admin.php", true, 303);
exit;