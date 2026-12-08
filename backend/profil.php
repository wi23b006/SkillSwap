
<?php

session_start();

// Only logged-in users can save a profile.
if (!isset($_SESSION["user_id"])) {
    header("Location: ../frontend/login.html#login-required");
    exit;
}

// Redirect back to the profile with a status message.
function profile_redirect(string $type, string $message): void
{
    $_SESSION["profile_flash"] = [
        "type" => $type,
        "message" => $message
    ];

    header("Location: ../frontend/profil.php", true, 303);
    exit;
}

// Only accept POST requests.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../frontend/profil.php");
    exit;
}

// Check the CSRF token.
$token = $_POST["csrf_token"] ?? "";
$session_token = $_SESSION["profile_csrf_token"] ?? "";

if (
    !is_string($token) ||
    $session_token === "" ||
    !hash_equals($session_token, $token)
) {
    profile_redirect(
        "danger",
        "Invalid security token. Please try again."
    );
}

require_once __DIR__ . "/datenbank.php";

$user_id = (int) $_SESSION["user_id"];

// Validate a profile text field.
function profile_text(string $field, int $max_length): string
{
    $value = $_POST[$field] ?? "";

    if (!is_string($value)) {
        throw new InvalidArgumentException("Invalid profile data.");
    }

    $value = trim($value);

    if (
        !mb_check_encoding($value, "UTF-8") ||
        mb_strlen($value, "UTF-8") > $max_length
    ) {
        throw new InvalidArgumentException(
            "One of your profile fields is too long or invalid."
        );
    }

    return $value;
}

// Validate selected skill IDs.
function profile_skill_ids($values): array
{
    if (!is_array($values) || count($values) > 1000) {
        throw new InvalidArgumentException("Invalid skill selection.");
    }

    $ids = [];

    foreach ($values as $value) {

        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("Invalid skill.");
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            throw new InvalidArgumentException("Invalid skill.");
        }

        $ids[] = $id;
    }

    return array_values(array_unique($ids));
}

$transaction_started = false;

try {

    // Read and validate all profile fields.
    $name = profile_text("display_name", 100);
    $city = profile_text("city", 100);
    $bio = profile_text("bio", 2000);

    if ($name === "") {
        throw new InvalidArgumentException(
            "Please enter a valid display name."
        );
    }

    // Read both skill selections.
    $offered = profile_skill_ids(
        $_POST["offered_skills"] ?? []
    );

    $wanted = profile_skill_ids(
        $_POST["wanted_skills"] ?? []
    );

    // Save profile and skills in one transaction.
    $conn->begin_transaction();
    $transaction_started = true;

    // Lock the user to serialize profile updates.
    $stmt = $conn->prepare(
        "SELECT id FROM users
         WHERE id = ?
         FOR UPDATE"
    );

    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $user_exists = $stmt->get_result()->num_rows === 1;
    $stmt->close();

    if (!$user_exists) {
        throw new RuntimeException("User not found.");
    }

    // Load approved skills from the catalogue.
    $result = $conn->query(
        "SELECT id FROM skills
         WHERE status = 'approved'
         LOCK IN SHARE MODE"
    );

    $approved = [];

    while ($row = $result->fetch_assoc()) {
        $approved[] = (int) $row["id"];
    }

    // Only approved skills may be selected.
    foreach (array_merge($offered, $wanted) as $skill_id) {

        if (!in_array($skill_id, $approved, true)) {
            throw new InvalidArgumentException(
                "One of your selected skills is not available."
            );
        }
    }

    // Create or update the profile.
    $stmt = $conn->prepare(
        "INSERT INTO profiles
         (user_id, display_name, bio, city)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
         display_name = VALUES(display_name),
         bio = VALUES(bio),
         city = VALUES(city)"
    );

    $stmt->bind_param(
        "isss",
        $user_id,
        $name,
        $bio,
        $city
    );

    $stmt->execute();
    $stmt->close();

    // Remove previous approved skill selections.
    $stmt = $conn->prepare(
        "DELETE us FROM user_skills AS us
         JOIN skills AS s ON s.id = us.skill_id
         WHERE us.user_id = ?
         AND s.status = 'approved'"
    );

    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();

    // Save the current skill selections.
    $stmt = $conn->prepare(
        "INSERT INTO user_skills
         (user_id, skill_id, skill_type)
         VALUES (?, ?, ?)"
    );

    $skill_id = 0;
    $skill_type = "";

    $stmt->bind_param(
        "iis",
        $user_id,
        $skill_id,
        $skill_type
    );

    // Save offered skills.
    $skill_type = "offered";

    foreach ($offered as $skill_id) {
        $stmt->execute();
    }

    // Save wanted skills.
    $skill_type = "wanted";

    foreach ($wanted as $skill_id) {
        $stmt->execute();
    }

    $stmt->close();

    // Confirm all changes together.
    $conn->commit();
    $transaction_started = false;

    profile_redirect(
        "success",
        "Profile saved successfully!"
    );

} catch (InvalidArgumentException $e) {

    if ($transaction_started) {
        $conn->rollback();
    }

    profile_redirect("danger", $e->getMessage());

} catch (Throwable $e) {

    if ($transaction_started) {
        $conn->rollback();
    }

    error_log("Profile save: " . $e->getMessage());

    profile_redirect(
        "danger",
        "Your profile could not be saved. Please try again."
    );
}
