<?php
include "koneksi.php";

if (isset($_POST['register'])) {
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $public_key = "PUBLIC_KEY_DUMMY";
    $private_key = "PRIVATE_KEY_DUMMY";

    $query = "INSERT INTO users (username, password, public_key, private_key_encrypted)
              VALUES ('$username', '$password', '$public_key', '$private_key')";

    if (mysqli_query($conn, $query)) {
        $success = "Register berhasil!";
    } else {
        $error = "Register gagal!";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register SignDoc</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-5">

            <div class="card shadow">
                <div class="card-header text-center bg-primary text-white">
                    <h4>Register SignDoc</h4>
                </div>

                <div class="card-body">

                    <?php if (isset($success)) { ?>
                        <div class="alert alert-success"><?= $success; ?></div>
                    <?php } ?>

                    <?php if (isset($error)) { ?>
                        <div class="alert alert-danger"><?= $error; ?></div>
                    <?php } ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label>Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label>Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>

                        <button type="submit" name="register" class="btn btn-primary w-100">
                            Register
                        </button>
                    </form>

                    <div class="text-center mt-3">
                        <a href="login.php">Sudah punya akun? Login</a>
                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>