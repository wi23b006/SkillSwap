
<?php

session_start();

header("Cache-Control: no-store, private");

// Only logged-in users can access their profile.
if (!isset($_SESSION["user_id"])) {
    header("Location: login.html#login-required");
    exit;
}

require_once __DIR__ . "/../backend/datenbank.php";

$page = "profil";
$user_id = (int) $_SESSION["user_id"];

// Generate a CSRF token for profile updates.
if (empty($_SESSION["profile_csrf_token"])) {
    $_SESSION["profile_csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["profile_csrf_token"];

// Retrieve the confirmation or error message.
$flash = $_SESSION["profile_flash"] ?? null;
unset($_SESSION["profile_flash"]);

// Escape dynamic HTML content.
function escape_profile($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

// Load account information.
$stmt = $conn->prepare(
    "SELECT email FROM users WHERE id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$account = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$account) {
    header("Location: ../backend/logout.php");
    exit;
}

// Load saved profile information.
$stmt = $conn->prepare(
    "SELECT display_name, bio, city
     FROM profiles
     WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$profile = $stmt->get_result()->fetch_assoc() ?? [];
$stmt->close();

// Load the user's saved skills.
$stmt = $conn->prepare(
    "SELECT s.id, s.name, s.status, us.skill_type
     FROM user_skills AS us
     JOIN skills AS s ON s.id = us.skill_id
     WHERE us.user_id = ?
     ORDER BY s.name"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$skills = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Separate offered and wanted skills.
$selected = [
    "offered" => [],
    "wanted" => []
];

$saved_skills = [
    "offered" => [],
    "wanted" => []
];

foreach ($skills as $skill) {

    $type = $skill["skill_type"];

    if ($skill["status"] === "approved") {
        $selected[$type][] = (int) $skill["id"];
    }

    $saved_skills[$type][] = $skill;
}

// Existing skill catalogue categories.
$categories = [
    "Programming & IT" => [
        "Python",
        "JavaScript",
        "HTML & CSS",
        "SQL",
        "Git & GitHub"
    ],

    "Languages" => [
        "English Conversation",
        "German Conversation",
        "Spanish Conversation",
        "French Conversation",
        "Italian Conversation"
    ],

    "Design & Creativity" => [
        "Graphic Design",
        "UI/UX Design",
        "Photography",
        "Video Editing",
        "Drawing"
    ],

    "Music" => [
        "Guitar",
        "Piano",
        "Singing",
        "Music Production",
        "Music Theory"
    ],

    "Business & Office" => [
        "Microsoft Excel",
        "PowerPoint",
        "Public Speaking",
        "Project Management",
        "CV & Interview Skills"
    ],

    "Everyday & Lifestyle" => [
        "Cooking",
        "Baking",
        "Fitness Training",
        "Yoga",
        "Gardening"
    ]
];

// Prepare the skill catalogue.
$groups = [];

foreach ($categories as $category => $names) {
    $groups[$category] = [];
}

$groups["Other"] = [];

// Load all approved skills.
$result = $conn->query(
    "SELECT id, name
     FROM skills
     WHERE status = 'approved'
     ORDER BY name"
);

while ($skill = $result->fetch_assoc()) {

    $group = "Other";

    foreach ($categories as $category => $names) {

        if (in_array($skill["name"], $names, true)) {
            $group = $category;
            break;
        }
    }

    $groups[$group][] = $skill;
}

$display_name = $profile["display_name"] ?? "";
$has_profile = $display_name !== "";

session_write_close();

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>My profile - SkillSwap</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link href="css/style.css" rel="stylesheet">

    <style>

        .profile-bio {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .profile-avatar {
            width: 64px;
            height: 64px;
            font-size: 1.5rem;
        }

        .skill-catalogue {
            max-height: 340px;
            overflow-y: auto;
        }

        .skill-option {
            cursor: pointer;
        }

        .skill-option:hover {
            background-color: #f8f9fa;
        }

        .skill-details summary {
            cursor: pointer;
        }

        .skill-details summary:focus-visible {
            outline: 3px solid #212529;
            outline-offset: 3px;
        }

        .form-check-input:focus-visible {
            outline: 2px solid #212529;
            outline-offset: 2px;
        }

        .unsaved-indicator {
            color: #854d0e;
        }

    </style>

</head>

<body class="bg-body-tertiary d-flex flex-column min-vh-100">

    <?php require "navbar.php"; ?>

    <main class="container py-5">

        <!-- Personal greeting -->
        <h1 class="fw-semibold text-break">

            <?php if ($has_profile): ?>

                Hi, <?= escape_profile($display_name) ?>!

            <?php else: ?>

                Welcome to SkillSwap!

            <?php endif; ?>

        </h1>

        <p class="text-body-secondary mb-4">
            Manage your profile and the skills you want to exchange.
        </p>

        <!-- Save confirmation or error message -->
        <?php if ($flash): ?>

            <?php
            $success = ($flash["type"] ?? "") === "success";
            ?>

            <div
                class="alert alert-<?= $success ? "success" : "danger" ?>"
                role="<?= $success ? "status" : "alert" ?>"
            >

                <strong>
                    <?= escape_profile($flash["message"] ?? "") ?>
                </strong>

            </div>

        <?php endif; ?>

        <!-- Saved profile overview -->
        <?php if ($has_profile): ?>

            <section
                class="card mb-4"
                aria-labelledby="profile-overview-title"
            >

                <div class="card-body p-4">

                    <div class="d-flex justify-content-between
                                align-items-center flex-wrap gap-2 mb-4">

                        <h2 id="profile-overview-title"
                            class="h4 mb-0">

                            My profile overview

                        </h2>

                        <span class="badge text-bg-success">
                            Saved profile
                        </span>

                    </div>

                    <div class="d-flex align-items-center gap-3 mb-4">

                        <span class="avatar profile-avatar"
                              aria-hidden="true">

                            <?= escape_profile(
                                mb_strtoupper(
                                    mb_substr($display_name, 0, 1)
                                )
                            ) ?>

                        </span>

                        <div class="text-break">

                            <h3 class="h4 mb-1">

                                <?= escape_profile($display_name) ?>

                            </h3>

                            <p class="text-body-secondary mb-0">

                                <?= escape_profile(
                                    !empty($profile["city"])
                                    ? $profile["city"]
                                    : "No location specified"
                                ) ?>

                            </p>

                        </div>

                    </div>

                    <div class="row g-4">

                        <div class="col-md-6">

                            <h3 class="h6">About me</h3>

                            <p class="profile-bio mb-0"><?= escape_profile(
                                !empty($profile["bio"])
                                ? $profile["bio"]
                                : "No biography added yet."
                            ) ?></p>

                        </div>

                        <div class="col-md-6">

                            <h3 class="h6">Account email</h3>

                            <p class="text-break mb-1">

                                <?= escape_profile($account["email"]) ?>

                            </p>

                            <p class="small text-body-secondary mb-0">
                                Private — only visible to you
                                on this page.
                            </p>

                        </div>

                    </div>

                    <hr class="my-4">

                    <div class="row g-4">

                        <?php foreach (["offered", "wanted"] as $type): ?>

                            <div class="col-md-6">

                                <h3 class="h6">

                                    <span class="dot dot-<?= $type ?>"
                                          aria-hidden="true"></span>

                                    <?= $type === "offered"
                                        ? "Skills I can offer"
                                        : "Skills I want to learn" ?>

                                </h3>

                                <div class="d-flex flex-wrap gap-2">

                                    <?php if (empty($saved_skills[$type])): ?>

                                        <span class="small text-body-secondary">
                                            No skills selected yet.
                                        </span>

                                    <?php endif; ?>

                                    <?php foreach ($saved_skills[$type] as $skill): ?>

                                        <span class="chip chip-small chip-<?= $type ?>">

                                            <?= escape_profile($skill["name"]) ?>

                                            <?php if ($skill["status"] !== "approved"): ?>

                                                (Pending)

                                            <?php endif; ?>

                                        </span>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- One form for profile information AND skills -->
        <form
            id="profile-form"
            action="../backend/profil.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escape_profile($csrf_token) ?>"
            >

            <div class="row g-4">

                <!-- Left: profile information -->
                <div class="col-lg-4">

                    <div class="card h-100">

                        <div class="card-body p-4">

                            <h2 class="h4 mb-4">
                                Profile information
                            </h2>

                            <div class="mb-3">

                                <label for="email"
                                       class="form-label fw-semibold">

                                    Email address

                                </label>

                                <input
                                    type="email"
                                    id="email"
                                    class="form-control bg-body-tertiary"
                                    value="<?= escape_profile($account["email"]) ?>"
                                    readonly
                                >

                                <div class="form-text">
                                    Your private login email.
                                </div>

                            </div>

                            <div class="mb-3">

                                <label for="name"
                                       class="form-label fw-semibold">

                                    Display name

                                </label>

                                <input
                                    type="text"
                                    id="name"
                                    name="display_name"
                                    class="form-control"
                                    placeholder="Your name"
                                    maxlength="100"
                                    pattern=".*\S.*"
                                    value="<?= escape_profile($display_name) ?>"
                                    required
                                >

                            </div>

                            <div class="mb-3">

                                <label for="city"
                                       class="form-label fw-semibold">

                                    City / region (optional)

                                </label>

                                <input
                                    type="text"
                                    id="city"
                                    name="city"
                                    class="form-control"
                                    placeholder="City / region"
                                    maxlength="100"
                                    value="<?= escape_profile(
                                        $profile["city"] ?? ""
                                    ) ?>"
                                >

                            </div>

                            <div class="mb-3">

                                <label for="bio"
                                       class="form-label fw-semibold">

                                    Bio

                                </label>

                                <textarea
                                    id="bio"
                                    name="bio"
                                    class="form-control"
                                    rows="5"
                                    maxlength="2000"
                                    placeholder="Tell others what you can share or learn"
                                ><?= escape_profile(
                                    $profile["bio"] ?? ""
                                ) ?></textarea>

                                <div class="form-text">
                                    Maximum 2,000 characters.
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- Right: skill selection -->
                <div class="col-lg-8">

                    <div class="card h-100">

                        <div class="card-body p-4">

                            <h2 class="h4 mb-2">My skills</h2>

                            <p class="text-body-secondary small mb-4">

                                Select as many skills as you like.
                                Your profile information will stay
                                unchanged while you select skills.

                            </p>

                            <?php foreach (["offered", "wanted"] as $type): ?>

                                <?php if ($type === "wanted"): ?>

                                    <hr class="my-4">

                                <?php endif; ?>

                                <h3 class="h5">

                                    <span class="dot dot-<?= $type ?>"
                                          aria-hidden="true"></span>

                                    <?= $type === "offered"
                                        ? "Skills I can offer"
                                        : "Skills I want to learn" ?>

                                </h3>

                                <!-- Live selected skill preview -->
                                <div
                                    id="<?= $type ?>-preview"
                                    class="d-flex flex-wrap gap-2 my-3"
                                >

                                    <?php foreach ($saved_skills[$type] as $skill): ?>

                                        <?php if ($skill["status"] === "approved"): ?>

                                            <span class="chip chip-small chip-<?= $type ?>">

                                                <?= escape_profile($skill["name"]) ?>

                                            </span>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                </div>

                                <!-- Expandable catalogue -->
                                <details class="skill-details mb-3">

                                    <summary class="btn btn-<?= $type ?> rounded-pill">

                                        <?= $type === "offered"
                                            ? "Choose offered skills"
                                            : "Choose wanted skills" ?>

                                    </summary>

                                    <div class="skill-catalogue border
                                                rounded p-3 mt-3">

                                        <div class="row g-4">

                                            <?php foreach ($groups as $category => $catalogue_skills): ?>

                                                <?php if (empty($catalogue_skills)) continue; ?>

                                                <fieldset class="col-md-6">

                                                    <legend class="h6 mb-2">

                                                        <?= escape_profile($category) ?>

                                                    </legend>

                                                    <div class="list-group">

                                                        <?php foreach ($catalogue_skills as $skill): ?>

                                                            <label class="list-group-item skill-option">

                                                                <input
                                                                    type="checkbox"
                                                                    class="form-check-input radio-<?= $type ?> me-2 skill-checkbox"
                                                                    name="<?= $type ?>_skills[]"
                                                                    value="<?= (int) $skill["id"] ?>"
                                                                    data-type="<?= $type ?>"
                                                                    data-name="<?= escape_profile($skill["name"]) ?>"
                                                                    <?= in_array(
                                                                        (int) $skill["id"],
                                                                        $selected[$type],
                                                                        true
                                                                    ) ? "checked" : "" ?>
                                                                >

                                                                <?= escape_profile($skill["name"]) ?>

                                                            </label>

                                                        <?php endforeach; ?>

                                                    </div>

                                                </fieldset>

                                            <?php endforeach; ?>

                                        </div>

                                    </div>

                                </details>

                                <p
                                    id="<?= $type ?>-count"
                                    class="small text-body-secondary"
                                >

                                    <?= count($selected[$type]) ?>
                                    skills selected

                                </p>

                            <?php endforeach; ?>

                            <div class="bg-body-tertiary rounded p-3 mt-4">

                                <p class="fw-semibold mb-1">
                                    Privacy note
                                </p>

                                <p class="small text-body-secondary mb-0">

                                    Your profile and skills are used
                                    for matching. Your login email
                                    is not displayed on other profiles.

                                </p>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- Save everything together -->
                <div class="col-12">

                    <div class="card">

                        <div class="card-body p-4 d-flex flex-wrap
                                    justify-content-between
                                    align-items-center gap-3">

                            <div>

                                <p class="fw-semibold mb-1">
                                    Save your profile
                                </p>

                                <p id="save-status"
                                   class="small text-body-secondary mb-0"
                                   role="status">

                                    Save your profile information
                                    and skills together.

                                </p>

                            </div>

                            <button
                                type="submit"
                                class="btn btn-dark px-5 py-2"
                            >

                                Save profile

                            </button>

                        </div>

                    </div>

                </div>

            </div>

        </form>

    </main>

    <?php require "footer.php"; ?>

    <script>

        const profileForm =
            document.getElementById("profile-form");

        const saveStatus =
            document.getElementById("save-status");

        const skillCheckboxes =
            document.querySelectorAll(".skill-checkbox");

        let hasUnsavedChanges = false;

        // Show selected skills without reloading the page.
        function updateSkillPreview(type) {

            const preview =
                document.getElementById(type + "-preview");

            const counter =
                document.getElementById(type + "-count");

            const selectedSkills = Array.from(skillCheckboxes)
                .filter(checkbox =>
                    checkbox.dataset.type === type &&
                    checkbox.checked
                );

            preview.replaceChildren();

            counter.textContent =
                selectedSkills.length +
                (selectedSkills.length === 1
                    ? " skill selected"
                    : " skills selected");

            if (selectedSkills.length === 0) {

                const empty = document.createElement("span");

                empty.className =
                    "small text-body-secondary";

                empty.textContent =
                    "No skills selected yet.";

                preview.appendChild(empty);

                return;
            }

            selectedSkills.forEach(checkbox => {

                const chip = document.createElement("span");

                chip.className =
                    "chip chip-small chip-form chip-" + type;

                const name = document.createElement("span");

                name.textContent = checkbox.dataset.name;

                const remove = document.createElement("button");

                remove.type = "button";
                remove.className = "chip-remove";
                remove.textContent = "\u00D7";

                remove.setAttribute(
                    "aria-label",
                    "Remove " + checkbox.dataset.name
                );

                remove.addEventListener("click", () => {

                    checkbox.checked = false;

                    updateSkillPreview(type);
                    markUnsaved();

                    // Restore keyboard focus after removing a chip.
                    const details = checkbox.closest("details");

                    if (details) {
                        details.open = true;
                    }

                    checkbox.focus();

                });

                chip.append(name, remove);
                preview.appendChild(chip);

            });
        }

        // Inform the user about unsaved changes.
        function markUnsaved() {

            hasUnsavedChanges = true;

            saveStatus.textContent =
                "You have unsaved changes.";

            saveStatus.className =
                "small unsaved-indicator fw-semibold mb-0";
        }

        // Refresh previews after selecting skills.
        skillCheckboxes.forEach(checkbox => {

            checkbox.addEventListener("change", () => {

                updateSkillPreview(checkbox.dataset.type);

            });

        });

        profileForm.addEventListener("input", markUnsaved);
        profileForm.addEventListener("change", markUnsaved);

        // Warn before leaving with unsaved changes.
        window.addEventListener("beforeunload", event => {

            if (hasUnsavedChanges) {

                event.preventDefault();
                event.returnValue = "";

            }
        });

        // Allow normal navigation after submitting the form.
        profileForm.addEventListener("submit", () => {

            hasUnsavedChanges = false;

            saveStatus.textContent = "Saving your profile...";

            const button =
                profileForm.querySelector('button[type="submit"]');

            button.disabled = true;

        });

        updateSkillPreview("offered");
        updateSkillPreview("wanted");

    </script>

</body>
</html>
