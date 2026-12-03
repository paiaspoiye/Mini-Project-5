
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// --------------------------------
// 1. SECURITY AND AUTHENTICATION
// --------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

$sql = "SELECT id, full_name, role, account_status
        FROM users WHERE id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (
    !$user ||
    $user["role"] !== "commission" ||
    $user["account_status"] !== "active"
) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

// --------------------------------
// 2. CSRF PROTECTION
// --------------------------------

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

function clean($value) {
    return htmlspecialchars($value ?? "", ENT_QUOTES, "UTF-8");
}

$message = "";
$message_type = "";

// --------------------------------
// 3. DATE VALIDATION
// --------------------------------

function validateDateTime($value) {

    $date = DateTime::createFromFormat("Y-m-d\TH:i", $value);

    if (!$date || $date->format("Y-m-d\TH:i") !== $value) {
        return false;
    }

    return $date->format("Y-m-d H:i:s");
}

// --------------------------------
// 4. HANDLE FORM SUBMISSIONS
// --------------------------------

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($csrf_token, $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please refresh the page.");
    }

    $action = $_POST["action"] ?? "";

    try {

        // CREATE ELECTION

        if ($action === "create") {

            $election_name = trim($_POST["election_name"] ?? "");
            $description = trim($_POST["description"] ?? "");

            $start_date = validateDateTime($_POST["start_date"] ?? "");
            $end_time = validateDateTime($_POST["end_time"] ?? "");

            $status = $_POST["status"] ?? "draft";

            if (
                $election_name === "" ||
                !$start_date ||
                !$end_time
            ) {
                throw new Exception("Please complete all required fields.");
            }

            if (strlen($election_name) > 150) {
                throw new Exception("Election name cannot exceed 150 characters.");
            }

            if (strtotime($end_time) <= strtotime($start_date)) {
                throw new Exception("Closing date must be after the starting date.");
            }

            if (!in_array($status, ["draft", "upcoming"], true)) {
                throw new Exception("Invalid election status.");
            }

            $sql = "INSERT INTO elections
                    (election_name, description, start_date,
                     end_time, status, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "sssssi",
                $election_name,
                $description,
                $start_date,
                $end_time,
                $status,
                $user_id
            );

            $stmt->execute();
            $stmt->close();

            $_SESSION["flash_message"] = "Election created successfully!";
            $_SESSION["flash_type"] = "success";

        }

        // UPDATE ELECTION

        elseif ($action === "update") {

            $id = (int)($_POST["election_id"] ?? 0);

            $election_name = trim($_POST["election_name"] ?? "");
            $description = trim($_POST["description"] ?? "");

            $start_date = validateDateTime($_POST["start_date"] ?? "");
            $end_time = validateDateTime($_POST["end_time"] ?? "");

            if (
                $id <= 0 ||
                $election_name === "" ||
                !$start_date ||
                !$end_time
            ) {
                throw new Exception("Please enter valid election information.");
            }

            if (strlen($election_name) > 150) {
                throw new Exception("Election name cannot exceed 150 characters.");
            }

            if (strtotime($end_time) <= strtotime($start_date)) {
                throw new Exception("Closing date must be after the starting date.");
            }

            $sql = "UPDATE elections
                    SET election_name = ?,
                        description = ?,
                        start_date = ?,
                        end_time = ?
                    WHERE id = ?";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "ssssi",
                $election_name,
                $description,
                $start_date,
                $end_time,
                $id
            );

            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                // Check whether the record exists even if values were unchanged.
                $stmt->close();

                $check = $conn->prepare(
                    "SELECT id FROM elections WHERE id = ?"
                );

                $check->bind_param("i", $id);
                $check->execute();

                $exists = $check->get_result()->num_rows > 0;
                $check->close();

                if (!$exists) {
                    throw new Exception("Election not found.");
                }
            } else {
                $stmt->close();
            }

            $_SESSION["flash_message"] = "Election updated successfully!";
            $_SESSION["flash_type"] = "success";

        }

        // CHANGE ELECTION STATUS

        elseif ($action === "status") {

            $id = (int)($_POST["election_id"] ?? 0);
            $status = $_POST["status"] ?? "";

            $allowed_statuses = [
                "draft",
                "upcoming",
                "active",
                "completed"
            ];

            if (
                $id <= 0 ||
                !in_array($status, $allowed_statuses, true)
            ) {
                throw new Exception("Invalid election status.");
            }

            $sql = "UPDATE elections SET status = ? WHERE id = ?";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $status, $id);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                $stmt->close();

                $check = $conn->prepare(
                    "SELECT id FROM elections WHERE id = ?"
                );

                $check->bind_param("i", $id);
                $check->execute();

                $exists = $check->get_result()->num_rows > 0;
                $check->close();

                if (!$exists) {
                    throw new Exception("Election not found.");
                }
            } else {
                $stmt->close();
            }

            $_SESSION["flash_message"] = "Election status updated successfully!";
            $_SESSION["flash_type"] = "success";

        }

        else {
            throw new Exception("Invalid request.");
        }

    } catch (Exception $e) {

        $_SESSION["flash_message"] = $e->getMessage();
        $_SESSION["flash_type"] = "error";

    } catch (mysqli_sql_exception $e) {

        $_SESSION["flash_message"] = "Database error. Please check your election information.";
        $_SESSION["flash_type"] = "error";

    }

    header("Location: elections.php");
    exit;
}

