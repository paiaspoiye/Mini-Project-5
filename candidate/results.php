
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Check existing login session
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Verify candidate account
$stmt = $conn->prepare("
    SELECT id, full_name
    FROM users
    WHERE id = ?
    AND role = 'candidate'
    AND account_status = 'active'
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    die("Access denied. Active candidate account required.");
}

// Retrieve results for elections assigned to this candidate
$sql = "
    SELECT
        e.id AS election_id,
        e.election_name,
        e.status AS election_status,
        c.id AS candidate_id,
        u.full_name AS candidate_name,
        c.party_name,
        COUNT(v.id) AS total_votes
    FROM candidates my_candidacy

    INNER JOIN elections e
        ON e.id = my_candidacy.election_id

    INNER JOIN candidates c
        ON c.election_id = e.id
        AND c.approve_status = 'approved'

    INNER JOIN users u
        ON u.id = c.user_id

    LEFT JOIN votes v
        ON v.candidate_id = c.id
        AND v.election_id = e.id

    WHERE my_candidacy.user_id = ?

    GROUP BY
        e.id,
        e.election_name,
        e.status,
        c.id,
        u.full_name,
        c.party_name

    ORDER BY e.id DESC, total_votes DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$elections = [];

while ($row = $result->fetch_assoc()) {
    $election_id = $row["election_id"];

    if (!isset($elections[$election_id])) {
        $elections[$election_id] = [
            "name" => $row["election_name"],
            "status" => $row["election_status"],
            "candidates" => []
        ];
    }

    $elections[$election_id]["candidates"][] = $row;
}

$stmt->close();

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Election Results | Candidate Portal</title>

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

.main {
    margin-left: 250px;
    padding: 35px;
}

.topbar {
    margin-bottom: 30px;
}

.topbar h2 {
    color: #14233d;
}

.topbar p {
    color: #718096;
    margin-top: 6px;
}

.welcome {
    background: linear-gradient(120deg, #142746, #263f65);
    color: white;
    padding: 28px;
    border-radius: 14px;
    margin-bottom: 30px;
}

.welcome h2 {
    margin-bottom: 10px;
}

.welcome p {
    color: #d5dfed;
    line-height: 1.6;
}

.election-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.election-card h3 {
    color: #14233d;
    margin-bottom: 10px;
}

.election-status {
    display: inline-block;
    padding: 7px 13px;
    background: #e0f2fe;
    color: #0369a1;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: uppercase;
    margin-bottom: 20px;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #edf0f5;
}

th {
    background: #101d35;
    color: white;
}

tr:hover {
    background: #f8fafc;
}

.total {
    margin-top: 20px;
    padding: 15px;
    background: #f8fafc;
    border-radius: 8px;
    font-weight: bold;
}

.empty {
    background: white;
    padding: 40px;
    text-align: center;
    border-radius: 14px;
    color: #718096;
}

.back-btn {
    display: inline-block;
    margin-top: 20px;
    padding: 12px 20px;
    background: #d6a936;
    color: #14233d;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
}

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

    table {
        min-width: 550px;
    }

    .table-wrapper {
        overflow-x: auto;
    }
}
</style>

</head>

<body>

<div class="sidebar">

    <div class="logo">ONLINE VOTING</div>

    <h4>Candidate Menu</h4>

    <a href="dashboard.php">Dashboard</a>
    <a href="profile.php">My Profile</a>
    <a href="election_info.php">Election Information</a>
    <a href="my_candidacy.php">My Candidacy</a>
    <a href="results.php" class="active">Election Results</a>
    <a href="settings.php">Account Settings</a>
    <a href="../auth/logout.php">Logout</a>

</div>

<div class="main">

    <div class="topbar">
        <h2>Election Results</h2>
        <p>Welcome, <?php echo h($user["full_name"]); ?></p>
    </div>

    <div class="welcome">
        <h2>Election Results Overview</h2>
        <p>
            View the current voting results for elections
            in which you are participating.
        </p>
    </div>

    <?php if (count($elections) > 0): ?>

        <?php foreach ($elections as $election): ?>

            <?php
            $total_votes = 0;

            foreach ($election["candidates"] as $candidate) {
                $total_votes += (int)$candidate["total_votes"];
            }
            ?>

            <div class="election-card">

                <h3><?php echo h($election["name"]); ?></h3>

                <span class="election-status">
                    <?php echo h($election["status"]); ?>
                </span>

                <h4>Candidate Voting Results</h4>

                <div class="table-wrapper">

                    <table>
                        <thead>
                            <tr>
                                <th>Candidate Name</th>
                                <th>Party</th>
                                <th>Total Votes</th>
                                <th>Vote Percentage</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($election["candidates"] as $candidate): ?>

                            <?php
                            $votes = (int)$candidate["total_votes"];

                            $percentage = $total_votes > 0
                                ? ($votes / $total_votes) * 100
                                : 0;
                            ?>

                            <tr>
                                <td><?php echo h($candidate["candidate_name"]); ?></td>

                                <td><?php echo h($candidate["party_name"]); ?></td>

                                <td><?php echo $votes; ?></td>

                                <td><?php echo number_format($percentage, 2); ?>%</td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

                <div class="total">
                    Total Votes Cast: <?php echo $total_votes; ?>
                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Election Results Available</h3>
            <p>
                You are not currently assigned to an election
                with approved candidates.
            </p>
        </div>

    <?php endif; ?>

    <a href="dashboard.php" class="back-btn">
        Back to Dashboard
    </a>

</div>

</body>
</html>
