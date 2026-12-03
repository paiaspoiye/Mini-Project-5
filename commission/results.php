
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check login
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

if ($user["role"] !== "commission" ||
    $user["account_status"] !== "active") {

    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

// Retrieve all elections
$election_sql = "SELECT id, election_name, description,
                        start_date, end_time, status
                 FROM elections
                 ORDER BY created_at DESC";

$election_result = $conn->query($election_sql);

if (!$election_result) {
    die("Unable to retrieve elections: " . htmlspecialchars($conn->error));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Election Results | Electoral Commission</title>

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

.sidebar {
    width: 240px;
    height: 100vh;
    background: #142b4a;
    position: fixed;
    padding: 25px 15px;
    color: white;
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
}

.sidebar a:hover,
.sidebar a.active {
    background: #294b73;
}

.sidebar .logout {
    background: #a83232;
    margin-top: 25px;
}

.main {
    margin-left: 240px;
    padding: 30px;
}

.header {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
}

.header h1 {
    color: #142b4a;
    margin-bottom: 10px;
}

.header p {
    color: #555;
}

.election-card {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.election-card h2 {
    color: #142b4a;
    margin-bottom: 12px;
}

.election-info {
    color: #666;
    margin-bottom: 18px;
    line-height: 1.7;
}

.status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 5px;
    background: #eee;
    color: #333;
    font-size: 13px;
    margin-bottom: 15px;
}

.status.active {
    background: #d4edda;
    color: #155724;
}

.status.completed {
    background: #d1ecf1;
    color: #0c5460;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #ddd;
}

th {
    background: #142b4a;
    color: white;
}

tr:hover {
    background: #f8f9fa;
}

.total {
    margin-top: 18px;
    padding: 15px;
    background: #f4f6f9;
    border-left: 4px solid #d4a72c;
    color: #142b4a;
    font-weight: bold;
}

.empty {
    background: white;
    padding: 30px;
    border-radius: 10px;
    text-align: center;
    color: #666;
}

@media(max-width: 800px) {

    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .main {
        margin-left: 0;
        padding: 15px;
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

    <a href="results.php" class="active">Election Results</a>

    <a href="../auth/logout.php" class="logout">Logout</a>

</div>


<!-- Main Content -->

<div class="main">

    <div class="header">

        <h1>Election Results</h1>

        <p>
            Welcome,
            <strong>
                <?php echo htmlspecialchars($user["full_name"]); ?>
            </strong>
        </p>

        <p>Monitor candidate performance and voting statistics.</p>

    </div>


    <?php if ($election_result->num_rows > 0): ?>

        <?php while ($election = $election_result->fetch_assoc()): ?>

            <?php

            $election_id = (int) $election["id"];

            // Retrieve candidates and their votes
            $candidate_sql = "
                SELECT
                    c.id,
                    u.full_name,
                    c.party_name,
                    COUNT(v.id) AS total_votes
                FROM candidates c
                INNER JOIN users u ON c.user_id = u.id
                LEFT JOIN votes v
                    ON v.candidate_id = c.id
                    AND v.election_id = c.election_id
                WHERE c.election_id = ?
                AND c.approve_status = 'approved'
                GROUP BY c.id, u.full_name, c.party_name
                ORDER BY total_votes DESC
            ";

            $candidate_stmt = $conn->prepare($candidate_sql);
            $candidate_stmt->bind_param("i", $election_id);
            $candidate_stmt->execute();

            $candidate_result = $candidate_stmt->get_result();

            // Total votes in this election
            $vote_sql = "SELECT COUNT(*) AS total
                         FROM votes
                         WHERE election_id = ?";

            $vote_stmt = $conn->prepare($vote_sql);
            $vote_stmt->bind_param("i", $election_id);
            $vote_stmt->execute();

            $vote_result = $vote_stmt->get_result();
            $vote_row = $vote_result->fetch_assoc();

            $total_votes = (int) $vote_row["total"];

            ?>

            <div class="election-card">

                <h2>
                    <?php echo htmlspecialchars($election["election_name"]); ?>
                </h2>

                <div class="status <?php echo htmlspecialchars($election["status"]); ?>">
                    <?php echo ucfirst(htmlspecialchars($election["status"])); ?>
                </div>

                <div class="election-info">

                    <p>
                        <strong>Description:</strong>
                        <?php echo htmlspecialchars($election["description"] ?? "No description available"); ?>
                    </p>

                    <p>
                        <strong>Start Date:</strong>
                        <?php echo htmlspecialchars($election["start_date"]); ?>
                    </p>

                    <p>
                        <strong>End Date:</strong>
                        <?php echo htmlspecialchars($election["end_time"]); ?>
                    </p>

                </div>

                <h3>Candidate Results</h3>

                <div class="table-container">

                    <table>

                        <thead>

                            <tr>
                                <th>Candidate</th>
                                <th>Political Party</th>
                                <th>Votes</th>
                                <th>Percentage</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($candidate_result->num_rows > 0): ?>

                                <?php while ($candidate = $candidate_result->fetch_assoc()): ?>

                                    <?php

                                    $candidate_votes = (int) $candidate["total_votes"];

                                    $percentage = $total_votes > 0
                                        ? ($candidate_votes / $total_votes) * 100
                                        : 0;

                                    ?>

                                    <tr>

                                        <td>
                                            <?php echo htmlspecialchars($candidate["full_name"]); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($candidate["party_name"] ?? "Independent"); ?>
                                        </td>

                                        <td>
                                            <?php echo $candidate_votes; ?>
                                        </td>

                                        <td>
                                            <?php echo number_format($percentage, 2); ?>%
                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="4">
                                        No approved candidates found for this election.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="total">

                    Total Votes Cast:
                    <?php echo $total_votes; ?>

                </div>

            </div>

            <?php

            $candidate_stmt->close();
            $vote_stmt->close();

            ?>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h2>No Elections Found</h2>
            <p>There are currently no elections in the system.</p>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
