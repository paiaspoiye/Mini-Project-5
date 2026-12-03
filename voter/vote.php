
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Allow only logged-in users
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

// Verify user role and account status directly from database
$user_check = $conn->prepare(
    "SELECT role, account_status
     FROM users
     WHERE id = ?"
);

$user_check->bind_param("i", $user_id);
$user_check->execute();

$current_user = $user_check->get_result()->fetch_assoc();
$user_check->close();

if (
    !$current_user ||
    $current_user["role"] !== "voter" ||
    $current_user["account_status"] !== "active"
) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Get election and candidate IDs
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $election_id = filter_input(
        INPUT_POST,
        "election_id",
        FILTER_VALIDATE_INT
    );

    $candidate_id = filter_input(
        INPUT_POST,
        "candidate_id",
        FILTER_VALIDATE_INT
    );

} else {

    $election_id = filter_input(
        INPUT_GET,
        "election_id",
        FILTER_VALIDATE_INT
    );

    $candidate_id = filter_input(
        INPUT_GET,
        "candidate_id",
        FILTER_VALIDATE_INT
    );
}

if (!$election_id || !$candidate_id) {
    die("Invalid election or candidate selection.");
}

// Process vote submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";

    } else {

        try {

            // Start transaction
            $conn->begin_transaction();

            // Recheck voter account
            $check_user = $conn->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                 AND role = 'voter'
                 AND account_status = 'active'
                 FOR UPDATE"
            );

            $check_user->bind_param("i", $user_id);
            $check_user->execute();

            $active_user = $check_user->get_result()->fetch_assoc();
            $check_user->close();

            if (!$active_user) {
                throw new Exception("Your voter account is not active.");
            }

            // Recheck election and candidate immediately before voting
            $verify_sql = "
                SELECT
                    e.election_name,
                    e.status AS election_status,
                    c.id AS candidate_id,
                    c.party_name,
                    c.approve_status,
                    u.full_name
                FROM elections e
                INNER JOIN candidates c
                    ON c.election_id = e.id
                INNER JOIN users u
                    ON u.id = c.user_id
                WHERE e.id = ?
                AND c.id = ?
                FOR UPDATE
            ";

            $verify = $conn->prepare($verify_sql);

            $verify->bind_param(
                "ii",
                $election_id,
                $candidate_id
            );

            $verify->execute();

            $selected_candidate = $verify->get_result()->fetch_assoc();
            $verify->close();

            if (
                !$selected_candidate ||
                $selected_candidate["election_status"] !== "active" ||
                $selected_candidate["approve_status"] !== "approved"
            ) {
                throw new Exception(
                    "This candidate or election is no longer available for voting."
                );
            }

            // Check whether voter has already voted
            $check_vote = $conn->prepare(
                "SELECT id
                 FROM votes
                 WHERE election_id = ?
                 AND voter_id = ?
                 LIMIT 1"
            );

            $check_vote->bind_param(
                "ii",
                $election_id,
                $user_id
            );

            $check_vote->execute();

            $already_voted = $check_vote->get_result()->num_rows > 0;
            $check_vote->close();

            if ($already_voted) {

                throw new Exception(
                    "You have already voted in this election."
                );

            }

            // Insert vote
            $insert = $conn->prepare(
                "INSERT INTO votes
                 (election_id, candidate_id, voter_id)
                 VALUES (?, ?, ?)"
            );

            $insert->bind_param(
                "iii",
                $election_id,
                $candidate_id,
                $user_id
            );

            $insert->execute();
            $insert->close();

            // Commit vote
            $conn->commit();

            header(
                "Location: confirmation.php?election_id=" . $election_id
            );

            exit;

        } catch (mysqli_sql_exception $e) {

            $conn->rollback();

            if ($e->getCode() == 1062) {

                $message = "You have already voted in this election.";

            } else {

                $message = "Unable to submit your vote. Please try again.";
            }

            $message_type = "error";

        } catch (Exception $e) {

            $conn->rollback();

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}

// Load candidate and election information for display
$sql = "
    SELECT
        e.election_name,
        c.id AS candidate_id,
        c.party_name,
        u.full_name
    FROM elections e
    INNER JOIN candidates c
        ON c.election_id = e.id
    INNER JOIN users u
        ON u.id = c.user_id
    WHERE e.id = ?
    AND e.status = 'active'
    AND c.id = ?
    AND c.approve_status = 'approved'
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "ii",
    $election_id,
    $candidate_id
);

$stmt->execute();

$candidate = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$candidate) {
    die("This candidate is not available for this election.");
}

// Check whether voter has already voted
$check_vote = $conn->prepare(
    "SELECT id
     FROM votes
     WHERE election_id = ?
     AND voter_id = ?"
);

$check_vote->bind_param(
    "ii",
    $election_id,
    $user_id
);

$check_vote->execute();

$already_voted = $check_vote->get_result()->num_rows > 0;
$check_vote->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Confirm Your Vote</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 30px;
    background: #f1f5f9;
    font-family: Arial, sans-serif;
    color: #1e293b;
}

.container {
    max-width: 600px;
    margin: 50px auto;
    background: white;
    padding: 35px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
}

h1 {
    color: #142b4a;
}

.candidate {
    background: #eff6ff;
    padding: 20px;
    border-radius: 10px;
    margin: 20px 0;
}

button {
    background: #1d4ed8;
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 16px;
}

button:hover {
    background: #1e40af;
}

.cancel {
    display: inline-block;
    margin-left: 12px;
    color: #475569;
    text-decoration: none;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 15px;
}

</style>

</head>

<body>

<div class="container">

    <h1>Confirm Your Vote</h1>

    <p>Please review your selected candidate carefully.</p>

    <?php if ($message): ?>

        <div class="error">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <div class="candidate">

        <h2>
            <?php echo htmlspecialchars($candidate["full_name"]); ?>
        </h2>

        <p>
            <strong>Party:</strong>
            <?php echo htmlspecialchars($candidate["party_name"]); ?>
        </p>

        <p>
            <strong>Election:</strong>
            <?php echo htmlspecialchars($candidate["election_name"]); ?>
        </p>

    </div>

    <?php if ($already_voted): ?>

        <p>You have already voted in this election.</p>

    <?php else: ?>

        <p>
            <strong>Are you sure you want to submit your vote?</strong>
        </p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
            >

            <input
                type="hidden"
                name="election_id"
                value="<?php echo (int)$election_id; ?>"
            >

            <input
                type="hidden"
                name="candidate_id"
                value="<?php echo (int)$candidate_id; ?>"
            >

            <button
                type="submit"
                onclick="return confirm('Are you sure you want to submit your vote? This action cannot be undone.');"
            >
                Confirm and Submit Vote
            </button>

            <a
                class="cancel"
                href="candidates.php?election_id=<?php echo (int)$election_id; ?>"
            >
                Cancel
            </a>

        </form>

    <?php endif; ?>

</div>

</body>
</html>
