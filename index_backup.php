<?php
require __DIR__ . "/vendor/autoload.php";

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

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

/* ================= CSV IMPORT ================= */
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

/* ================= QUERY ================= */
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

/* ================= REAL EXCEL EXPORT ================= */
/* ================= REAL EXCEL EXPORT ================= */
if(isset($_GET['export']) && $_GET['export']=="1"){

    function nz($v){
        if ($v === null || $v === '' || !is_numeric($v)) return 0;
        return $v;
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // ================= HEADERS =================
    $sheet->fromArray([
        "Sr.No","Department","Budget Manpower 205-26","Extra-Leave absenteeism","Total Sanctioned Manpower",
        "Attendance","","",
        "8 Hrs-OT","","",
        "4Hrs/2","","",
        "Rest 8hrs","","",
        "Good Work Deployment","Total Deployed","Deptt GW %","Rest %age","(+ -)","Average Salary"
    ],NULL,"A1");

    $sheet->fromArray([
        "","","","","",
        "M","E","N",
        "M","E","N",
        "M","E","N",
        "M","E","N",
        "","","","","",""
    ],NULL,"A2");

    // Merge grouped headers
    $sheet->mergeCells("F1:H1");
    $sheet->mergeCells("I1:K1");
    $sheet->mergeCells("L1:N1");
    $sheet->mergeCells("O1:Q1");

    // Header style
    $headerStyle = [
        'font' => ['bold' => true, 'color'=>['rgb'=>'FFFFFF']],
        'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER, 'vertical'=>Alignment::VERTICAL_CENTER],
        'fill' => ['fillType'=>'solid','startColor'=>['rgb'=>'16A34A']],
        'borders' => ['allBorders'=>['borderStyle'=>'thin']]
    ];

    $sheet->getStyle("A1:W2")->applyFromArray($headerStyle);

    // ================= DATA =================
    sqlsrv_execute($stmt);
    $row = 3; 
    $sr = 1;

    while($r = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)){

        $ATT = nz($r['M_Att']) + nz($r['E_Att']) + nz($r['N_Att']);
        $OT8 = nz($r['M_OT8']) + nz($r['E_OT8']) + nz($r['N_OT8']);
        $OT4 = nz($r['M_OT4']) + nz($r['E_OT4']) + nz($r['N_OT4']);
        $REST8 = nz($r['M_Rest8']) + nz($r['E_Rest8']) + nz($r['N_Rest8']);

        $GWD = $OT8 + $OT4 + $REST8;
        $TOTAL_DEP = $GWD + $ATT;
        $TOTAL_SANC = nz($r['BudgetManpower']) + nz($r['ExtraLeave']);

        $GW_PCT = $TOTAL_DEP ? ($GWD/$TOTAL_DEP*100) : 0;
        $REST_PCT = $TOTAL_DEP ? ($REST8/$TOTAL_DEP*100) : 0;
        $DIFF = $TOTAL_DEP - $TOTAL_SANC;
        $AVG_SAL = (18000/31) * $TOTAL_DEP;

        $sheet->fromArray([
            $sr++,
            $r['DeptName'],
            nz($r['BudgetManpower']),
            nz($r['ExtraLeave']),
            $TOTAL_SANC,

            nz($r['M_Att']), nz($r['E_Att']), nz($r['N_Att']),
            nz($r['M_OT8']), nz($r['E_OT8']), nz($r['N_OT8']),
            round(nz($r['M_OT4']),1), round(nz($r['E_OT4']),1), round(nz($r['N_OT4']),1),
            nz($r['M_Rest8']), nz($r['E_Rest8']), nz($r['N_Rest8']),

            round($GWD,2),
            round($TOTAL_DEP,2),
            round($GW_PCT,2),
            round($REST_PCT,2),
            round($DIFF,2),
            round($AVG_SAL,2)

        ],NULL,"A$row");

        $row++;
    }

    // ================= FORMAT =================
    $sheet->getStyle("A1:W".($row-1))
          ->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER)
          ->setVertical(Alignment::VERTICAL_CENTER);

    $sheet->getStyle("A1:W".($row-1))
          ->getBorders()->getAllBorders()
          ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

    $sheet->getStyle("C3:W".($row-1))
          ->getNumberFormat()
          ->setFormatCode('0.00');

    $sheet->getStyle("F3:Q".($row-1))
          ->getNumberFormat()
          ->setFormatCode('0');

    foreach(range('A','W') as $col){
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // ================= DOWNLOAD =================
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=manpower_report_$selectedDate.xlsx");

    $writer = new Xlsx($spreadsheet);
    $writer->save("php://output");
    exit;
}


