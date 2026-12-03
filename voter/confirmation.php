
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "voter") {
    header("Location: ../auth/login.php");
    exit;
}

$voter_id = $_SESSION["user_id"];
$election_id = filter_input(INPUT_GET, "election_id", FILTER_VALIDATE_INT);

if (!$election_id) {
    die("Invalid election.");
}

$sql = "SELECT e.election_name, u.full_name, c.party_name, v.voted_at
        FROM votes v
        INNER JOIN elections e ON v.election_id = e.id
        INNER JOIN candidates c ON v.candidate_id = c.id
        INNER JOIN users u ON c.user_id = u.id
        WHERE v.voter_id = ? AND v.election_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $voter_id, $election_id);
$stmt->execute();

$result = $stmt->get_result();
$vote = $result->fetch_assoc();

if (!$vote) {
    die("No recorded vote was found for this election.");
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Vote Confirmation</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            text-align: center;
            padding: 50px 15px;
        }

        .confirmation {
            background: white;
            max-width: 550px;
            margin: auto;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        h1 {
            color: #16a34a;
        }

        .details {
            text-align: left;
            background: #f8fafc;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }

        a {
            display: inline-block;
            margin-top: 25px;
            padding: 12px 22px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 6px;
        }
    </style>
</head>

<body>

<div class="confirmation">

    <h1>✓ Vote Successfully Submitted!</h1>

    <p>Your vote has been recorded successfully.</p>

    <div class="details">
        <p><strong>Election:</strong>
            <?= htmlspecialchars($vote["election_name"]) ?>
        </p>

        <p><strong>Candidate:</strong>
            <?= htmlspecialchars($vote["full_name"]) ?>
        </p>

        <p><strong>Party:</strong>
            <?= htmlspecialchars($vote["party_name"]) ?>
        </p>

        <p><strong>Date and Time:</strong>
            <?= htmlspecialchars($vote["voted_at"]) ?>
        </p>
    </div>

    <a href="dashboard.php">Return to Dashboard</a>

</div>

</body>
</html>
