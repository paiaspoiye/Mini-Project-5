
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check login
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

// Verify Electoral Commission access
$user_id = $_SESSION["user_id"];

$check = $conn->prepare(
    "SELECT role, account_status
     FROM users
     WHERE id = ?"
);

$check->bind_param("i", $user_id);
$check->execute();

$commission = $check->get_result()->fetch_assoc();
$check->close();

if (
    !$commission ||
    $commission["role"] !== "commission" ||
    $commission["account_status"] !== "active"
) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Handle voter account actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $voter_id = filter_input(INPUT_POST, "voter_id", FILTER_VALIDATE_INT);
        $action = $_POST["action"] ?? "";

        $allowed_actions = [
            "approve",
            "block",
            "reactivate"
        ];

        if (!$voter_id || !in_array($action, $allowed_actions, true)) {

            $message = "Invalid voter or action.";
            $message_type = "error";

        } else {

            // Only update voter accounts, never commission accounts
            $sql = "";

            if ($action === "approve") {
                $sql = "UPDATE users
                        SET account_status = 'active'
                        WHERE id = ?
                        AND role = 'voter'
                        AND account_status = 'pending'";
            }

            elseif ($action === "block") {
                $sql = "UPDATE users
                        SET account_status = 'blocked'
                        WHERE id = ?
                        AND role = 'voter'
                        AND account_status = 'active'";
            }

            elseif ($action === "reactivate") {
                $sql = "UPDATE users
                        SET account_status = 'active'
                        WHERE id = ?
                        AND role = 'voter'
                        AND account_status = 'blocked'";
            }

            try {

                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $voter_id);
                $stmt->execute();

                if ($stmt->affected_rows === 1) {

                    if ($action === "approve") {
                        $message = "Voter approved successfully!";
                    } elseif ($action === "block") {
                        $message = "Voter blocked successfully!";
                    } else {
                        $message = "Voter reactivated successfully!";
                    }

                    $message_type = "success";

                } else {

                    $message = "No account was changed. Check its current status.";
                    $message_type = "error";

                }

                $stmt->close();

            } catch (mysqli_sql_exception $e) {

                $message = "Database error. Please try again.";
                $message_type = "error";

            }
        }
    }
}

// Get voter statistics
$total = $conn->query(
    "SELECT COUNT(*) AS total
     FROM users WHERE role = 'voter'"
)->fetch_assoc()["total"];

$pending = $conn->query(
    "SELECT COUNT(*) AS total
     FROM users
     WHERE role = 'voter' AND account_status = 'pending'"
)->fetch_assoc()["total"];

$active = $conn->query(
    "SELECT COUNT(*) AS total
     FROM users
     WHERE role = 'voter' AND account_status = 'active'"
)->fetch_assoc()["total"];

$blocked = $conn->query(
    "SELECT COUNT(*) AS total
     FROM users
     WHERE role = 'voter' AND account_status = 'blocked'"
)->fetch_assoc()["total"];

// Get all voters
$voters = $conn->query(
    "SELECT id, full_name, email, account_status, created_at
     FROM users
     WHERE role = 'voter'
     ORDER BY created_at DESC"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Voter Management</title>

<style>

* {
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f6f9;
    margin: 0;
    color: #333;
}

.container {
    max-width: 1200px;
    margin: auto;
    padding: 30px;
}

h1, h2 {
    color: #142b4a;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin: 25px 0;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 7px #ddd;
}

.card h2 {
    font-size: 28px;
    margin-bottom: 5px;
}

.table-container {
    background: white;
    padding: 20px;
    border-radius: 8px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid #ddd;
    text-align: left;
}

th {
    background: #142b4a;
    color: white;
}

button {
    border: none;
    padding: 9px 12px;
    border-radius: 5px;
    color: white;
    cursor: pointer;
    margin: 3px;
}

.approve {
    background: #198754;
}

.block {
    background: #dc3545;
}

.reactivate {
    background: #0d6efd;
}

.status {
    font-weight: bold;
}

.pending {
    color: #d18a00;
}

.active {
    color: #198754;
}

.blocked {
    color: #dc3545;
}

.message {
    padding: 12px;
    background: #e9f5ee;
    color: #176b39;
    margin: 15px 0;
    border-radius: 5px;
}

.error {
    background: #fdeaea;
    color: #a11;
}

.back {
    display: inline-block;
    margin-bottom: 20px;
    color: #142b4a;
}

@media(max-width: 750px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }

    .container {
        padding: 15px;
    }
}

</style>

</head>

<body>

<div class="container">

<a class="back" href="dashboard.php">
    ← Back to Dashboard
</a>

<h1>Voter Management</h1>

<p>Review and manage registered voter accounts.</p>

<?php if ($message !== ""): ?>

    <div class="message <?php echo $message_type === 'error' ? 'error' : ''; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>

<?php endif; ?>


<!-- Voter statistics -->

<div class="cards">

    <div class="card">
        <p>Total Voters</p>
        <h2><?php echo $total; ?></h2>
    </div>

    <div class="card">
        <p>Pending Approvals</p>
        <h2><?php echo $pending; ?></h2>
    </div>

    <div class="card">
        <p>Active Voters</p>
        <h2><?php echo $active; ?></h2>
    </div>

    <div class="card">
        <p>Blocked Voters</p>
        <h2><?php echo $blocked; ?></h2>
    </div>

</div>


<!-- Voter records -->

<div class="table-container">

<h2>Registered Voters</h2>

<table>

<thead>

<tr>
    <th>ID</th>
    <th>Full Name</th>
    <th>Email</th>
    <th>Registration Date</th>
    <th>Status</th>
    <th>Actions</th>
</tr>

</thead>

<tbody>

<?php if ($voters->num_rows > 0): ?>

    <?php while ($voter = $voters->fetch_assoc()): ?>

        <tr>

            <td><?php echo (int)$voter["id"]; ?></td>

            <td>
                <?php echo htmlspecialchars($voter["full_name"]); ?>
            </td>

            <td>
                <?php echo htmlspecialchars($voter["email"]); ?>
            </td>

            <td>
                <?php echo htmlspecialchars($voter["created_at"]); ?>
            </td>

            <td>
                <span class="status <?php echo htmlspecialchars($voter["account_status"]); ?>">
                    <?php echo ucfirst(htmlspecialchars($voter["account_status"])); ?>
                </span>
            </td>

            <td>

                <?php if ($voter["account_status"] === "pending"): ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                        <input type="hidden" name="voter_id"
                               value="<?php echo (int)$voter["id"]; ?>">

                        <button class="approve" name="action"
                                value="approve" type="submit">
                            Approve
                        </button>
                    </form>

                <?php elseif ($voter["account_status"] === "active"): ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                        <input type="hidden" name="voter_id"
                               value="<?php echo (int)$voter["id"]; ?>">

                        <button class="block" name="action"
                                value="block" type="submit">
                            Block
                        </button>
                    </form>

                <?php elseif ($voter["account_status"] === "blocked"): ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                        <input type="hidden" name="voter_id"
                               value="<?php echo (int)$voter["id"]; ?>">

                        <button class="reactivate" name="action"
                                value="reactivate" type="submit">
                            Reactivate
                        </button>
                    </form>

                <?php endif; ?>

            </td>

        </tr>

    <?php endwhile; ?>

<?php else: ?>

    <tr>
        <td colspan="6">No registered voters found.</td>
    </tr>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</body>
</html>
