
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check whether user is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

// Verify candidate account
$user_id = $_SESSION["user_id"];

$sql = "SELECT id, full_name, role, account_status
        FROM users
        WHERE id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

// Security check
if (
    !$user ||
    $user["role"] !== "candidate" ||
    $user["account_status"] !== "active"
) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

$full_name = htmlspecialchars($user["full_name"]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Candidate Dashboard | Online Voting System</title>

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

/* Main layout */

.container {
    display: flex;
    min-height: 100vh;
}

/* Sidebar */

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
    text-transform: uppercase;
}

.sidebar a {
    display: block;
    color: #dce5f1;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 8px;
    transition: 0.3s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #244568;
    color: #f4c542;
}

.logout {
    margin-top: 45px;
    border-top: 1px solid #344a64;
    padding-top: 20px;
}

/* Main content */

.main {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

/* Top bar */

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 30px;
}

.topbar h2 {
    font-size: 25px;
}

.profile {
    background: white;
    padding: 12px 18px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

/* Welcome banner */

.welcome {
    background: linear-gradient(120deg, #153657, #28618d);
    color: white;
    padding: 35px;
    border-radius: 15px;
    margin-bottom: 30px;
}

.welcome h1 {
    font-size: 28px;
    margin-bottom: 12px;
}

.welcome p {
    color: #dce8f5;
    line-height: 1.6;
}

/* Dashboard cards */

.section-title {
    margin-bottom: 20px;
    font-size: 21px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 35px;
}

.card {
    display: block;
    background: white;
    padding: 25px;
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
    border-left: 4px solid #e8b832;
    transition: 0.3s;
    text-decoration: none;
    color: inherit;
}

.card:hover {
    transform: translateY(-4px);
}

.card .icon {
    font-size: 27px;
    margin-bottom: 15px;
}

.card h3 {
    font-size: 17px;
    margin-bottom: 10px;
}

.card p {
    color: #718096;
    font-size: 14px;
    line-height: 1.5;
}

/* Quick actions */

.actions {
    background: white;
    padding: 25px;
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.actions h2 {
    margin-bottom: 20px;
}

.action-links {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.action-links a {
    background: #153f65;
    color: white;
    text-decoration: none;
    padding: 13px 20px;
    border-radius: 8px;
    font-size: 14px;
    transition: 0.3s;
}

.action-links a:hover {
    background: #e0ae2f;
    color: #10243e;
}

/* Footer */

.footer {
    margin-top: 35px;
    text-align: center;
    color: #8995a5;
    font-size: 13px;
}

/* Responsive layout */

@media (max-width: 900px) {
    .cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .container {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 20px;
    }

    .cards {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome {
        padding: 25px;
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

        <p class="menu-title">Candidate Menu</p>

        <a href="dashboard.php" class="active">⌂ Dashboard</a>

        <a href="profile.php">♙ My Profile</a>

        <a href="election_info.php">▣ Election Information</a>

        <a href="my_candidacy.php">🗳️ My Candidacy</a>

        <a href="results.php">📊 Election Results</a>

        <a href="account.php">⚙ Account Settings</a>

        <div class="logout">
            <a href="logout.php">⇥ Logout</a>
        </div>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main">

        <div class="topbar">

            <h2>Candidate Dashboard</h2>

            <div class="profile">
                👤 <?php echo $full_name; ?>
            </div>

        </div>

        <!-- WELCOME SECTION -->

        <section class="welcome">

            <h1>Welcome, <?php echo $full_name; ?>!</h1>

            <p>
                Welcome to your Candidate Portal.
                Manage your candidate information,
                follow election activities and stay
                updated throughout the election process.
            </p>

        </section>

        <!-- DASHBOARD CARDS -->

        <h2 class="section-title">Candidate Overview</h2>

        <div class="cards">

            <a href="profile.php" class="card">

                <div class="icon">👤</div>

                <h3>My Profile</h3>

                <p>
                    View and manage your candidate
                    profile information.
                </p>

            </a>

            <a href="my_candidacy.php" class="card">

                <div class="icon">🗳️</div>

                <h3>My Candidacy</h3>

                <p>
                    Check your election application,
                    approval status and manifesto.
                </p>

            </a>

            <a href="results.php" class="card">

                <div class="icon">📊</div>

                <h3>Election Results</h3>

                <p>
                    Follow election results and
                    monitor your election performance.
                </p>

            </a>

        </div>

        <!-- QUICK ACTIONS -->

        <section class="actions">

            <h2>Quick Actions</h2>

            <div class="action-links">

                <a href="profile.php">My Profile</a>

                <a href="election_info.php">Election Information</a>

                <a href="my_candidacy.php">My Candidacy</a>

                <a href="results.php">View Results</a>

                <a href="logout.php">Logout</a>

            </div>

        </section>

        <!-- FOOTER -->

        <div class="footer">

            Online Voting System | Secure • Transparent • Reliable

            <br><br>

            © <?php echo date("Y"); ?> All Rights Reserved.

        </div>

    </main>

</div>

</body>
</html>
