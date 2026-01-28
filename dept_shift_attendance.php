<?php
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

/* CSV import same as before */
if (isset($_POST['import_csv']) && isset($_FILES['csv_file'])) {
    if ($_FILES['csv_file']['error'] === 0) {
        $h = fopen($_FILES['csv_file']['tmp_name'], "r");
        fgetcsv($h);
        while (($r = fgetcsv($h, 1000, ",")) !== false) {
            $dept = trim($r[0]);
            $budget = (int)$r[1];
            $extra = (int)$r[2];

            $merge = "
            MERGE DeptManpowerInput AS t
            USING (SELECT ? AS DeptName) s
            ON t.DeptName=s.DeptName
            WHEN MATCHED THEN UPDATE SET BudgetManpower=?, ExtraLeaveAbsenteeism=?
            WHEN NOT MATCHED THEN
              INSERT(DeptName,BudgetManpower,ExtraLeaveAbsenteeism)
              VALUES(?,?,?);";

            sqlsrv_query($conn, $merge, [$dept,$budget,$extra,$dept,$budget,$extra]);
        }
        fclose($h);
    }
}

$sql = "
SELECT 
 e.DeptId,
 e.dept AS DeptName,
 ISNULL(m.BudgetManpower,0) AS BudgetManpower,
 ISNULL(m.ExtraLeaveAbsenteeism,0) AS ExtraLeave,

 SUM(CASE WHEN d.ShiftId=8  AND ISNULL(d.LM_ABS,0)=0 THEN 1 ELSE 0 END) AS M_Att,
 SUM(CASE WHEN d.ShiftId=2  AND ISNULL(d.LM_ABS,0)=0 THEN 1 ELSE 0 END) AS E_Att,
 SUM(CASE WHEN d.ShiftId=10 AND ISNULL(d.LM_ABS,0)=0 THEN 1 ELSE 0 END) AS N_Att,

 SUM(CASE WHEN d.ShiftId=8  AND d.TotHrs>8 THEN 1 ELSE 0 END) AS M_OT8,
 SUM(CASE WHEN d.ShiftId=2  AND d.TotHrs>8 THEN 1 ELSE 0 END) AS E_OT8,
 SUM(CASE WHEN d.ShiftId=10 AND d.TotHrs>8 THEN 1 ELSE 0 END) AS N_OT8,

 SUM(CASE WHEN d.ShiftId=8  AND d.TotHrs>4 THEN d.TotHrs/8.0 ELSE 0 END) AS M_OT4,
 SUM(CASE WHEN d.ShiftId=2  AND d.TotHrs>4 THEN d.TotHrs/8.0 ELSE 0 END) AS E_OT4,
 SUM(CASE WHEN d.ShiftId=10 AND d.TotHrs>4 THEN d.TotHrs/8.0 ELSE 0 END) AS N_OT4,

 SUM(CASE WHEN d.ShiftId=8  AND d.TotHrs>=8 AND (d.IsWO=1 OR d.IsPH=1) THEN 1 ELSE 0 END) AS M_Rest8,
 SUM(CASE WHEN d.ShiftId=2  AND d.TotHrs>=8 AND (d.IsWO=1 OR d.IsPH=1) THEN 1 ELSE 0 END) AS E_Rest8,
 SUM(CASE WHEN d.ShiftId=10 AND d.TotHrs>=8 AND (d.IsWO=1 OR d.IsPH=1) THEN 1 ELSE 0 END) AS N_Rest8

FROM empinfo e
LEFT JOIN DailyAtten d ON e.emp_code=d.emp_code AND d.Dt=? AND d.ShiftId IN (8,2,10)
LEFT JOIN DeptManpowerInput m ON m.DeptName=e.dept
GROUP BY e.DeptId,e.dept,m.BudgetManpower,m.ExtraLeaveAbsenteeism
ORDER BY e.DeptId
";

$stmt = sqlsrv_query($conn, $sql, [$selectedDate]);
if(!$stmt){ echo "<pre>";print_r(sqlsrv_errors());exit; }
?>

