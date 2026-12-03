
<?php

require_once __DIR__ . "/../config/db.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Collect form information
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // Validate empty fields
    if (
        empty($full_name) ||
        empty($email) ||
        empty($password) ||
        empty($confirm_password)
    ) {

        $message = "Please fill in all fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $message_type = "error";

    } else {

        try {

            // Hash password
            $password_hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert candidate account
            $sql = "INSERT INTO users
                    (full_name, email, password_hash, role, account_status)
                    VALUES (?, ?, ?, 'candidate', 'pending')";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "sss",
                $full_name,
                $email,
                $password_hash
            );

            $stmt->execute();

            $stmt->close();

            $message = "Candidate registration successful! Your account is waiting for Electoral Commission approval.";
            $message_type = "success";

        } catch (mysqli_sql_exception $e) {

            if ($e->getCode() == 1062) {

                $message = "This email address is already registered.";

            } else {

                $message = "Registration failed. Please try again.";

            }

            $message_type = "error";

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Candidate Registration</title>

<style>

* {
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f3f5fa;
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    padding: 20px;
}

.register-box {
    background: white;
    width: 100%;
    max-width: 450px;
    padding: 35px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
}

h2 {
    color: #153657;
    text-align: center;
    margin-bottom: 10px;
}

.subtitle {
    color: #718096;
    text-align: center;
    margin-bottom: 25px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
    color: #263247;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #ccd3df;
    border-radius: 7px;
    margin-bottom: 18px;
}

input:focus {
    outline: none;
    border-color: #28618d;
}

button {
    width: 100%;
    padding: 14px;
    background: #153f65;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 16px;
    cursor: pointer;
}

button:hover {
    background: #e0ae2f;
    color: #10243e;
}

.message {
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 20px;
    line-height: 1.5;
}

.success {
    background: #e2f5e9;
    color: #176534;
}

.error {
    background: #fde8e8;
    color: #a32121;
}

.links {
    text-align: center;
    margin-top: 20px;
    line-height: 2;
}

a {
    color: #28618d;
    text-decoration: none;
}

a:hover {
    text-decoration: underline;
}

</style>

</head>

<body>

<div class="register-box">

    <h2>Candidate Registration</h2>

    <p class="subtitle">
        Register to participate in the election process.
    </p>

    <?php if (!empty($message)): ?>

        <div class="message <?php echo $message_type; ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>


    <form method="POST" action="">

        <label>Full Name</label>

        <input
            type="text"
            name="full_name"
            placeholder="Enter your full name"
            required
        >


        <label>Email Address</label>

        <input
            type="email"
            name="email"
            placeholder="Enter your email"
            required
        >


        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Minimum 8 characters"
            minlength="8"
            required
        >


        <label>Confirm Password</label>

        <input
            type="password"
            name="confirm_password"
            placeholder="Confirm your password"
            minlength="8"
            required
        >


        <button type="submit">
            Register as Candidate
        </button>

    </form>


    <div class="links">

        Already registered?
        <a href="../auth/login.php">Login here</a>

        <br>

        <a href="../voter/register.php">Register as a voter instead</a>

    </div>

</div>

</body>

</html>
