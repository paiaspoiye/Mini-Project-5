
<?php

require_once __DIR__ . "/config/db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($full_name === "" || $email === "" || $password === "") {

        $message = "Please complete all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";

    } else {

        try {

            // Check whether email already exists
            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();

            $result = $check->get_result();

            if ($result->num_rows > 0) {

                $message = "This email is already registered.";

            } else {

                // Securely hash the password
                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create active commission account
                $sql = "INSERT INTO users
                        (full_name, email, password_hash, role, account_status)
                        VALUES (?, ?, ?, 'commission', 'active')";

                $stmt = $conn->prepare($sql);

                $stmt->bind_param(
                    "sss",
                    $full_name,
                    $email,
                    $password_hash
                );

                if ($stmt->execute()) {

                    $message = "Commission account created successfully!";

                } else {

                    $message = "Unable to create account.";

                }

                $stmt->close();
            }

            $check->close();

        } catch (mysqli_sql_exception $e) {

            $message = "Database error: " . $e->getMessage();

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Create Commission Account</title>
</head>

<body>

    <h2>Create Electoral Commission Account</h2>

    <p><?php echo htmlspecialchars($message); ?></p>

    <form method="POST">

        <label>Full Name:</label><br>
        <input type="text" name="full_name" required>

        <br><br>

        <label>Email Address:</label><br>
        <input type="email" name="email" required>

        <br><br>

        <label>Password:</label><br>
        <input type="password" name="password"
               minlength="8" required>

        <br><br>

        <button type="submit">Create Commission Account</button>

    </form>

</body>
</html>
