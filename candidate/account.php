
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Check whether user is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

// Verify candidate account
$check = $conn->prepare(
    "SELECT id, full_name, email, password_hash, role, account_status
     FROM users
     WHERE id = ? AND role = 'candidate'
     LIMIT 1"
);

$check->bind_param("i", $user_id);
$check->execute();

$user = $check->get_result()->fetch_assoc();
$check->close();

if (!$user || $user["account_status"] !== "active") {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";

    } else {

        $action = $_POST["action"] ?? "";

        // Update personal information
        if ($action === "update_profile") {

            $full_name = trim($_POST["full_name"] ?? "");
            $email = trim($_POST["email"] ?? "");

            if ($full_name === "" || $email === "") {
                $message = "Please fill in all personal information fields.";
                $message_type = "error";

            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = "Please enter a valid email address.";
                $message_type = "error";

            } else {

                $update = $conn->prepare(
                    "UPDATE users
                     SET full_name = ?, email = ?
                     WHERE id = ? AND role = 'candidate'"
                );

                $update->bind_param("ssi", $full_name, $email, $user_id);

                try {
                    $update->execute();

                    $message = "Your personal information has been updated successfully.";
                    $message_type = "success";

                } catch (mysqli_sql_exception $e) {

                    if ($e->getCode() == 1062) {
                        $message = "This email address is already registered.";
                    } else {
                        $message = "Unable to update your information. Please try again.";
                    }

                    $message_type = "error";
                }

                $update->close();
            }
        }

        // Change password
        elseif ($action === "change_password") {

            $current_password = $_POST["current_password"] ?? "";
            $new_password = $_POST["new_password"] ?? "";
            $confirm_password = $_POST["confirm_password"] ?? "";

            if (
                $current_password === "" ||
                $new_password === "" ||
                $confirm_password === ""
            ) {
                $message = "Please complete all password fields.";
                $message_type = "error";

            } elseif (!password_verify($current_password, $user["password_hash"])) {
                $message = "Your current password is incorrect.";
                $message_type = "error";

            } elseif (strlen($new_password) < 8) {
                $message = "Your new password must contain at least 8 characters.";
                $message_type = "error";

            } elseif ($new_password !== $confirm_password) {
                $message = "The new passwords do not match.";
                $message_type = "error";

            } else {

                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

                $update = $conn->prepare(
                    "UPDATE users
                     SET password_hash = ?
                     WHERE id = ? AND role = 'candidate'"
                );

                $update->bind_param("si", $new_hash, $user_id);

                if ($update->execute()) {
                    $message = "Your password has been changed successfully.";
                    $message_type = "success";

                    // Refresh password hash in current page
                    $user["password_hash"] = $new_hash;

                } else {
                    $message = "Unable to change your password. Please try again.";
                    $message_type = "error";
                }

                $update->close();
            }
        }

        // Refresh user information
        $refresh = $conn->prepare(
            "SELECT full_name, email, account_status
             FROM users
             WHERE id = ?"
        );

        $refresh->bind_param("i", $user_id);
        $refresh->execute();

        $latest = $refresh->get_result()->fetch_assoc();
        $refresh->close();

        if ($latest) {
            $user["full_name"] = $latest["full_name"];
            $user["email"] = $latest["email"];
            $user["account_status"] = $latest["account_status"];
        }
    }
}

$status = ucfirst($user["account_status"]);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Candidate Account Settings</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f5f9;
    color: #333;
}

.sidebar {
    width: 250px;
    height: 100vh;
    background: #101d35;
    position: fixed;
    padding: 30px 20px;
    color: white;
}

.sidebar h2 {
    color: #d4af37;
    text-align: center;
    margin-bottom: 35px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 14px;
    margin-bottom: 10px;
    border-radius: 6px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #d4af37;
    color: #101d35;
}

.main {
    margin-left: 250px;
    padding: 35px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    color: #101d35;
    margin-bottom: 8px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
    max-width: 850px;
}

.card h2 {
    color: #101d35;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 18px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
}

button {
    background: #101d35;
    color: white;
    border: none;
    padding: 12px 22px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 15px;
}

button:hover {
    background: #d4af37;
    color: #101d35;
}

.message {
    max-width: 850px;
    padding: 14px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.success {
    background: #d4edda;
    color: #155724;
}

.error {
    background: #f8d7da;
    color: #721c24;
}

.status {
    display: inline-block;
    padding: 7px 15px;
    border-radius: 20px;
    font-weight: bold;
    background: #d4edda;
    color: #155724;
}

.status.pending {
    background: #fff3cd;
    color: #856404;
}

.status.blocked {
    background: #f8d7da;
    color: #721c24;
}

@media (max-width: 750px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }
}
</style>
</head>

<body>

<div class="sidebar">

    <h2>Candidate Panel</h2>

    <a href="dashboard.php">Dashboard</a>
    <a href="profile.php">My Profile</a>
    <a href="election_info.php">Election Information</a>
    <a href="my_candidacy.php">My Candidacy</a>
    <a href="results.php">Election Results</a>
    <a href="account.php" class="active">Account Settings</a>
    <a href="../auth/logout.php">Logout</a>

</div>

<div class="main">

    <div class="header">
        <h1>Account Settings</h1>
        <p>Manage your personal information and account security.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Account Information -->
    <div class="card">

        <h2>Personal Information</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name"
                       value="<?= htmlspecialchars($user["full_name"]) ?>"
                       required>
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email"
                       value="<?= htmlspecialchars($user["email"]) ?>"
                       required>
            </div>

            <button type="submit">Update Information</button>

        </form>

    </div>

    <!-- Password Section -->
    <div class="card">

        <h2>Change Password</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="current_password" required>
            </div>

            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password"
                       minlength="8" required>
            </div>

            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password"
                       minlength="8" required>
            </div>

            <button type="submit">Change Password</button>

        </form>

    </div>

    <!-- Account Status -->
    <div class="card">

        <h2>Account Status</h2>

        <p style="margin-bottom: 15px;">
            Your current account status:
        </p>

        <span class="status <?= strtolower(htmlspecialchars($status)) ?>">
            <?= htmlspecialchars($status) ?>
        </span>

        <p style="margin-top: 18px; color: #666;">
            Your account status is managed by the Electoral Commission.
        </p>

    </div>

</div>

</body>
</html>