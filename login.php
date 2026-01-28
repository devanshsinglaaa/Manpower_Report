<?php
session_start();

/* ================= DB CONNECTION ================= */
$serverName = "SCG\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "KGOCB_C001",
    "UID" => "sa",
    "PWD" => "123456",
    "TrustServerCertificate" => true
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if (!$conn) die(print_r(sqlsrv_errors(), true));

/* ================= LOGIN HANDLER ================= */
$error = "";

if(isset($_POST['login'])){

    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    if($username=="" || $password==""){
        $error = "Please enter username and password";
    }else{

        $sql = "SELECT id, username, password FROM users_manpower WHERE username = ?";
        $stmt = sqlsrv_query($conn, $sql, [$username]);

        if($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)){

            if($row['password'] === $password){
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['username'] = $row['username'];
                header("Location: index.php");
                exit;
            }else{
                $error = "Invalid password";
            }

        }else{
            $error = "User not found";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Login | Manpower Report</title>
<style>
*{box-sizing:border-box}

body{
    margin:0;
    height:100vh;
    display:flex;
    justify-content:center;
    align-items:center;
    background:linear-gradient(135deg,#0f172a,#1e3a8a,#16a34a);
    font-family:Segoe UI, Arial, sans-serif;
}

/* Card */
.login-card{
    width:380px;
    padding:35px 30px;
    border-radius:14px;
    background:rgba(255,255,255,0.96);
    box-shadow:0 20px 40px rgba(0,0,0,.25);
    animation:fadeIn .6s ease;
}

@keyframes fadeIn{
    from{opacity:0;transform:translateY(15px)}
    to{opacity:1;transform:translateY(0)}
}

.brand{
    text-align:center;
    margin-bottom:25px;
}

.brand h2{
    margin:0;
    color:#0f172a;
    font-weight:700;
}

.brand p{
    margin-top:4px;
    font-size:13px;
    color:#64748b;
}

/* Inputs */
.field{
    margin-bottom:16px;
}

.field label{
    font-size:13px;
    color:#374151;
    display:block;
    margin-bottom:5px;
}

.field input{
    width:100%;
    padding:10px 12px;
    border-radius:6px;
    border:1px solid #cbd5e1;
    font-size:14px;
    outline:none;
}

.field input:focus{
    border-color:#2563eb;
}

/* Button */
.btn{
    width:100%;
    padding:11px;
    background:#2563eb;
    border:none;
    border-radius:6px;
    color:#fff;
    font-weight:600;
    cursor:pointer;
    transition:.2s;
}

.btn:hover{
    background:#1d4ed8;
}

/* Error */
.error{
    background:#fee2e2;
    color:#991b1b;
    padding:8px;
    border-radius:6px;
    font-size:13px;
    text-align:center;
    margin-bottom:12px;
}

.footer{
    margin-top:18px;
    text-align:center;
    font-size:12px;
    color:#64748b;
}
</style>
</head>
<body>

<div class="login-card">

    <div class="brand">
        <h2>Manpower System</h2>
        <p>Department Deployment Dashboard</p>
    </div>

    <?php if($error!=""){ ?>
        <div class="error"><?= $error ?></div>
    <?php } ?>

    <form method="post">

        <div class="field">
            <label>Username</label>
            <input type="text" name="username" required>
        </div>

        <div class="field">
            <label>Password</label>
            <input type="password" name="password" required>
        </div>

        <button class="btn" name="login">Sign In</button>

    </form>

    <div class="footer">
        © <?= date('Y') ?> Manpower Management System
    </div>

</div>

</body>
</html>

<?php sqlsrv_close($conn); ?>
