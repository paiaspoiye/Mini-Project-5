
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check whether user is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

// Verify commission account
$user_id = $_SESSION["user_id"];

$sql = "SELECT full_name, role, account_status
        FROM users
        WHERE id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();

// Allow only active commission accounts
if ($user["role"] !== "commission" ||
    $user["account_status"] !== "active") {

    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

// Function to count database records
function getCount($conn, $sql) {
    $result = $conn->query($sql);

    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();
    return (int) $row["total"];
}

// Voter statistics
$total_voters = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'voter'"
);

$pending_voters = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'voter' AND account_status = 'pending'"
);

$active_voters = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'voter' AND account_status = 'active'"
);

// Candidate statistics
$total_candidates = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'candidate'"
);

$pending_candidates = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'candidate' AND account_status = 'pending'"
);

// Election statistics
$total_elections = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM elections"
);

$active_elections = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM elections WHERE status = 'active'"
);

$upcoming_elections = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM elections WHERE status = 'upcoming'"
);

$completed_elections = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM elections WHERE status = 'completed'"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Electoral Commission Dashboard</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f6f9;
}

/* Sidebar */

.sidebar {
    width: 240px;
    height: 100vh;
    background: #142b4a;
    position: fixed;
    padding: 25px 15px;
    color: white;
    overflow-y: auto;
}

.sidebar h2 {
    text-align: center;
    margin-bottom: 35px;
    font-size: 21px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 15px;
    margin-bottom: 8px;
    border-radius: 6px;
    transition: 0.3s;
}

.sidebar a:hover {
    background: #294b73;
}

.sidebar .logout {
    background: #a83232;
    margin-top: 30px;
}

.sidebar .logout:hover {
    background: #d13b3b;
}

/* Main content */

.main {
    margin-left: 240px;
    padding: 30px;
}

.header {
    background: white;
    padding: 25px;
    border-radius: 8px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.header h1 {
    color: #142b4a;
    margin-bottom: 12px;
}

.header p {
    margin-bottom: 7px;
    color: #555;
}

/* Statistics */

.section-title {
    color: #142b4a;
    margin: 30px 0 18px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    border-left: 5px solid #d4a72c;
    transition: 0.3s;
}

.card:hover {
    transform: translateY(-3px);
}

.card h3 {
    color: #555;
    font-size: 16px;
    margin-bottom: 15px;
}

.card h1 {
    color: #142b4a;
    font-size: 32px;
}

/* Overview */

.section {
    margin-top: 30px;
    background: white;
    padding: 25px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.section h2 {
    color: #142b4a;
    margin-bottom: 15px;
}

.section p {
    margin-bottom: 12px;
    color: #555;
    line-height: 1.6;
}

.section ul {
    padding-left: 25px;
    line-height: 2;
    color: #555;
}

/* Responsive layout */

@media (max-width: 1000px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 800px) {

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .sidebar h2 {
        margin-bottom: 15px;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .cards {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<!-- Sidebar -->

<div class="sidebar">

    <h2>Electoral Commission</h2>

    <a href="dashboard.php">Dashboard</a>

    <a href="voters.php">Voter Management</a>

    <a href="candidates.php">Candidate Management</a>

    <a href="elections.php">Election Management</a>

    <a href="results.php">Election Results</a>

    <a href="logout.php" class="logout">Logout</a>

</div>


<!-- Main Dashboard -->

<div class="main">

    <div class="header">

        <h1>Electoral Commission Dashboard</h1>

        <p>
            Welcome,
            <strong>
                <?php echo htmlspecialchars($user["full_name"]); ?>
            </strong>
        </p>

        <p>Manage voters, candidates and election activities.</p>

    </div>


    <!-- Voter Statistics -->

    <h2 class="section-title">Voter Statistics</h2>

    <div class="cards">

        <div class="card">
            <h3>Total Voters</h3>
            <h1><?php echo $total_voters; ?></h1>
        </div>

        <div class="card">
            <h3>Pending Voter Approvals</h3>
            <h1><?php echo $pending_voters; ?></h1>
        </div>

        <div class="card">
            <h3>Active Voters</h3>
            <h1><?php echo $active_voters; ?></h1>
        </div>

    </div>


    <!-- Candidate Statistics -->

    <h2 class="section-title">Candidate Statistics</h2>

    <div class="cards">

        <div class="card">
            <h3>Total Candidates</h3>
            <h1><?php echo $total_candidates; ?></h1>
        </div>

        <div class="card">
            <h3>Pending Candidate Approvals</h3>
            <h1><?php echo $pending_candidates; ?></h1>
        </div>

    </div>


    <!-- Election Statistics -->

    <h2 class="section-title">Election Statistics</h2>

    <div class="cards">

        <div class="card">
            <h3>Total Elections</h3>
            <h1><?php echo $total_elections; ?></h1>
        </div>

        <div class="card">
            <h3>Active Elections</h3>
            <h1><?php echo $active_elections; ?></h1>
        </div>

        <div class="card">
            <h3>Upcoming Elections</h3>
            <h1><?php echo $upcoming_elections; ?></h1>
        </div>

        <div class="card">
            <h3>Completed Elections</h3>
            <h1><?php echo $completed_elections; ?></h1>
        </div>

    </div>


    <!-- Commission Overview -->

    <div class="section">

        <h2>Commission Overview</h2>

        <p>
            You are logged in as an Electoral Commission officer.
        </p>

        <p>Your responsibilities include:</p>

        <ul>
            <li>Reviewing and approving voter registrations.</li>
            <li>Reviewing candidate applications.</li>
            <li>Creating and managing elections.</li>
            <li>Monitoring election activities and results.</li>
            <li>Ensuring that eligible voters can participate.</li>
        </ul>

    </div>

</div>

</body>
</html>
