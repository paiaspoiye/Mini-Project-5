
<?php

session_start();

require_once __DIR__ . "/../config/db.php";

// Check commission login
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

// Verify commission account
$user_id = (int) $_SESSION["user_id"];

$sql = "SELECT role, account_status FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$commission = $result->fetch_assoc();
$stmt->close();

if (
    !$commission ||
    $commission["role"] !== "commission" ||
    $commission["account_status"] !== "active"
) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit();
}

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Process Commission actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } else {

        $action = $_POST["action"] ?? "";

        // APPROVE PENDING CANDIDATE ACCOUNT
        if ($action === "approve_account") {

            $candidate_user_id = filter_input(
                INPUT_POST,
                "candidate_user_id",
                FILTER_VALIDATE_INT
            );

            if (!$candidate_user_id) {

                $message = "Invalid candidate account.";
                $message_type = "error";

            } else {

                $update_sql = "
                    UPDATE users
                    SET account_status = 'active'
                    WHERE id = ?
                    AND role = 'candidate'
                    AND account_status = 'pending'
                ";

                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("i", $candidate_user_id);
                $update_stmt->execute();

                if ($update_stmt->affected_rows === 1) {

                    $message = "Candidate account successfully approved. The candidate can now log in.";
                    $message_type = "success";

                } else {

                    $message = "Candidate account was not changed. It may already have been reviewed.";
                    $message_type = "error";
                }

                $update_stmt->close();
            }

        }

        // APPROVE OR REJECT CANDIDACY APPLICATION
        elseif (in_array($action, ["approve", "reject"], true)) {

            $candidate_id = filter_input(
                INPUT_POST,
                "candidate_id",
                FILTER_VALIDATE_INT
            );

            $allowed_actions = [
                "approve" => "approved",
                "reject" => "rejected"
            ];

            if (!$candidate_id) {

                $message = "Invalid candidate application.";
                $message_type = "error";

            } else {

                $new_status = $allowed_actions[$action];

                $update_sql = "
                    UPDATE candidates
                    SET approve_status = ?
                    WHERE id = ?
                    AND approve_status = 'pending'
                ";

                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param(
                    "si",
                    $new_status,
                    $candidate_id
                );

                $update_stmt->execute();

                if ($update_stmt->affected_rows === 1) {

                    $message = "Candidate application successfully " . $new_status . ".";
                    $message_type = "success";

                } else {

                    $message = "Application was not changed. It may already have been reviewed.";
                    $message_type = "error";
                }

                $update_stmt->close();
            }

        } else {

            $message = "Invalid action.";
            $message_type = "error";
        }
    }
}

// Get pending candidate accounts
$accounts_sql = "
    SELECT id, full_name, email, created_at
    FROM users
    WHERE role = 'candidate'
    AND account_status = 'pending'
    ORDER BY created_at DESC
";

$accounts_result = $conn->query($accounts_sql);

// Get candidate application statistics
$stats_sql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(approve_status = 'pending'), 0) AS pending,
        COALESCE(SUM(approve_status = 'approved'), 0) AS approved,
        COALESCE(SUM(approve_status = 'rejected'), 0) AS rejected
    FROM candidates
";

$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get all candidate applications
$list_sql = "
    SELECT
        c.id AS application_id,
        u.full_name,
        u.email,
        c.party_name,
        c.manifesto,
        c.photo,
        c.approve_status,
        c.created_at,
        e.election_name
    FROM candidates c
    INNER JOIN users u ON c.user_id = u.id
    INNER JOIN elections e ON c.election_id = e.id
    ORDER BY c.created_at DESC
";

$candidates_result = $conn->query($list_sql);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Candidate Management</title>

<style>

* {
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    margin: 0;
    background: #f3f5fa;
    color: #263247;
}

