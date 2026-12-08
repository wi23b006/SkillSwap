<?php
session_start();
header("Cache-Control: no-store, private");

if (empty($_SESSION["user_id"])) {
    header("Location: login.html#login-required");
    exit;
}

require_once __DIR__ . "/../backend/datenbank.php";

// Check admin permissions.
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

$page = "admin";

if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

$message = $_SESSION["admin_message"] ?? "";
unset($_SESSION["admin_message"]);

// Load normal users and their profiles.
$result = $conn->query(
    "SELECT u.email, p.id AS profile_id, p.display_name,
            p.city, p.moderation_status
     FROM users u
     LEFT JOIN profiles p ON p.user_id = u.id
     WHERE u.user_role = 'user'
     ORDER BY p.display_name, u.email"
);

$users = $result->fetch_all(MYSQLI_ASSOC);

$total = count($users);
$visible = 0;
$hidden = 0;

foreach ($users as $row) {
    if ($row["moderation_status"] === "visible") {
        $visible++;
    } elseif ($row["moderation_status"] === "hidden") {
        $hidden++;
    }
}

function escape_admin($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Admin dashboard - SkillSwap</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link href="css/style.css" rel="stylesheet">
</head>

<body class="bg-body-tertiary d-flex flex-column min-vh-100">

<?php require "navbar.php"; ?>

<main class="container py-5">

    <h1 class="fw-semibold">Admin dashboard</h1>

    <p class="text-body-secondary mb-4">
        Manage user profiles and their visibility on SkillSwap.
    </p>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?= escape_admin($message) ?>
        </div>
    <?php endif; ?>

    <!-- Dashboard statistics -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card p-4">
                <p class="text-body-secondary mb-1">Total users</p>
                <h2 class="mb-0"><?= $total ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card p-4">
                <p class="text-body-secondary mb-1">Visible profiles</p>
                <h2 class="text-success mb-0"><?= $visible ?></h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card p-4">
                <p class="text-body-secondary mb-1">Hidden profiles</p>
                <h2 class="mb-0"><?= $hidden ?></h2>
            </div>
        </div>

    </div>

    <!-- User management -->
    <div class="card">
        <div class="card-body p-4">

            <h2 class="h4 mb-3">User management</h2>

            <input type="search"
                   id="user-search"
                   class="form-control mb-4"
                   aria-label="Search users"
                   placeholder="Search by name, email or city...">

            <div class="table-responsive">

                <table class="table align-middle mb-0">

                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody id="user-table">

                        <?php foreach ($users as $row): ?>

                            <tr>
                                <td class="fw-semibold">
                                    <?= escape_admin($row["display_name"] ?? "No profile") ?>
                                </td>

                                <td>
                                    <?= escape_admin($row["email"]) ?>
                                </td>

                                <td>
                                    <?= escape_admin($row["city"] ?? "-") ?>
                                </td>

                                <td>
                                    <?php if ($row["moderation_status"] === "visible"): ?>

                                        <span class="badge text-bg-success">
                                            Visible
                                        </span>

                                    <?php elseif ($row["moderation_status"] === "hidden"): ?>

                                        <span class="badge text-bg-secondary">
                                            Hidden
                                        </span>

                                    <?php else: ?>

                                        <span class="text-body-secondary">
                                            No profile
                                        </span>

                                    <?php endif; ?>
                                </td>

                                <td>

                                    <?php if ($row["profile_id"]): ?>

                                        <form action="../backend/admin.php" method="POST">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= escape_admin($_SESSION["admin_csrf_token"]) ?>">

                                            <input type="hidden"
                                                   name="profile_id"
                                                   value="<?= (int) $row["profile_id"] ?>">

                                            <?php if ($row["moderation_status"] === "visible"): ?>

                                                <button class="btn btn-outline-danger btn-sm"
                                                        type="submit"
                                                        name="status"
                                                        value="hidden">
                                                    Hide profile
                                                </button>

                                            <?php else: ?>

                                                <button class="btn btn-outline-success btn-sm"
                                                        type="submit"
                                                        name="status"
                                                        value="visible">
                                                    Show profile
                                                </button>

                                            <?php endif; ?>

                                        </form>

                                    <?php else: ?>

                                        -

                                    <?php endif; ?>

                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <p id="no-users"
               class="text-body-secondary mt-3 mb-0"
               hidden>
                No users found.
            </p>

        </div>
    </div>

</main>

<?php require "footer.php"; ?>

<script>
    // Filter the user table.
    const search = document.getElementById("user-search");
    const rows = document.querySelectorAll("#user-table tr");
    const noUsers = document.getElementById("no-users");

    function filterUsers() {
        const query = search.value.toLowerCase().trim();
        let found = false;

        rows.forEach(row => {
            const text = Array.from(row.cells).slice(0, 3)
                .map(cell => cell.textContent).join(" ").toLowerCase();

            row.hidden = !text.includes(query);

            if (!row.hidden) found = true;
        });

        noUsers.hidden = found;
    }

    search.addEventListener("input", filterUsers);
    filterUsers();
</script>

</body>
</html>