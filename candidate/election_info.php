
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Check login
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

// Verify active candidate account
$check = $conn->prepare("
    SELECT id, full_name
    FROM users
    WHERE id = ?
    AND role = 'candidate'
    AND account_status = 'active'
");

$check->bind_param("i", $user_id);
$check->execute();

$user = $check->get_result()->fetch_assoc();
$check->close();

if (!$user) {
    die("Access denied.");
}

// Retrieve elections associated with this candidate
$stmt = $conn->prepare("
    SELECT
        e.election_name,
        e.description,
        e.start_date,
        e.end_time,
        e.status
    FROM elections e
    WHERE e.id IN (
        SELECT DISTINCT election_id
        FROM candidates
        WHERE user_id = ?
    )
    ORDER BY e.start_date DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$elections = $stmt->get_result();

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function statusClass($status) {
    switch (strtolower($status)) {
        case "active":
            return "active";

        case "completed":
            return "completed";

        case "upcoming":
            return "upcoming";

        default:
            return "draft";
    }
}

function statusDescription($status) {
    switch (strtolower($status)) {
        case "active":
            return "Voting is currently open for this election.";

        case "upcoming":
            return "This election has been scheduled but voting has not started.";

        case "completed":
            return "This election has ended. You can check the available results.";

        case "draft":
            return "This election is being prepared by the Electoral Commission.";

        default:
            return "Please contact the Electoral Commission for more information.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Election Schedule and Information</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f3f5f9;
    color: #263247;
}

/* Sidebar */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #101d35;
    color: white;
    padding: 30px 20px;
}

.logo {
    font-size: 22px;
    font-weight: bold;
    color: #f5c451;
    margin-bottom: 40px;
}

.sidebar h4 {
    color: #9ba9bf;
    margin-bottom: 20px;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #dce3ef;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #243958;
    color: #f5c451;
}

/* Main content */

.main {
    margin-left: 250px;
    padding: 35px;
}

.topbar {
    margin-bottom: 30px;
}

.topbar h2 {
    color: #14233d;
    margin-bottom: 7px;
}

.topbar p {
    color: #718096;
}

/* Welcome section */

.welcome {
    background: linear-gradient(120deg, #142746, #263f65);
    color: white;
    padding: 30px;
    border-radius: 14px;
    margin-bottom: 30px;
}

.welcome h2 {
    margin-bottom: 12px;
    color: #f5c451;
}

.welcome p {
    color: #d5dfed;
    line-height: 1.7;
}

/* Section heading */

.section-title {
    margin-bottom: 20px;
    color: #14233d;
}

/* Election card */

.election-card {
    background: white;
    padding: 27px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.election-card h3 {
    color: #14233d;
    font-size: 22px;
    margin-bottom: 18px;
}

.election-description {
    color: #64748b;
    line-height: 1.8;
    margin-bottom: 22px;
}

/* Status */

.status-area {
    background: #f8fafc;
    padding: 18px;
    border-radius: 10px;
    margin-bottom: 22px;
}

.status-area small {
    display: block;
    color: #8491a3;
    margin-bottom: 10px;
}

.status {
    display: inline-block;
    padding: 8px 15px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: uppercase;
}

.active {
    background: #dcfce7;
    color: #15803d;
}

.upcoming {
    background: #fef3c7;
    color: #92400e;
}

.completed {
    background: #e0e7ff;
    color: #3730a3;
}

.draft {
    background: #e2e8f0;
    color: #475569;
}

.status-description {
    margin-top: 12px;
    color: #64748b;
    font-size: 14px;
}

/* Schedule */

.schedule-title {
    color: #14233d;
    margin-bottom: 15px;
}

.schedule-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.schedule-box {
    background: #f8fafc;
    border-left: 4px solid #d6a936;
    padding: 20px;
    border-radius: 8px;
    overflow-wrap: anywhere;
}

.schedule-box small {
    display: block;
    color: #8491a3;
    margin-bottom: 10px;
}

.schedule-box strong {
    color: #263247;
    font-size: 15px;
}

/* Guidelines */

.guidelines {
    background: white;
    padding: 27px;
    border-radius: 14px;
    margin-top: 30px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.guidelines h3 {
    color: #14233d;
    margin-bottom: 18px;
}

.guidelines ul {
    padding-left: 22px;
}

.guidelines li {
    color: #64748b;
    line-height: 1.9;
    margin-bottom: 8px;
}

/* Empty state */

.empty {
    background: white;
    padding: 40px 25px;
    text-align: center;
    border-radius: 14px;
    color: #718096;
}

.back-btn {
    display: inline-block;
    margin-top: 25px;
    padding: 12px 20px;
    background: #d6a936;
    color: #14233d;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
}

.back-btn:hover {
    background: #edc45d;
}

/* Responsive */

@media(max-width: 800px) {

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .schedule-grid {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<!-- Sidebar -->

<div class="sidebar">

    <div class="logo">ONLINE VOTING</div>

    <h4>Candidate Menu</h4>

    <a href="dashboard.php">Dashboard</a>
    <a href="profile.php">My Profile</a>
    <a href="election_info.php" class="active">Election Information</a>
    <a href="my_candidacy.php">My Candidacy</a>
    <a href="results.php">Election Results</a>
    <a href="account.php">Account Settings</a>
    <a href="../auth/logout.php">Logout</a>

</div>

<!-- Main content -->

<div class="main">

    <div class="topbar">

        <h2>Election Schedule & Information</h2>

        <p>
            Welcome back, <?php echo h($user["full_name"]); ?>
        </p>

    </div>

    <div class="welcome">

        <h2>Stay Informed About Your Election</h2>

        <p>
            This section provides important election information,
            including election schedules, voting periods and current
            election status. Please check this page regularly for
            updates from the Electoral Commission.
        </p>

    </div>

    <h3 class="section-title">Available Election Schedules</h3>

    <?php if ($elections->num_rows > 0): ?>

        <?php while ($election = $elections->fetch_assoc()): ?>

            <div class="election-card">

                <h3>
                    <?php echo h($election["election_name"]); ?>
                </h3>

                <p class="election-description">

                    <?php
                    echo $election["description"]
                        ? nl2br(h($election["description"]))
                        : "No additional election description has been provided.";
                    ?>

                </p>

                <div class="status-area">

                    <small>Current Election Status</small>

                    <span class="status <?php echo h(statusClass($election["status"])); ?>">

                        <?php echo h($election["status"]); ?>

                    </span>

                    <p class="status-description">

                        <?php echo h(statusDescription($election["status"])); ?>

                    </p>

                </div>

                <h4 class="schedule-title">Election Schedule</h4>

                <div class="schedule-grid">

                    <div class="schedule-box">

                        <small>Election Starting Date</small>

                        <strong>
                            <?php echo h($election["start_date"]); ?>
                        </strong>

                    </div>

                    <div class="schedule-box">

                        <small>Election Ending Date / Time</small>

                        <strong>
                            <?php echo h($election["end_time"]); ?>
                        </strong>

                    </div>

                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">

            <h3>No Election Schedule Available</h3>

            <p>
                You are not currently assigned to an election.
                Please contact the Electoral Commission for assistance.
            </p>

        </div>

    <?php endif; ?>

    <!-- Election guidelines -->

    <div class="guidelines">

        <h3>Important Election Guidelines</h3>

        <ul>

            <li>Keep track of the official election schedule.</li>

            <li>Follow all instructions issued by the Electoral Commission.</li>

            <li>Ensure that your candidate account information is accurate.</li>

            <li>Maintain professional conduct throughout the election process.</li>

            <li>Check the Election Results section when results become available.</li>

        </ul>

    </div>

    <a href="dashboard.php" class="back-btn">
        Back to Dashboard
    </a>

</div>

</body>
</html>

<?php
$stmt->close();
?>