<!DOCTYPE html>
<html>
<head>
<title>Manpower Report</title>
<style>
body{font-family:Arial}
table{border-collapse:collapse;width:100%}
th,td{border:1px solid #000;padding:5px;text-align:center}
th{background:#0a7a0a;color:#fff}
.dept{text-align:left;font-weight:bold}
.topbox{background:#eee;padding:10px;margin-bottom:10px}
</style>
</head>
<body>

<h2 align="center">Department Wise Shift Attendance</h2>

<div class="topbox">
<form method="get" style="display:inline">
Date <input type="date" name="dt" value="<?= $selectedDate ?>">
<button>Load</button>
</form>

<form method="post" enctype="multipart/form-data" style="display:inline;margin-left:20px">
<input type="file" name="csv_file" required>
<button name="import_csv">Import CSV</button>
</form>
</div>

<table>
<tr>
<th>Sr</th><th>Department</th><th>Budget</th><th>Extra</th><th>Total Sanctioned</th>
<th colspan="3">Attendance</th>
<th colspan="3">8 Hrs OT</th>
<th colspan="3">4 Hrs/2</th>
<th colspan="3">Rest 8hrs</th>
<th>Good Work Deployment</th>
<th>Total Deployed</th>
<th>Deptt GW %</th>
<th>Rest %age</th>
<th>(+ -)</th>
<th>Average Salary</th>
</tr>
<tr>
<th></th><th></th><th></th><th></th><th></th>
<th>M</th><th>E</th><th>N</th>
<th>M</th><th>E</th><th>N</th>
<th>M</th><th>E</th><th>N</th>
<th>M</th><th>E</th><th>N</th>
<th></th><th></th><th></th><th></th><th></th><th></th>
</tr>

<?php
$sr=1;
while($r=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)){

$ATT = $r['M_Att']+$r['E_Att']+$r['N_Att'];
$OT8 = $r['M_OT8']+$r['E_OT8']+$r['N_OT8'];
$OT4 = $r['M_OT4']+$r['E_OT4']+$r['N_OT4'];
$REST8 = $r['M_Rest8']+$r['E_Rest8']+$r['N_Rest8'];

$GWD = $OT8 + $OT4 + $REST8;
$TOTAL_DEP = $GWD + $ATT;
$TOTAL_SANC = $r['BudgetManpower'] + $r['ExtraLeave'];

$GW_PCT = $TOTAL_DEP>0 ? ($GWD/$TOTAL_DEP*100):0;
$REST_PCT = $TOTAL_DEP>0 ? ($REST8/$TOTAL_DEP*100):0;
$DIFF = $TOTAL_DEP - $TOTAL_SANC;
$AVG_SAL = (18000/31)*$TOTAL_DEP;
?>
<tr>
<td><?= $sr++ ?></td>
<td class="dept"><?= htmlspecialchars($r['DeptName']) ?></td>
<td><?= $r['BudgetManpower'] ?></td>
<td><?= $r['ExtraLeave'] ?></td>
<td><?= $TOTAL_SANC ?></td>

<td><?= $r['M_Att'] ?></td><td><?= $r['E_Att'] ?></td><td><?= $r['N_Att'] ?></td>
<td><?= $r['M_OT8'] ?></td><td><?= $r['E_OT8'] ?></td><td><?= $r['N_OT8'] ?></td>
<td><?= number_format($r['M_OT4'],1) ?></td><td><?= number_format($r['E_OT4'],1) ?></td><td><?= number_format($r['N_OT4'],1) ?></td>
<td><?= $r['M_Rest8'] ?></td><td><?= $r['E_Rest8'] ?></td><td><?= $r['N_Rest8'] ?></td>

<td><?= number_format($GWD,2) ?></td>
<td><?= number_format($TOTAL_DEP,2) ?></td>
<td><?= number_format($GW_PCT,2) ?></td>
<td><?= number_format($REST_PCT,2) ?></td>
<td><?= number_format($DIFF,2) ?></td>
<td><?= number_format($AVG_SAL,2) ?></td>
</tr>
<?php } ?>
</table>

</body>
</html>

<?php sqlsrv_close($conn); ?>
