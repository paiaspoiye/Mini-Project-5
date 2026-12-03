
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

$message = "";
$message_type = "";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];

// Confirm that the logged-in user is an active candidate
$user_stmt = $conn->prepare(
    "SELECT role, account_status FROM users WHERE id = ?"
);
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if (!$user || $user["role"] !== "candidate" ||
    $user["account_status"] !== "active") {
    header("Location: ../auth/login.php");
    exit();
}

// Process candidate application
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $election_id = (int) ($_POST["election_id"] ?? 0);
    $party_name = trim($_POST["party_name"] ?? "");
    $manifesto = trim($_POST["manifesto"] ?? "");
    $photo = null;

    if ($election_id <= 0 || $party_name === "" || $manifesto === "") {
        $message = "Please complete all required fields.";
        $message_type = "error";
    } else {

        // Confirm that the selected election is open for applications
        $election_stmt = $conn->prepare(
            "SELECT id FROM elections
             WHERE id = ? AND status = 'upcoming'"
        );
        $election_stmt->bind_param("i", $election_id);
        $election_stmt->execute();
        $election = $election_stmt->get_result()->fetch_assoc();
        $election_stmt->close();

        if (!$election) {
            $message = "The selected election is not available for applications.";
            $message_type = "error";
        } else {

            // Prevent duplicate applications
            $check_stmt = $conn->prepare(
                "SELECT id FROM candidates
                 WHERE user_id = ? AND election_id = ?"
            );
            $check_stmt->bind_param("ii", $user_id, $election_id);
            $check_stmt->execute();
            $existing = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();

            if ($existing) {
                $message = "You have already applied for this election.";
                $message_type = "error";
            } else {

                // Handle optional candidate photo
                $upload_error = false;

                if (isset($_FILES["photo"]) &&
                    $_FILES["photo"]["error"] !== UPLOAD_ERR_NO_FILE) {

                    if ($_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {
                        $message = "There was a problem uploading your photo.";
                        $upload_error = true;
                    } elseif ($_FILES["photo"]["size"] > 2 * 1024 * 1024) {
                        $message = "Photo must not exceed 2 MB.";
                        $upload_error = true;
                    } else {

                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mime = finfo_file(
                            $finfo,
                            $_FILES["photo"]["tmp_name"]
                        );
                        finfo_close($finfo);

                        $allowed_types = [
                            "image/jpeg" => "jpg",
                            "image/png" => "png",
                            "image/webp" => "webp"
                        ];

                        if (!isset($allowed_types[$mime])) {
                            $message = "Only JPG, PNG and WEBP photos are allowed.";
                            $upload_error = true;
                        } else {

                            $upload_dir = __DIR__ . "/uploads/";

                            if (!is_dir($upload_dir)) {
                                mkdir($upload_dir, 0755, true);
                            }

                            $filename = bin2hex(random_bytes(16)) .
                                "." . $allowed_types[$mime];

                            if (move_uploaded_file(
                                $_FILES["photo"]["tmp_name"],
                                $upload_dir . $filename
                            )) {
                                $photo = "uploads/" . $filename;
                            } else {
                                $message = "Unable to save the uploaded photo.";
                                $upload_error = true;
                            }
                        }
                    }
                }

                if (!$upload_error) {

                    $status = "pending";

                  
                $insert_stmt = $conn->prepare(
                 "INSERT INTO candidates
                (user_id, election_id, party_name, manifesto,
                 photo, approve_status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())"
                    );


                    $insert_stmt->bind_param(
                        "iissss",
                        $user_id,
                        $election_id,
                        $party_name,
                        $manifesto,
                        $photo,
                        $status
                    );

                    if ($insert_stmt->execute()) {
                        $message = "Application submitted successfully! Waiting for Electoral Commission approval.";
                        $message_type = "success";
                    } else {
                        if ($photo !== null &&
                            file_exists(__DIR__ . "/" . $photo)) {
                            unlink(__DIR__ . "/" . $photo);
                        }

                        $message = "Application failed: " . $insert_stmt->error;
                        $message_type = "error";
                    }

                    $insert_stmt->close();
                }
            }
        }
    }
}

// Get upcoming elections
$elections = $conn->query(
    "SELECT id, election_name, start_date, end_time
     FROM elections
     WHERE status = 'upcoming'
     ORDER BY start_date ASC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidate Application</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
        }

        .container {
            max-width: 700px;
            margin: 20px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
        }

        h2 {
            margin-top: 0;
            color: #123b67;
        }

        .description {
            color: #64748b;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin: 18px 0 8px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
        }

        textarea {
            min-height: 140px;
            resize: vertical;
        }

        button {
            width: 100%;
            padding: 14px;
            margin-top: 25px;
            border: none;
            border-radius: 7px;
            background: #123b67;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #1d568f;
        }

        .message {
            padding: 13px;
            margin-bottom: 18px;
            border-radius: 7px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .back {
            display: inline-block;
            margin-top: 20px;
            color: #123b67;
            text-decoration: none;
        }

        .note {
            margin-top: 15px;
            color: #64748b;
            font-size: 13px;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>Candidate Application</h2>

    <p class="description">
        Complete the form below to apply as a candidate
        in an upcoming election.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <label>Select Election</label>

        <select name="election_id" required>
            <option value="">-- Choose Election --</option>

            <?php while ($row = $elections->fetch_assoc()): ?>
                <option value="<?= (int) $row["id"] ?>"
                    <?= isset($_POST["election_id"]) &&
                        (int) $_POST["election_id"] === (int) $row["id"]
                        ? "selected" : "" ?>>
                    <?= htmlspecialchars($row["election_name"]) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label>Political Party Name</label>

        <input
            type="text"
            name="party_name"
            placeholder="Enter your party name"
            maxlength="120"
            value="<?= htmlspecialchars($_POST["party_name"] ?? "") ?>"
            required
        >

        <label>Election Manifesto</label>

        <textarea
            name="manifesto"
            placeholder="Describe your plans and promises to voters..."
            required
        ><?= htmlspecialchars($_POST["manifesto"] ?? "") ?></textarea>

        <label>Candidate Photo</label>

        <input
            type="file"
            name="photo"
            accept=".jpg,.jpeg,.png,.webp"
        >

        <p class="note">
            Accepted formats: JPG, PNG and WEBP. Maximum size: 2 MB.
            Photo is optional.
        </p>

        <button type="submit">Submit Application</button>

    </form>

    <a class="back" href="dashboard.php">
        &larr; Back to Candidate Dashboard
    </a>

</div>

</body>
</html>