.container {
    max-width: 1400px;
    margin: auto;
    padding: 30px 20px;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.header h1 {
    color: #153657;
}

.back {
    background: #153f65;
    color: white;
    padding: 12px 18px;
    border-radius: 7px;
    text-decoration: none;
}

.back:hover {
    background: #204f78;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    border-left: 4px solid #e8b832;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.stat-card h3 {
    font-size: 14px;
    color: #718096;
}

.stat-card p {
    font-size: 27px;
    font-weight: bold;
    margin-bottom: 0;
}

.content {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
    overflow-x: auto;
    margin-bottom: 25px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.application-table {
    min-width: 1050px;
}

th, td {
    padding: 14px;
    border-bottom: 1px solid #e5e9f0;
    text-align: left;
    vertical-align: top;
}

th {
    background: #f5f7fa;
    color: #153657;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: capitalize;
}

.pending {
    background: #fff2cf;
    color: #936400;
}

.approved {
    background: #dff5e7;
    color: #176534;
}

.rejected {
    background: #fde2e2;
    color: #a32121;
}

button {
    border: none;
    padding: 9px 12px;
    border-radius: 5px;
    cursor: pointer;
    margin: 3px;
    font-weight: bold;
}

.approve {
    background: #16834b;
    color: white;
}

.approve:hover {
    background: #11663a;
}

.reject {
    background: #c83c3c;
    color: white;
}

.reject:hover {
    background: #a52d2d;
}

.message {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.success {
    background: #e2f5e9;
    color: #176534;
}

.error {
    background: #fde8e8;
    color: #a32121;
}

.candidate-photo {
    width: 65px;
    height: 65px;
    object-fit: cover;
    border-radius: 8px;
}

.manifesto {
    max-width: 230px;
    white-space: normal;
    overflow-wrap: anywhere;
    line-height: 1.5;
}

.empty {
    text-align: center;
    color: #718096;
    padding: 25px;
}

.section-description {
    color: #718096;
    margin-top: -8px;
    margin-bottom: 20px;
}

@media(max-width: 750px) {
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 450px) {
    .stats {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>Candidate Management</h1>

        <a href="dashboard.php" class="back">
            ← Back to Dashboard
        </a>

    </div>

    <?php if (!empty($message)): ?>

        <div class="message <?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>


    <!-- PENDING CANDIDATE ACCOUNTS -->

    <div class="content">

        <h2>Pending Candidate Accounts</h2>

        <p class="section-description">
            Review and approve newly registered candidate accounts.
            Approved candidates can log in and submit their candidacy applications.
        </p>

        <table>

            <thead>
                <tr>
                    <th>Account ID</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Registration Date</th>
                    <th>Account Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($accounts_result->num_rows > 0): ?>

                    <?php while ($account = $accounts_result->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?php echo (int)$account["id"]; ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["full_name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["email"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["created_at"]); ?>
                            </td>

                            <td>
                                <span class="status pending">Pending</span>
                            </td>

                            <td>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="candidate_user_id"
                                        value="<?php echo (int)$account["id"]; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="approve"
                                        name="action"
                                        value="approve_account"
                                        onclick="return confirm('Approve this candidate account?')"
                                    >
                                        Approve Account
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No pending candidate accounts found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>


    <!-- APPLICATION STATISTICS -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Applications</h3>
            <p><?php echo (int)$stats["total"]; ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Applications</h3>
            <p><?php echo (int)$stats["pending"]; ?></p>
        </div>

        <div class="stat-card">
            <h3>Approved Applications</h3>
            <p><?php echo (int)$stats["approved"]; ?></p>
        </div>

        <div class="stat-card">
            <h3>Rejected Applications</h3>
            <p><?php echo (int)$stats["rejected"]; ?></p>
        </div>

    </div>


    <!-- CANDIDATE APPLICATIONS -->

    <div class="content">

        <h2>Candidate Applications</h2>

        <p class="section-description">
            Review the election applications submitted by approved candidate accounts.
        </p>

        <table class="application-table">

            <thead>

                <tr>
                    <th>ID</th>
                    <th>Candidate</th>
                    <th>Election</th>
                    <th>Party</th>
                    <th>Manifesto</th>
                    <th>Photo</th>
                    <th>Status</th>
                    <th>Application Date</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php if ($candidates_result->num_rows > 0): ?>

                    <?php while ($candidate = $candidates_result->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?php echo (int)$candidate["application_id"]; ?>
                            </td>

                            <td>
                                <strong>
                                    <?php echo htmlspecialchars($candidate["full_name"]); ?>
                                </strong>
                                <br>
                                <small>
                                    <?php echo htmlspecialchars($candidate["email"]); ?>
                                </small>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($candidate["election_name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($candidate["party_name"]); ?>
                            </td>

                            <td>
                                <div class="manifesto">
                                    <?php echo nl2br(htmlspecialchars($candidate["manifesto"])); ?>
                                </div>
                            </td>

                            <td>

                                <?php if (!empty($candidate["photo"])): ?>

                                    <img
                                        src="../candidate/<?php echo htmlspecialchars($candidate["photo"]); ?>"
                                        class="candidate-photo"
                                        alt="Candidate photo"
                                    >

                                <?php else: ?>

                                    No photo

                                <?php endif; ?>

                            </td>

                            <td>

                                <span class="status <?php echo htmlspecialchars($candidate["approve_status"]); ?>">
                                    <?php echo htmlspecialchars($candidate["approve_status"]); ?>
                                </span>

                            </td>

                            <td>
                                <?php echo htmlspecialchars($candidate["created_at"]); ?>
                            </td>

                            <td>

                                <?php if ($candidate["approve_status"] === "pending"): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="candidate_id"
                                            value="<?php echo (int)$candidate["application_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="approve"
                                            name="action"
                                            value="approve"
                                        >
                                            Approve
                                        </button>

                                        <button
                                            type="submit"
                                            class="reject"
                                            name="action"
                                            value="reject"
                                            onclick="return confirm('Are you sure you want to reject this application?')"
                                        >
                                            Reject
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <strong>Reviewed</strong>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty">
                            No candidate applications submitted yet.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>
