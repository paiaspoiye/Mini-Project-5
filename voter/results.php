
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "voter") {
    header("Location: ../auth/login.php");
    exit;
}

// Get active and completed elections with their approved candidates
$sql = "SELECT
            e.id AS election_id,
            e.election_name,
            e.status,
            c.id AS candidate_id,
            c.party_name,
            u.full_name,
            COUNT(v.id) AS vote_count
        FROM elections e
        INNER JOIN candidates c
            ON e.id = c.election_id
        INNER JOIN users u
            ON c.user_id = u.id
        LEFT JOIN votes v
            ON c.id = v.candidate_id
            AND e.id = v.election_id
        WHERE e.status IN ('active', 'completed')
            AND c.approve_status = 'approved'
        GROUP BY
            e.id, e.election_name, e.status,
            c.id, c.party_name, u.full_name
        ORDER BY e.id DESC, vote_count DESC";

$result = $conn->query($sql);

$elections = [];

while ($row = $result->fetch_assoc()) {
    $id = $row["election_id"];

    if (!isset($elections[$id])) {
        $elections[$id] = [
            "name" => $row["election_name"],
            "status" => $row["status"],
            "candidates" => [],
            "total_votes" => 0
        ];
    }

    $votes = (int)$row["vote_count"];

    $elections[$id]["candidates"][] = [
        "name" => $row["full_name"],
        "party" => $row["party_name"],
        "votes" => $votes
    ];

    $elections[$id]["total_votes"] += $votes;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Election Results</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: 30px;
        }

        .container {
            max-width: 1000px;
            margin: auto;
        }

        h1 {
            color: #1e293b;
            text-align: center;
        }

        .election-card {
            background: white;
            padding: 25px;
            margin: 25px 0;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            background: #dcfce7;
            color: #166534;
            border-radius: 20px;
            font-size: 13px;
            text-transform: capitalize;
        }

        .candidate {
            padding: 15px;
            margin-top: 15px;
            background: #f8fafc;
            border-radius: 8px;
        }

        .candidate h3 {
            margin: 0 0 8px;
            color: #1e293b;
        }

        .progress {
            background: #e2e8f0;
            height: 12px;
            border-radius: 10px;
            overflow: hidden;
            margin-top: 10px;
        }

        .bar {
            background: #2563eb;
            height: 100%;
        }

        .total {
            font-weight: bold;
            color: #2563eb;
            margin-top: 15px;
        }

        .back {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 20px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 6px;
        }

        .empty {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Election Results</h1>

    <p style="text-align:center;">
        View the current voting results for available elections.
    </p>

    <?php if (empty($elections)): ?>

        <div class="empty">
            <h3>No Results Available</h3>
            <p>There are currently no active or completed elections with approved candidates.</p>
        </div>

    <?php else: ?>

        <?php foreach ($elections as $election): ?>

            <div class="election-card">

                <h2>
                    <?= htmlspecialchars($election["name"]) ?>
                </h2>

                <span class="status">
                    <?= htmlspecialchars($election["status"]) ?>
                </span>

                <p class="total">
                    Total Votes: <?= $election["total_votes"] ?>
                </p>

                <?php foreach ($election["candidates"] as $candidate): ?>

                    <?php
                    $percentage = 0;

                    if ($election["total_votes"] > 0) {
                        $percentage = (
                            $candidate["votes"] /
                            $election["total_votes"]
                        ) * 100;
                    }
                    ?>

                    <div class="candidate">

                        <h3>
                            <?= htmlspecialchars($candidate["name"]) ?>
                        </h3>

                        <p>
                            Party:
                            <?= htmlspecialchars($candidate["party"]) ?>
                        </p>

                        <p>
                            Votes: <?= $candidate["votes"] ?>
                        </p>

                        <p>
                            Percentage:
                            <?= number_format($percentage, 1) ?>%
                        </p>

                        <div class="progress">
                            <div class="bar"
                                style="width: <?= $percentage ?>%;">
                            </div>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <a href="dashboard.php" class="back">
        Return to Dashboard
    </a>

</div>

</body>
</html>
