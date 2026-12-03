
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Check login session
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION["user_id"];

// Verify candidate account
$stmt = $conn->prepare("
    SELECT id, full_name
    FROM users
    WHERE id = ? AND role = 'candidate'
    AND account_status = 'active'
");
$stmt->bind_param("i", $user_id);
$stmt->execute();

$userResult = $stmt->get_result();
$user = $userResult->fetch_assoc();
$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$full_name = $user["full_name"];

// Retrieve candidate applications
$stmt = $conn->prepare("
    SELECT
        c.id,
        c.party_name,
        c.manifesto,
        c.photo,
        c.approve_status,
        c.created_at,
        e.election_name,
        e.description,
        e.start_date,
        e.end_time,
        e.status AS election_status
    FROM candidates c
    INNER JOIN elections e ON c.election_id = e.id
    WHERE c.user_id = ?
    ORDER BY c.created_at DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$applications = [];

while ($row = $result->fetch_assoc()) {
    $applications[] = $row;
}

$stmt->close();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusClass($status) {
    if ($status === "approved") return "approved";
    if ($status === "rejected") return "rejected";
    return "pending";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Candidacy | Online Voting System</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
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
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #dce3ef;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 8px;
    transition: 0.3s;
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
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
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

.section-title {
    margin-bottom: 20px;
    color: #14233d;
}

.application {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.application-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 1px solid #edf0f5;
    padding-bottom: 18px;
    margin-bottom: 20px;
}

.application-header h3 {
    color: #14233d;
    margin-bottom: 6px;
}

.application-header p {
    color: #8290a3;
    font-size: 13px;
}

.status {
    padding: 8px 15px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: uppercase;
}

.approved {
    background: #dcfce7;
    color: #15803d;
}

.pending {
    background: #fef3c7;
    color: #b45309;
}

.rejected {
    background: #fee2e2;
    color: #b91c1c;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.detail-box {
    background: #f8fafc;
    padding: 16px;
    border-radius: 9px;
    overflow-wrap: anywhere;
}

.detail-box small {
    display: block;
    color: #8491a3;
    margin-bottom: 8px;
}

.detail-box strong {
    color: #263247;
    line-height: 1.5;
}

.manifesto {
    grid-column: 1 / -1;
}

.candidate-photo {
    width: 120px;
    height: 120px;
    object-fit: cover;
    border-radius: 12px;
    border: 3px solid #e8edf5;
    margin-top: 12px;
}

.no-photo {
    color: #8491a3;
    font-size: 13px;
    margin-top: 10px;
}

.empty {
    background: white;
    padding: 45px 25px;
    text-align: center;
    border-radius: 14px;
}

.empty h3 {
    color: #14233d;
    margin-bottom: 12px;
}

.empty p {
    color: #718096;
    margin-bottom: 22px;
}

.btn {
    display: inline-block;
    padding: 12px 20px;
    background: #d6a936;
    color: #14233d;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
}

.btn:hover {
    background: #edc45d;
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

    .details {
        grid-template-columns: 1fr;
    }

    .manifesto {
        grid-column: auto;
    }
}
</style>
</head>

<body>

<div class="sidebar">

    <div class="logo">ONLINE VOTING</div>

    <h4>Candidate Menu</h4>

    <a href="dashboard.php">Dashboard</a>
    <a href="my_candidacy.php">My Candidacy</a>
    <a href="apply.php">Apply for Election</a>
    <a href="../auth/login.php">Logout</a>

</div>

<div class="main">

    <div class="topbar">
        <div>
            <h2>My Candidacy</h2>
            <p>Welcome, <?php echo h($full_name); ?></p>
        </div>
    </div>

    <div class="welcome">
        <h2>Your Candidate Applications</h2>
        <p>
            View your election applications, party information,
            manifesto and Electoral Commission approval status.
        </p>
    </div>

    <h3 class="section-title">Application Details</h3>

    <?php if (count($applications) > 0): ?>

        <?php foreach ($applications as $application): ?>

            <div class="application">

                <div class="application-header">

                    <div>
                        <h3>
                            <?php echo h($application["election_name"]); ?>
                        </h3>

                        <p>
                            Application ID:
                            #<?php echo h($application["id"]); ?>
                        </p>
                    </div>

                    <span class="status <?php echo statusClass($application["approve_status"]); ?>">
                        <?php echo h($application["approve_status"]); ?>
                    </span>

                </div>

                <div class="details">

                    <div class="detail-box">
                        <small>Candidate Name</small>
                        <strong><?php echo h($full_name); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Party Name</small>
                        <strong><?php echo h($application["party_name"]); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Election Status</small>
                        <strong><?php echo h($application["election_status"]); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Application Date</small>
                        <strong><?php echo h($application["created_at"]); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Election Start Date</small>
                        <strong><?php echo h($application["start_date"]); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Election End Time</small>
                        <strong><?php echo h($application["end_time"]); ?></strong>
                    </div>

                    <div class="detail-box manifesto">
                        <small>My Manifesto</small>
                        <strong><?php echo nl2br(h($application["manifesto"])); ?></strong>
                    </div>

                    <div class="detail-box">
                        <small>Candidate Photograph</small>

                        <?php if (!empty($application["photo"])): ?>

                            <img
                                src="<?php echo h($application["photo"]); ?>"
                                class="candidate-photo"
                                alt="Candidate photograph"
                            >

                        <?php else: ?>

                            <p class="no-photo">No photograph uploaded.</p>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Candidate Application Found</h3>

            <p>
                You have not submitted an application for any election yet.
            </p>

            <a href="apply.php" class="btn">Apply for Election</a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
