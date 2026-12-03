
<?php
session_start();

require_once __DIR__ . "/../config/db.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $message = "Please enter your email and password.";
        $message_type = "error";

    } else {

        try {

            $sql = "SELECT id, full_name, email,
                           password_hash, role, account_status
                    FROM users
                    WHERE email = ?";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result->num_rows == 1) {

                $user = $result->fetch_assoc();

                if (password_verify(
                    $password,
                    $user["password_hash"]
                )) {

                    if ($user["account_status"] == "pending") {

                        $message = "Your account is awaiting Electoral Commission approval.";
                        $message_type = "error";

                    } elseif ($user["account_status"] == "blocked") {

                        $message = "Your account has been blocked. Please contact the Electoral Commission.";
                        $message_type = "error";

                    } elseif ($user["account_status"] == "active") {

                        session_regenerate_id(true);

                        $_SESSION["user_id"] = $user["id"];
                        $_SESSION["full_name"] = $user["full_name"];
                        $_SESSION["email"] = $user["email"];
                        $_SESSION["role"] = $user["role"];

                        switch ($user["role"]) {

                            case "voter":
                                header("Location: ../voter/dashboard.php");
                                exit;

                            case "candidate":
                                header("Location: ../candidate/dashboard.php");
                                exit;

                            case "commission":
                                header("Location: ../commission/dashboard.php");
                                exit;

                            default:
                                session_unset();
                                session_destroy();

                                $message = "Invalid user role.";
                                $message_type = "error";
                                break;
                        }

                    } else {

                        $message = "Your account status is not recognized. Please contact the Electoral Commission.";
                        $message_type = "error";
                    }

                } else {

                    $message = "Incorrect email or password.";
                    $message_type = "error";
                }

            } else {

                $message = "Incorrect email or password.";
                $message_type = "error";
            }

            $stmt->close();

        } catch (mysqli_sql_exception $e) {

            $message = "A database error occurred. Please try again.";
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

<title>Online Voting System | Login</title>

<style>

/* GENERAL SETTINGS */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html, body {
    width: 100%;
    height: 100%;
    font-family: Arial, Helvetica, sans-serif;
}

/* BACKGROUND IMAGE */

body {
    min-height: 100vh;

    background-image: url("../assets/login_background.png");

    background-size: 100% 100%;
    background-position: center;
    background-repeat: no-repeat;

    background-color: #082b55;

    overflow: hidden;
}

/* LOGIN FORM */

.login-form {
    position: absolute;
    inset: 0;

    width: 100%;
    height: 100%;
}

/* DEFAULT MESSAGE AREA */

.notice-cover {

    position: absolute;

    left: 56.5%;
    top: 33.3%;

    width: 37.4%;
    height: 7.1%;

    background: #ffffff;

    border: 1px solid #dbe3ed;
    border-radius: 12px;

    display: flex;
    align-items: center;
    justify-content: center;

    color: #174b85;

    font-size: clamp(11px, 1.1vw, 18px);
    font-weight: 600;

    z-index: 1;
}

/* EMAIL INPUT */

.email-input {

    position: absolute;

    left: 62.7%;
    top: 43.5%;

    width: 30.8%;
    height: 7%;

    padding: 0 10px;

    background: transparent;

    border: none;
    outline: none;

    font-size: clamp(13px, 1.5vw, 25px);

    color: #172b45;

    z-index: 2;
}

.email-input::placeholder {
    color: #858b98;
    opacity: 1;
}

/* PASSWORD INPUT */

.password-input {

    position: absolute;

    left: 62.7%;
    top: 52.4%;

    width: 30.8%;
    height: 7%;

    padding: 0 10px;

    background: transparent;

    border: none;
    outline: none;

    font-size: clamp(13px, 1.5vw, 25px);

    color: #172b45;

    z-index: 2;
}

.password-input::placeholder {
    color: #858b98;
    opacity: 1;
}

/* LOGIN BUTTON */

.login-button {

    position: absolute;

    left: 56.5%;
    top: 62.2%;

    width: 37.4%;
    height: 7%;

    background: transparent;

    border: none;
    border-radius: 12px;

    color: white;

    font-size: clamp(16px, 1.8vw, 28px);
    font-weight: bold;

    cursor: pointer;

    z-index: 2;

    transition: 0.3s;
}

.login-button:hover {
    background: rgba(255,255,255,0.12);
}

/* REGISTER LINK */

.register-link {

    position: absolute;

    left: 78.5%;
    top: 76.1%;

    width: 11%;
    height: 5%;

    display: flex;
    align-items: center;
    justify-content: center;

    color: #0645d8;

    font-size: clamp(12px, 1.4vw, 23px);
    font-weight: bold;

    text-decoration: underline;

    z-index: 2;
}

/* ACTUAL PHP MESSAGES */

.login-message {

    position: absolute;

    left: 56.5%;
    top: 33.3%;

    width: 37.4%;
    min-height: 7.1%;

    padding: 10px;

    display: flex;
    align-items: center;
    justify-content: center;

    text-align: center;

    font-size: clamp(11px, 1vw, 17px);

    border-radius: 12px;

    z-index: 5;
}

.login-message.error {

    background: #fee2e2;

    color: #991b1b;

    border: 1px solid #fecaca;
}

.login-message.success {

    background: #dcfce7;

    color: #166534;

    border: 1px solid #bbf7d0;
}

/* RESPONSIVE SCREEN */

@media (max-width: 700px) {

    body {
        background-size: 100% 100%;
    }

    .email-input,
    .password-input {
        font-size: 12px;
    }

    .login-button {
        font-size: 14px;
    }

    .register-link {
        font-size: 10px;
    }

    .notice-cover {
        font-size: 9px;
    }

}

</style>

</head>

<body>

<!-- FUNCTIONAL LOGIN FORM -->

<form method="POST" action="" class="login-form">

    <input
        type="email"
        name="email"
        class="email-input"
        placeholder="Email Address"
        autocomplete="username"
        required
    >

    <input
        type="password"
        name="password"
        class="password-input"
        placeholder="Password"
        autocomplete="current-password"
        required
    >

    <button type="submit" class="login-button">
        Login
    </button>

    <a href="../voter/register.php" class="register-link">
        Register here
    </a>

</form>

<!-- REPLACE SAMPLE IMAGE ALERT -->

<?php if (empty($message)): ?>

    <div class="notice-cover">
        Secure access to your voting account
    </div>

<?php endif; ?>


<!-- DISPLAY REAL LOGIN MESSAGES -->

<?php if (!empty($message)): ?>

    <div class="login-message <?php echo htmlspecialchars($message_type); ?>">

        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>

    </div>

<?php endif; ?>

</body>
</html>
