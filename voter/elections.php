
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Only logged-in voters can access this page
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "voter") {
    header("Location: ../auth/login.php");
    exit;
}

$message = "";

// Check voter account status
$user_id = $_SESSION["user_id"];

$check = $conn->prepare(
    "SELECT account_status FROM users WHERE id = ?"
);
$check->bind_param("i", $user_id);
$check->execute();
$user = $check->get_result()->fetch_assoc();

if (!$user || $user["account_status"] !== "active") {
    die("Your voter account is not active.");
}

// Get active elections
$sql = "SELECT * FROM elections WHERE status = 'active' ORDER BY id DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Elections</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
        }

        .container {
            max-width: 1000px;
            margin: auto;
        }

        h1 {
            color: #142b4a;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 30px;
        }

        .election-card {
            background: white;
            padding: 25px;
            margin-bottom: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.07);
        }

        .status {
            display: inline-block;
            background: #dcfce7;
            color: #166534;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .vote-btn {
            display: inline-block;
            background: #1d4ed8;
            color: white;
            padding: 11px 20px;
            text-decoration: none;
            border-radius: 7px;
            margin-top: 12px;
        }

        .vote-btn:hover {
            background: #1e40af;
        }

        .empty {
            background: white;
            padding: 25px;
            border-radius: 10px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Available Elections</h1>
    <p class="subtitle">
        Welcome, <?php echo htmlspecialchars($_SESSION["full_name"]); ?>.
        Select an active election to participate.
    </p>

    <?php if ($result && $result->num_rows > 0): ?>

        <?php while ($election = $result->fetch_assoc()): ?>

            <div class="election-card">

                <h2>
                    <?php echo htmlspecialchars($election["election_name"]); ?>
                </h2>

                <p>
                    <?php
                    echo htmlspecialchars(
                        $election["description"] ?? "No description available."
                    );
                    ?>
                </p>

                <span class="status">ACTIVE</span>

                <br>

                <a class="vote-btn"
                   href="candidates.php?election_id=<?php echo (int)$election["id"]; ?>">
                    View Candidates
                </a>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Active Elections</h3>
            <p>There are currently no active elections available.</p>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