// --------------------------------
// 5. LOAD FLASH MESSAGE
// --------------------------------

if (isset($_SESSION["flash_message"])) {

    $message = $_SESSION["flash_message"];
    $message_type = $_SESSION["flash_type"] ?? "success";

    unset(
        $_SESSION["flash_message"],
        $_SESSION["flash_type"]
    );
}

// --------------------------------
// 6. LOAD ELECTION FOR EDITING
// --------------------------------

$edit_election = null;

if (isset($_GET["edit"])) {

    $edit_id = (int)$_GET["edit"];

    if ($edit_id > 0) {

        $stmt = $conn->prepare(
            "SELECT * FROM elections WHERE id = ?"
        );

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $edit_election = $stmt->get_result()->fetch_assoc();

        $stmt->close();
    }
}

// --------------------------------
// 7. LOAD ALL ELECTIONS
// --------------------------------

$sql = "SELECT e.*, u.full_name AS creator
        FROM elections e
        LEFT JOIN users u ON e.created_by = u.id
        ORDER BY e.id DESC";

$result = $conn->query($sql);

$elections = [];

while ($row = $result->fetch_assoc()) {
    $elections[] = $row;
}

$total_elections = count($elections);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Election Management | Online Voting System</title>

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
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    background: #10243e;
    color: white;
    padding: 30px 20px;
    flex-shrink: 0;
}

.logo {
    font-size: 22px;
    font-weight: bold;
    color: #f4c542;
    margin-bottom: 40px;
}

.logo span {
    display: block;
    font-size: 12px;
    color: #d4dce8;
    margin-top: 7px;
    font-weight: normal;
}

.menu-title {
    font-size: 12px;
    color: #9aabc1;
    margin-bottom: 15px;
}

.sidebar a {
    display: block;
    color: #dce5f1;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #244568;
    color: #f4c542;
}

/* MAIN CONTENT */