?>

<!-- Your existing HTML UI stays unchanged below -->


<!DOCTYPE html>
<html>
<head>
<title>Manpower Report</title>
<style>
body{font-family:Segoe UI,Arial;background:#f4f6f9;margin:0;padding:20px}
.card{background:#fff;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.1);padding:15px}
.header{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px}
h2{margin:0;color:#1f2937}
.controls form{display:inline-block;margin-right:10px}

button{background:#2563eb;color:#fff;border:none;padding:7px 12px;border-radius:5px;cursor:pointer}
button:hover{background:#1d4ed8}

table{border-collapse:collapse;width:100%;font-size:13px}
th,td{border:1px solid #ccc;padding:5px;text-align:center}
th{background:#16a34a;color:#fff;position:sticky;top:0}
.dept{text-align:left;font-weight:600}

.export{background:#059669}
.export:hover{background:#047857}
</style>
</head>
<body>

<div class="card">

<div class="header">
<h2>Department Wise Manpower Report</h2>
<div class="controls">
<form method="get">
<input type="date" name="dt" value="<?= $selectedDate ?>">
<button>Load</button>
</form>

<form method="post" enctype="multipart/form-data">
<input type="file" name="csv_file" required>
<button name="import_csv">Import CSV</button>
</form>

<a href="?dt=<?= $selectedDate ?>&export=1">
<button class="export">Export to Excel</button>
</a>
</div>
</div>

<table>
<tr>
<th>Sr</th><th>Department</th><th>Budget</th><th>Extra</th><th>Total Sanctioned</th>
<th colspan="3">Attendance</th>
<th colspan="3">8Hrs OT</th>
<th colspan="3">4Hrs/2</th>
<th colspan="3">Rest 8hrs</th>
<th>Good Work Deployment</th><th>Total Deployed</th><th>Dept GW%</th><th>Rest%</th><th>+/-</th><th>Avg Salary</th>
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
sqlsrv_execute($stmt);
$sr=1;
while($r=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)){

$ATT=$r['M_Att']+$r['E_Att']+$r['N_Att'];
$OT8=$r['M_OT8']+$r['E_OT8']+$r['N_OT8'];
$OT4=$r['M_OT4']+$r['E_OT4']+$r['N_OT4'];
$REST8=$r['M_Rest8']+$r['E_Rest8']+$r['N_Rest8'];

$GWD=$OT8+$OT4+$REST8;
$TOTAL_DEP=$GWD+$ATT;
$TOTAL_SANC=$r['BudgetManpower']+$r['ExtraLeave'];
$GW_PCT=$TOTAL_DEP?($GWD/$TOTAL_DEP*100):0;
$REST_PCT=$TOTAL_DEP?($REST8/$TOTAL_DEP*100):0;
$DIFF=$TOTAL_DEP-$TOTAL_SANC;
$AVG_SAL=(18000/31)*$TOTAL_DEP;
?>
<tr>
<td><?= $sr++ ?></td>
<td class="dept"><?= htmlspecialchars($r['DeptName']) ?></td>
<td><?= $r['BudgetManpower'] ?></td>
<td><?= $r['ExtraLeave'] ?></td>
<td><?= $TOTAL_SANC ?></td>
<td><?= $r['M_Att'] ?></td><td><?= $r['E_Att'] ?></td><td><?= $r['N_Att'] ?></td>
<td><?= $r['M_OT8'] ?></td><td><?= $r['E_OT8'] ?></td><td><?= $r['N_OT8'] ?></td>
<td><?= round($r['M_OT4'],1) ?></td><td><?= round($r['E_OT4'],1) ?></td><td><?= round($r['N_OT4'],1) ?></td>
<td><?= $r['M_Rest8'] ?></td><td><?= $r['E_Rest8'] ?></td><td><?= $r['N_Rest8'] ?></td>
<td><?= round($GWD,2) ?></td>
<td><?= round($TOTAL_DEP,2) ?></td>
<td><?= round($GW_PCT,2) ?></td>
<td><?= round($REST_PCT,2) ?></td>
<td><?= round($DIFF,2) ?></td>
<td><?= round($AVG_SAL,2) ?></td>
</tr>
<?php } ?>
</table>

</div>

</body>
</html>

<?php sqlsrv_close($conn); ?>
