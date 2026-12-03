
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check login
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "voter") {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int)$_SESSION["user_id"];

$message = "";
$message_type = "";

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Get voter details
function getVoter($conn, $user_id) {
    $sql = "SELECT id, full_name, email, role, account_status, password_hash
            FROM users WHERE id = ? LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    $stmt->close();

    return $user;
}

$user = getVoter($conn, $user_id);

if (
    !$user ||
    $user["role"] !== "voter" ||
    $user["account_status"] !== "active"
) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

// Process profile updates
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";
    }

    else {

        $action = $_POST["action"] ?? "";

        // UPDATE FULL NAME
        if ($action === "update_name") {

            $full_name = trim($_POST["full_name"] ?? "");

            if ($full_name === "" || strlen($full_name) > 120) {
                $message = "Please enter a valid name (maximum 120 characters).";
                $message_type = "error";
            } else {

                $sql = "UPDATE users SET full_name = ? WHERE id = ?";

                $stmt = $conn->prepare($sql);
                $stmt->bind_param("si", $full_name, $user_id);

                if ($stmt->execute()) {
                    $message = "Your name has been updated successfully!";
                    $message_type = "success";
                } else {
                    $message = "Unable to update your name.";
                    $message_type = "error";
                }

                $stmt->close();
            }
        }

        // CHANGE PASSWORD
        elseif ($action === "change_password") {

            $current_password = $_POST["current_password"] ?? "";
            $new_password = $_POST["new_password"] ?? "";
            $confirm_password = $_POST["confirm_password"] ?? "";

            if (!password_verify($current_password, $user["password_hash"])) {
                $message = "Your current password is incorrect.";
                $message_type = "error";
            }

            elseif (strlen($new_password) < 8) {
                $message = "Your new password must contain at least 8 characters.";
                $message_type = "error";
            }

            elseif ($new_password !== $confirm_password) {
                $message = "The new passwords do not match.";
                $message_type = "error";
            }

            elseif ($current_password === $new_password) {
                $message = "Your new password must be different from your current password.";
                $message_type = "error";
            }

            else {

                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

                $sql = "UPDATE users SET password_hash = ? WHERE id = ?";

                $stmt = $conn->prepare($sql);
                $stmt->bind_param("si", $new_hash, $user_id);

                if ($stmt->execute()) {
                    $message = "Your password has been changed successfully!";
                    $message_type = "success";

                    // Refresh user information
                    $user = getVoter($conn, $user_id);
                } else {
                    $message = "Unable to change your password.";
                    $message_type = "error";
                }

                $stmt->close();
            }
        }

        else {
            $message = "Invalid action.";
            $message_type = "error";
        }
    }

    // Refresh details after processing
    $user = getVoter($conn, $user_id);
}

function escape($value) {
    return htmlspecialchars($value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Profile | Voter Portal</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f3f5fa;
    color: #263247;
}

.container {
    max-width: 950px;
    margin: 40px auto;
    padding: 20px;
}

.header {
    background: linear-gradient(120deg, #153657, #28618d);
    color: white;
    padding: 30px;
    border-radius: 13px;
    margin-bottom: 25px;
}

.header h1 {
    margin-bottom: 10px;
}

.header p {
    color: #dce8f5;
    line-height: 1.5;
}

.message {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.profile-card {
    background: white;
    padding: 28px;
    border-radius: 13px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.profile-card h2 {
    margin-bottom: 22px;
    color: #153657;
}

.info {
    margin-bottom: 18px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e5e7eb;
}

.info label {
    display: block;
    color: #718096;
    font-size: 13px;
    margin-bottom: 7px;
}

.info p {
    font-size: 16px;
    font-weight: bold;
}

.status {
    display: inline-block;
    padding: 6px 12px;
    background: #dcfce7;
    color: #166534;
    border-radius: 20px;
    font-size: 13px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
}

.form-group input {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 15px;
}

.form-group input:focus {
    outline: none;
    border-color: #2563eb;
}

button {
    background: #153f65;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 14px;
}

button:hover {
    background: #e0ae2f;
    color: #10243e;
}

.back {
    display: inline-block;
    margin-top: 5px;
    padding: 12px 20px;
    background: #64748b;
    color: white;
    text-decoration: none;
    border-radius: 7px;
}

.back:hover {
    background: #475569;
}

@media(max-width: 600px) {
    .container {
        margin: 15px auto;
    }

    .profile-card {
        padding: 20px;
    }
}

</style>

</head>

<body>

<div class="container">

    <div class="header">
        <h1>My Profile</h1>
        <p>Manage your personal information and account security.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= escape($message_type) ?>">
            <?= escape($message) ?>
        </div>
    <?php endif; ?>

    <!-- ACCOUNT INFORMATION -->

    <div class="profile-card">

        <h2>Account Information</h2>

        <div class="info">
            <label>Full Name</label>
            <p><?= escape($user["full_name"]) ?></p>
        </div>

        <div class="info">
            <label>Email Address</label>
            <p><?= escape($user["email"]) ?></p>
        </div>

        <div class="info">
            <label>Account Role</label>
            <p><?= escape(ucfirst($user["role"])) ?></p>
        </div>

        <div class="info">
            <label>Account Status</label>
            <span class="status">
                <?= escape(ucfirst($user["account_status"])) ?>
            </span>
        </div>

    </div>

    <!-- UPDATE NAME -->

    <div class="profile-card">

        <h2>Update Personal Information</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= escape($_SESSION["csrf_token"]) ?>">

            <input type="hidden" name="action" value="update_name">

            <div class="form-group">

                <label>Full Name</label>

                <input
                    type="text"
                    name="full_name"
                    value="<?= escape($user["full_name"]) ?>"
                    maxlength="120"
                    required
                >

            </div>

            <button type="submit">Save Changes</button>

        </form>

    </div>

    <!-- CHANGE PASSWORD -->

    <div class="profile-card">

        <h2>Change Password</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= escape($_SESSION["csrf_token"]) ?>">

            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="current_password"
                       autocomplete="current-password" required>
            </div>

            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password"
                       minlength="8" autocomplete="new-password" required>
            </div>

            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password"
                       minlength="8" autocomplete="new-password" required>
            </div>

            <button type="submit">Change Password</button>

        </form>

    </div>

    <a href="dashboard.php" class="back">
        ← Back to Dashboard
    </a>

</div>

</body>
</html>
