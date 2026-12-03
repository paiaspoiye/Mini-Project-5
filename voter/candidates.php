
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

// Protect the page
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "voter"
) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Check voter account
$check = $conn->prepare(
    "SELECT account_status FROM users WHERE id = ?"
);
$check->bind_param("i", $user_id);
$check->execute();

$user = $check->get_result()->fetch_assoc();

if (!$user || $user["account_status"] !== "active") {
    die("Your voter account is not active.");
}

// Get election ID from URL
$election_id = filter_input(
    INPUT_GET,
    "election_id",
    FILTER_VALIDATE_INT
);

if (!$election_id || $election_id < 1) {
    die("Invalid election selected.");
}

// Get election details
$election_query = $conn->prepare(
    "SELECT id, election_name, description
     FROM elections
     WHERE id = ? AND status = 'active'"
);

$election_query->bind_param("i", $election_id);
$election_query->execute();

$election = $election_query->get_result()->fetch_assoc();

if (!$election) {
    die("This election is not available for voting.");
}

// Check whether this voter has already voted
$vote_check = $conn->prepare(
    "SELECT id FROM votes
     WHERE election_id = ? AND voter_id = ?"
);

$vote_check->bind_param("ii", $election_id, $user_id);
$vote_check->execute();

$already_voted = $vote_check->get_result()->num_rows > 0;

// Retrieve approved candidates
$candidate_query = $conn->prepare(
    "SELECT c.id, c.party_name, c.manifesto,
            u.full_name
     FROM candidates c
     INNER JOIN users u ON c.user_id = u.id
     WHERE c.election_id = ?
     AND c.approve_status = 'approved'
     ORDER BY u.full_name ASC"
);

$candidate_query->bind_param("i", $election_id);
$candidate_query->execute();

$candidates = $candidate_query->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Election Candidates</title>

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

        .election-info {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .candidate-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .candidate-card h2 {
            color: #142b4a;
            margin-top: 0;
        }

        .party {
            color: #2563eb;
            font-weight: bold;
        }

        .manifesto {
            line-height: 1.6;
            color: #475569;
        }

        .vote-btn {
            display: inline-block;
            background: #1d4ed8;
            color: white;
            padding: 11px 20px;
            border-radius: 7px;
            text-decoration: none;
            margin-top: 12px;
        }

        .vote-btn:hover {
            background: #1e40af;
        }

        .notice {
            background: #dcfce7;
            color: #166534;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .empty {
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        .back {
            display: inline-block;
            margin-bottom: 20px;
            color: #1d4ed8;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="container">

    <a class="back" href="elections.php">
        &larr; Back to Elections
    </a>

    <h1>Election Candidates</h1>

    <div class="election-info">
        <h2>
            <?php echo htmlspecialchars($election["election_name"]); ?>
        </h2>

        <p>
            <?php echo htmlspecialchars(
                $election["description"] ?? "No description available."
            ); ?>
        </p>
    </div>

    <?php if ($already_voted): ?>

        <div class="notice">
            You have already submitted your vote in this election.
        </div>

    <?php endif; ?>

    <?php if ($candidates->num_rows > 0): ?>

        <?php while ($candidate = $candidates->fetch_assoc()): ?>

            <div class="candidate-card">

                <h2>
                    <?php echo htmlspecialchars($candidate["full_name"]); ?>
                </h2>

                <p class="party">
                    Party:
                    <?php echo htmlspecialchars($candidate["party_name"]); ?>
                </p>

                <h3>Manifesto</h3>

                <p class="manifesto">
                    <?php echo nl2br(
                        htmlspecialchars(
                            $candidate["manifesto"] ?? "No manifesto provided."
                        )
                    ); ?>
                </p>

                <?php if (!$already_voted): ?>

                    <a class="vote-btn"
                       href="vote.php?election_id=<?php echo (int)$election_id; ?>&candidate_id=<?php echo (int)$candidate["id"]; ?>">
                        Select Candidate
                    </a>

                <?php endif; ?>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Approved Candidates</h3>
            <p>
                There are currently no approved candidates
                for this election.
            </p>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