.main {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h1 {
    font-size: 26px;
}

.admin {
    background: white;
    padding: 13px 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

/* WELCOME */

.welcome {
    background: linear-gradient(120deg, #153657, #28618d);
    color: white;
    padding: 28px;
    border-radius: 14px;
    margin-bottom: 25px;
}

.welcome h2 {
    margin-bottom: 10px;
}

.welcome p {
    color: #dce8f5;
    line-height: 1.6;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    border-left: 4px solid #e8b832;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.stat-card h3 {
    font-size: 14px;
    color: #718096;
    margin-bottom: 12px;
}

.stat-card strong {
    font-size: 28px;
    color: #153657;
}

/* PANELS */

.panel {
    background: white;
    padding: 25px;
    border-radius: 13px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.panel h2 {
    margin-bottom: 22px;
    font-size: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    margin-bottom: 16px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
    font-size: 14px;
}

input, textarea, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccd3df;
    border-radius: 7px;
    font-size: 14px;
    background: white;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

input:focus, textarea:focus, select:focus {
    outline: none;
    border-color: #28618d;
}

button, .btn {
    display: inline-block;
    padding: 12px 18px;
    border: none;
    border-radius: 7px;
    background: #153f65;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

button:hover, .btn:hover {
    background: #e0ae2f;
    color: #10243e;
}

.cancel {
    background: #718096;
}

.actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

/* MESSAGES */

.message {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #e2f5e9;
    color: #176534;
}

.error {
    background: #fde8e8;
    color: #a32121;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #edf0f5;
    font-size: 13px;
}

th {
    background: #f5f7fa;
    color: #526176;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: capitalize;
}

.draft {
    background: #edf0f5;
    color: #536174;
}

.upcoming {
    background: #fff2d6;
    color: #956300;
}

.active {
    background: #dff5e7;
    color: #18733a;
}

.completed {
    background: #e5e9f8;
    color: #40518c;
}

.status-form {
    display: flex;
    gap: 6px;
    min-width: 180px;
}

.status-form select {
    padding: 7px;
}

.status-form button {
    padding: 7px 10px;
}

.edit-link {
    color: #28618d;
    font-weight: bold;
    text-decoration: none;
}

.empty {
    text-align: center;
    color: #718096;
    padding: 30px;
}

.footer {
    text-align: center;
    color: #8995a5;
    margin-top: 30px;
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width: 950px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .container {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 18px;
    }

    .stats, .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .topbar {
        flex-direction: column;
        align-items: flex-start;
    }
}

</style>

</head>

<body>

<div class="container">

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">
        ONLINE VOTING
        <span>Electoral Management Portal</span>
    </div>

    <p class="menu-title">Commission Menu</p>

    <a href="dashboard.php">⌂ Dashboard</a>

    <a href="voters.php">♙ Manage Voters</a>

    <a href="candidates.php">♟ Manage Candidates</a>

    <a href="elections.php" class="active">▣ Election Management</a>

    <a href="results.php">📊 Election Results</a>

    <a href="../auth/logout.php">⇥ Logout</a>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <div class="topbar">

        <h1>Election Management</h1>

        <div class="admin">
            👤 <?php echo clean($user["full_name"]); ?>
        </div>

    </div>

    <section class="welcome">

        <h2>Election Administration Portal</h2>

        <p>
            Create and manage elections, schedule voting periods
            and monitor election status through the Electoral Commission.
        </p>

    </section>

    <?php if ($message): ?>

        <div class="message <?php echo clean($message_type); ?>">
            <?php echo clean($message); ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Elections</h3>
            <strong><?php echo $total_elections; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Active Elections</h3>
            <strong>
                <?php
                echo count(array_filter(
                    $elections,
                    fn($e) => $e["status"] === "active"
                ));
                ?>
            </strong>
        </div>

        <div class="stat-card">
            <h3>Upcoming Elections</h3>
            <strong>
                <?php
                echo count(array_filter(
                    $elections,
                    fn($e) => $e["status"] === "upcoming"
                ));
                ?>
            </strong>
        </div>

    </div>

    <!-- CREATE / EDIT FORM -->

    <section class="panel">

        <h2>
            <?php echo $edit_election ? "Edit Election" : "Create New Election"; ?>
        </h2>

        <form method="POST" action="elections.php">

            <input type="hidden" name="csrf_token"
                   value="<?php echo clean($csrf_token); ?>">

            <input type="hidden" name="action"
                   value="<?php echo $edit_election ? "update" : "create"; ?>">

            <?php if ($edit_election): ?>

                <input type="hidden" name="election_id"
                       value="<?php echo (int)$edit_election["id"]; ?>">

            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group full">

                    <label>Election Name *</label>

                    <input
                        type="text"
                        name="election_name"
                        maxlength="150"
                        placeholder="Enter election name"
                        value="<?php echo clean($edit_election["election_name"] ?? ""); ?>"
                        required
                    >

                </div>

                <div class="form-group full">

                    <label>Election Description</label>

                    <textarea
                        name="description"
                        placeholder="Describe the election..."
                    ><?php echo clean($edit_election["description"] ?? ""); ?></textarea>

                </div>

                <div class="form-group">

                    <label>Starting Date and Time *</label>

                    <input
                        type="datetime-local"
                        name="start_date"
                        value="<?php
                            echo $edit_election
                                ? date("Y-m-d\TH:i", strtotime($edit_election["start_date"]))
                                : "";
                        ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Closing Date and Time *</label>

                    <input
                        type="datetime-local"
                        name="end_time"
                        value="<?php
                            echo $edit_election
                                ? date("Y-m-d\TH:i", strtotime($edit_election["end_time"]))
                                : "";
                        ?>"
                        required
                    >

                </div>

                <?php if (!$edit_election): ?>

                    <div class="form-group full">

                        <label>Initial Election Status</label>

                        <select name="status">

                            <option value="draft">Draft</option>

                            <option value="upcoming">Upcoming</option>

                        </select>

                    </div>

                <?php endif; ?>

            </div>

            <div class="actions">

                <button type="submit">

                    <?php echo $edit_election
                        ? "Update Election"
                        : "Create Election"; ?>

                </button>

                <?php if ($edit_election): ?>

                    <a href="elections.php" class="btn cancel">
                        Cancel
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- ELECTION LIST -->

    <section class="panel">

        <h2>Registered Elections</h2>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Election Name</th>
                        <th>Starting Date</th>
                        <th>Closing Date</th>
                        <th>Created By</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($elections)): ?>

                    <tr>
                        <td colspan="7" class="empty">
                            No elections have been created yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($elections as $election): ?>

                        <tr>

                            <td><?php echo (int)$election["id"]; ?></td>

                            <td>
                                <strong>
                                    <?php echo clean($election["election_name"]); ?>
                                </strong>
                            </td>

                            <td>
                                <?php echo date("d M Y, h:i A", strtotime($election["start_date"])); ?>
                            </td>

                            <td>
                                <?php echo date("d M Y, h:i A", strtotime($election["end_time"])); ?>
                            </td>

                            <td>
                                <?php echo clean($election["creator"] ?? "Unknown"); ?>
                            </td>

                            <td>

                                <span class="status <?php echo clean($election["status"]); ?>">
                                    <?php echo clean($election["status"]); ?>
                                </span>

                            </td>

                            <td>

                                <div class="actions">

                                    <a
                                        class="edit-link"
                                        href="elections.php?edit=<?php echo (int)$election["id"]; ?>"
                                    >
                                        Edit
                                    </a>

                                </div>

                                <form method="POST" actions="election.php"
                                      class="status-form"
                                      style="margin-top:10px;">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo clean($csrf_token); ?>">

                                    <input type="hidden" name="action"
                                           value="status">

                                    <input type="hidden" name="election_id"
                                           value="<?php echo (int)$election["id"]; ?>">

                                    <select name="status">

                                        <option value="draft"
                                            <?php echo $election["status"] === "draft" ? "selected" : ""; ?>>
                                            Draft
                                        </option>

                                        <option value="upcoming"
                                            <?php echo $election["status"] === "upcoming" ? "selected" : ""; ?>>
                                            Upcoming
                                        </option>

                                        <option value="active"
                                            <?php echo $election["status"] === "active" ? "selected" : ""; ?>>
                                            Active
                                        </option>

                                        <option value="completed"
                                            <?php echo $election["status"] === "completed" ? "selected" : ""; ?>>
                                            Completed
                                        </option>

                                    </select>

                                    <button type="submit">Save</button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <div class="footer">

        Online Voting System | Secure • Transparent • Reliable

        <br><br>

        © <?php echo date("Y"); ?> All Rights Reserved.

    </div>

</main>

</div>

</body>
</html>