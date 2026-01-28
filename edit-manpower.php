<?php
session_start();
if(!isset($_SESSION['user_id'])){
    header("Location: login.php");
    exit;
}

$serverName = "SCG\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "KGOCB_C001",
    "UID" => "sa",
    "PWD" => "123456",
    "TrustServerCertificate" => true
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if (!$conn) die(print_r(sqlsrv_errors(), true));

$selectedDate = $_GET['dt'] ?? date('Y-m-d');

/* SAVE DATA */
if(isset($_POST['save_manpower'])){
    foreach($_POST['dept'] as $i=>$dept){
        $budget = (int)$_POST['budget'][$i];
        $extra  = (int)$_POST['extra'][$i];

        $sql = "
        MERGE DeptManpowerInput t
        USING (SELECT ? DeptName) s
        ON t.DeptName = s.DeptName
        WHEN MATCHED THEN UPDATE SET BudgetManpower=?, ExtraLeaveAbsenteeism=?
        WHEN NOT MATCHED THEN INSERT(DeptName,BudgetManpower,ExtraLeaveAbsenteeism) VALUES(?,?,?);
        ";

        sqlsrv_query($conn,$sql,[$dept,$budget,$extra,$dept,$budget,$extra]);
    }

    header("Location: index.php?dt=$selectedDate");
    exit;
}

/* LOAD DATA */
$deptList=[];
$q=sqlsrv_query($conn,"SELECT DeptName,BudgetManpower,ExtraLeaveAbsenteeism FROM DeptManpowerInput ORDER BY DeptName");
while($r=sqlsrv_fetch_array($q,SQLSRV_FETCH_ASSOC)){
    $deptList[]=$r;
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Edit Department Manpower</title>
<style>
body{font-family:Segoe UI;background:#f4f6f9;padding:20px}
.card{background:#fff;padding:20px;border-radius:10px;max-width:900px;margin:auto;box-shadow:0 4px 15px rgba(0,0,0,.1)}

h2{margin-top:0}

table{width:100%;border-collapse:separate;border-spacing:0 8px}
th{text-align:left;color:#475569}
td{background:#f9fafb;padding:8px;border-radius:8px}

input{padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;width:100%}
input[readonly]{background:#e5e7eb}

.actions{margin-top:15px;text-align:right}

.save{background:#22c55e;color:#fff;padding:8px 16px;border:none;border-radius:6px}
.back{background:#64748b;color:#fff;padding:8px 16px;border:none;border-radius:6px;text-decoration:none}
</style>
</head>
<body>

<div class="card">

<h2>Edit Department Manpower</h2>

<form method="post">

<table>
<tr>
<th>Department</th>
<th>Budget Manpower</th>
<th>Extra Leave / Absenteeism</th>
</tr>

<?php foreach($deptList as $d){ ?>
<tr>
<td><input type="text" name="dept[]" value="<?= htmlspecialchars($d['DeptName']) ?>" readonly></td>
<td><input type="number" name="budget[]" value="<?= $d['BudgetManpower'] ?>"></td>
<td><input type="number" name="extra[]" value="<?= $d['ExtraLeaveAbsenteeism'] ?>"></td>
</tr>
<?php } ?>

</table>

<div class="actions">
<a class="back" href="index.php?dt=<?= $selectedDate ?>">Back</a>
<button class="save" name="save_manpower">Save Changes</button>
</div>

</form>

</div>

</body>
</html>

<?php sqlsrv_close($conn); ?>
