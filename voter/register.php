
<?php

require_once __DIR__ . "/../config/db.php";

$message = "";
$message_type = "";

// Check whether the registration form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Collect form information
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // Validate the information

    if (
        empty($full_name) ||
        empty($email) ||
        empty($password) ||
        empty($confirm_password)
    ) {

        $message = "Please fill in all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";

    } else {

        // Hash the password
        $password_hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        try {

            // SQL query
            $sql = "INSERT INTO users
                    (full_name, email, password_hash, role, account_status)
                    VALUES (?, ?, ?, 'voter', 'pending')";

            // Prepare SQL statement
            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                throw new Exception("SQL preparation failed: " . $conn->error);
            }

            // Bind form values
            $stmt->bind_param(
                "sss",
                $full_name,
                $email,
                $password_hash
            );

            // Execute SQL query
            $stmt->execute();

            $message = "Registration successful! Your account is awaiting approval.";
            $message_type = "success";

            $stmt->close();

        } catch (mysqli_sql_exception $e) {

            if ($e->getCode() == 1062) {

                $message = "This email address is already registered.";

            } else {

                $message = "Database error: " . $e->getMessage();

            }

            $message_type = "error";

        } catch (Exception $e) {

            $message = $e->getMessage();
            $message_type = "error";

        }
    }
}

?>

<!DOCTYPE html>
<html>

<head>

    <title>Voter Registration</title>

</head>

<body>

    <h2>Voter Registration</h2>

    <?php if (!empty($message)): ?>

        <p style="color: <?php echo $message_type == 'success' ? 'green' : 'red'; ?>;">

            <?php echo htmlspecialchars($message); ?>

        </p>

    <?php endif; ?>

    <form method="POST" action="">

        <label>Full Name:</label><br>

        <input type="text" name="full_name" required>

        <br><br>

        <label>Email Address:</label><br>

        <input type="email" name="email" required>

        <br><br>

        <label>Password:</label><br>

        <input type="password" name="password" required>

        <br><br>

        <label>Confirm Password:</label><br>

        <input type="password" name="confirm_password" required>

        <br><br>

        <button type="submit">Register</button>

    </form>

</body>

</html>
