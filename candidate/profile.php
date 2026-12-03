
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Check whether the user is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Get candidate information
$sql = "SELECT
            u.full_name,
            u.email,
            u.account_status,
            c.party_name,
            c.manifesto,
            c.approve_status,
            c.created_at,
            e.election_name
        FROM users u
        LEFT JOIN candidates c ON c.user_id = u.id
        LEFT JOIN elections e ON e.id = c.election_id
        WHERE u.id = ? AND u.role = 'candidate'
        ORDER BY c.created_at DESC
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$candidate = $result->fetch_assoc();

$stmt->close();

// Verify candidate account
if (!$candidate) {
    die("Candidate profile not found.");
}

function clean($value) {
    return htmlspecialchars($value ?? "", ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidate Profile</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f2f5fa;
            color: #222;
        }

        .header {
            background: #101d3a;
            color: white;
            padding: 22px 35px;
        }

        .header h2 {
            color: #f4c542;
            margin-bottom: 5px;
        }

        .container {
            max-width: 900px;
            margin: 35px auto;
            padding: 20px;
        }

        .profile-card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .profile-card h2 {
            color: #101d3a;
            margin-bottom: 25px;
            border-bottom: 2px solid #f4c542;
            padding-bottom: 12px;
        }

        .profile-item {
            padding: 15px 0;
            border-bottom: 1px solid #eee;
        }

        .profile-item strong {
            display: block;
            color: #101d3a;
            margin-bottom: 7px;
        }

        .profile-item span {
            color: #555;
            line-height: 1.6;
        }

        .status {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 20px;
            background: #e8f5e9;
            color: #237a35 !important;
            font-weight: bold;
        }

        .back-btn {
            display: inline-block;
            margin-top: 25px;
            padding: 12px 20px;
            background: #101d3a;
            color: white;
            text-decoration: none;
            border-radius: 6px;
        }

        .back-btn:hover {
            background: #263d70;
        }

        @media (max-width: 600px) {
            .header {
                padding: 20px;
            }

            .profile-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

    <div class="header">
        <h2>Candidate Profile</h2>
        <p>Online Voting System</p>
    </div>

    <div class="container">

        <div class="profile-card">

            <h2>My Personal Information</h2>

            <div class="profile-item">
                <strong>Full Name</strong>
                <span><?php echo clean($candidate["full_name"]); ?></span>
            </div>

            <div class="profile-item">
                <strong>Email Address</strong>
                <span><?php echo clean($candidate["email"]); ?></span>
            </div>

            <div class="profile-item">
                <strong>Party Name</strong>
                <span><?php echo clean($candidate["party_name"] ?? "Not provided"); ?></span>
            </div>

            <div class="profile-item">
                <strong>Election</strong>
                <span><?php echo clean($candidate["election_name"] ?? "Not assigned"); ?></span>
            </div>

            <div class="profile-item">
                <strong>Manifesto</strong>
                <span><?php echo nl2br(clean($candidate["manifesto"] ?? "No manifesto provided.")); ?></span>
            </div>

            <div class="profile-item">
                <strong>Candidate Approval Status</strong>
                <span><?php echo clean($candidate["approve_status"] ?? "Not submitted"); ?></span>
            </div>

            <div class="profile-item">
                <strong>Account Status</strong>
                <span class="status">
                    <?php echo clean($candidate["account_status"]); ?>
                </span>
            </div>

            <a href="dashboard.php" class="back-btn">
                Back to Dashboard
            </a>

        </div>

    </div>

</body>
</html>
