<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth.php';
require_login();

require __DIR__ . '/config/database.php';

$activePage = 'reports';
$records = [];
$error = '';

$totalServices = 0;
$totalPayment = '0.00';
$totalPay = 0;
$totalReturn = 0;

$monthNames = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];

$yearInput = $_GET['year'] ?? date('Y');
$monthInput = $_GET['month'] ?? date('n');

$year = is_string($yearInput)
    ? filter_var(
        $yearInput,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1000, 'max_range' => 9998]]
    )
    : false;

$month = is_string($monthInput)
    ? filter_var(
        $monthInput,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 12]]
    )
    : false;

if ($year === false || $month === false) {
    $error = 'Select a valid month and year.';
    $year = (int) date('Y');
    $month = (int) date('n');
}

$periodLabel = $month === 0
    ? 'Year ' . $year
    : $monthNames[$month] . ' ' . $year;

if ($error === '') {
    $startDate = new DateTimeImmutable(
        sprintf('%04d-%02d-01', $year, $month === 0 ? 1 : $month)
    );

    $endDate = $month === 0
        ? $startDate->modify('+1 year')
        : $startDate->modify('+1 month');

    $fromAndWhere = "
        FROM service_requests r
        JOIN departments d ON d.id = r.department_id
        JOIN service_types t ON t.id = r.service_type_id
        JOIN handlers h ON h.id = r.handler_id
        WHERE (
            (r.status = 'completed'
             AND r.payment_date >= :pay_start
             AND r.payment_date < :pay_end)
            OR
            (r.status = 'returned'
             AND r.returned_at >= :return_start
             AND r.returned_at < :return_end)
        )
    ";
    $params = [
        'pay_start' => $startDate->format('Y-m-d'),
        'pay_end' => $endDate->format('Y-m-d'),
        'return_start' => $startDate->format('Y-m-d 00:00:00'),
        'return_end' => $endDate->format('Y-m-d 00:00:00'),
    ];

    try {
        $statement = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_services,
                SUM(CASE WHEN r.status = 'completed' THEN 1 ELSE 0 END) AS total_pay,
                SUM(CASE WHEN r.status = 'returned' THEN 1 ELSE 0 END) AS total_return,
                COALESCE(SUM(CASE WHEN r.status = 'completed' THEN r.estimated_cost ELSE 0 END), 0) AS total_payment
             $fromAndWhere"
        );

        $statement->execute($params);
        $summary = $statement->fetch(PDO::FETCH_ASSOC);

        $totalServices = (int) $summary['total_services'];
        $totalPay = (int) $summary['total_pay'];
        $totalReturn = (int) $summary['total_return'];
        $totalPayment = $summary['total_payment'];

        $statement = $pdo->prepare(
            "SELECT
                r.id,
                r.uid,
                r.requester_name,
                d.name AS department_name,
                t.name AS service_type_name,
                r.estimated_cost,
                CASE WHEN r.status = 'completed' THEN r.payment_date ELSE DATE(r.returned_at) END AS outcome_date,
                r.reference_no,
                r.status,
                h.name AS handler_name
             $fromAndWhere
             ORDER BY outcome_date DESC, r.id DESC"
        );

        $statement->execute($params);
        $records = $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        error_log('Service report: ' . $exception->getMessage());
        $error = 'The report could not be displayed. Please try again.';
    }
}
$exportRequested = ($_GET['export'] ?? null) === 'excel';

if ($exportRequested && $error === '') {
    require __DIR__ . '/vendor/autoload.php';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Service Report');

    // Report heading and outcome summary.
    $sheet->mergeCells('A1:G1');
    $sheet->setCellValue('A1', 'USM Service Report');

    $sheet->mergeCells('A2:G2');
    $sheet->setCellValue('A2', $periodLabel);

    $sheet->setCellValue('A3', 'Pay outcomes');
    $sheet->setCellValue('B3', $totalPay);

    $sheet->setCellValue('C3', 'Return outcomes');
    $sheet->setCellValue('D3', $totalReturn);

    $sheet->setCellValue('E3', 'Paid total (RM)');
    $sheet->setCellValue('F3', (float) $totalPayment);
    $sheet->getStyle('F3')
        ->getNumberFormat()
        ->setFormatCode('#,##0.00');

    // Tajuk lajur
    $sheet->fromArray([
        'Outcome Date',
        'Name',
        'Department',
        'Service Type',
        'Reference No.',
        'Total (RM)',
        'Status',
    ], null, 'A5');

    $row = 6;

    foreach ($records as $record) {
        // Simpan teks sebagai teks, termasuk Reference Number.
        $textCells = [
            'B' => $record['requester_name'],
            'C' => $record['department_name'],
            'D' => $record['service_type_name'],
            'E' => $record['reference_no'] ?? '',
            'G' => $record['status'] === 'completed' ? 'Pay' : 'Return',
        ];

        foreach ($textCells as $column => $value) {
            $sheet->setCellValueExplicit(
                $column . $row,
                (string) $value,
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
        }

        if ($record['status'] === 'completed') {
            $sheet->setCellValue('F' . $row, (float) $record['estimated_cost']);
        }

        $sheet->setCellValue(
            'A' . $row,
            \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(
                new DateTimeImmutable($record['outcome_date'])
            )
        );

        $row++;
    }

    $lastDataRow = $row - 1;

    if ($records) {
        $sheet->getStyle('F6:F' . $lastDataRow)
            ->getNumberFormat()
            ->setFormatCode('#,##0.00');

        $sheet->getStyle('A6:A' . $lastDataRow)
            ->getNumberFormat()
            ->setFormatCode('dd/mm/yyyy');

        $sheet->setAutoFilter('A5:G' . $lastDataRow);

        $sheet->getStyle('A6:G' . $lastDataRow)
            ->getAlignment()
            ->setVertical(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP
            );
    }

    // Total row below the table
    $sheet->mergeCells('A' . $row . ':E' . $row);
    $sheet->setCellValue('A' . $row, 'TOTAL · ' . $totalServices . ' records');
    $sheet->setCellValue('F' . $row, (float) $totalPayment);

    $sheet->getStyle('A' . $row . ':G' . $row)
        ->getFont()
        ->setBold(true);

    $sheet->getStyle('F' . $row)
        ->getNumberFormat()
        ->setFormatCode('#,##0.00');

    // Formatting
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(18);

    $sheet->getStyle('A5:G5')->getFont()
        ->setBold(true)
        ->getColor()
        ->setARGB('FFFFFFFF');

    $sheet->getStyle('A5:G5')->getFill()
        ->setFillType(
            \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
        )
        ->getStartColor()
        ->setARGB('FF6026A4');

    $sheet->getRowDimension(5)->setRowHeight(28);
    $sheet->freezePane('A6');

    $widths = [
        'A' => 18,
        'B' => 28,
        'C' => 32,
        'D' => 42,
        'E' => 28,
        'F' => 20,
        'G' => 16,
    ];

    foreach ($widths as $column => $width) {
        $sheet->getColumnDimension($column)->setWidth($width);
    }

    $sheet->getStyle('A5:G' . $row)
        ->getAlignment()
        ->setWrapText(true);

    $filename = $month === 0
        ? sprintf('service-report-%04d.xlsx', $year)
        : sprintf(
            'service-report-%04d-%02d.xlsx',
            $year,
            $month
        );

    // Sediakan fail sepenuhnya sebelum menghantarnya.
    $temporaryFile = tempnam(sys_get_temp_dir(), 'usm_excel_');

    if ($temporaryFile === false) {
        $error = 'The Excel file could not be prepared.';
    } else {
        try {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx(
                $spreadsheet
            );

            $writer->save($temporaryFile);

            header(
                'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
            header(
                'Content-Disposition: attachment; filename="' .
                $filename . '"'
            );
            header('Content-Length: ' . filesize($temporaryFile));

            readfile($temporaryFile);
            exit;
        } catch (Throwable $exception) {
            error_log('Excel export: ' . $exception->getMessage());
            $error = 'Excel export failed. Please try again.';
        } finally {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }

            $spreadsheet->disconnectWorksheets();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Reports | USM Services</title>

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/app.css?v=20261203-active-report-polish">

    <script src="<?= APP_BASE ?>/assets/js/app.js?v=20261203-active-report-polish" defer></script>
</head>

<body class="workspace amdi-type">
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="dashboard-area">
        <header class="dashboard-header">
            <h1>Service Reports</h1>

            <form method="post" action="<?= APP_BASE ?>/logout.php">
                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <button type="submit" class="logout-button">
                    Log Out ↗
                </button>
            </form>
        </header>

        <main class="dashboard-main" id="main-content" tabindex="-1">


            <form method="get"
                  action="<?= APP_BASE ?>/reports.php"
                  class="report-filter">

                <div>
                    <label for="month">Month</label>

                    <select id="month" name="month">
                        <option value="0" <?= $month === 0 ? 'selected' : '' ?>>
                            All months
                        </option>

                        <?php foreach ($monthNames as $number => $name): ?>
                            <option
                                value="<?= $number ?>"
                                <?= $month === $number ? 'selected' : '' ?>
                            >
                                <?= e($name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="year">Year</label>

                    <input
                        type="number"
                        id="year"
                        name="year"
                        value="<?= $year ?>"
                        min="1000"
                        max="9998"
                        required
                    >
                </div>

<div class="report-actions">
    <button type="submit" class="report-button active-search-btn">
        View Report
    </button>

    <a href="<?= APP_BASE ?>/reports.php" class="report-reset">
        Reset
    </a>
</div>
            </form>

            <?php if ($error !== ''): ?>
                <p class="report-error" role="alert">
                    <?= e($error) ?>
                </p>
            <?php else: ?>
<div class="report-period">
    <h2><?= e($periodLabel) ?></h2>

    <a
        class="report-export"
        href="<?= e(APP_BASE . '/reports.php?' . http_build_query([
            'year' => $year,
            'month' => $month,
            'export' => 'excel',
        ])) ?>"
    >
        Export to Excel
    </a>
</div>

                <section class="report-table-panel"
                         aria-label="Service report records">

                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>UID</th>
                                    <th>STAFF/STUDENT NAME</th>
                                    <th>DEPARTMENT</th>
                                    <th>SERVICE TYPE</th>
                                    <th>PAYMENT DATE</th>
                                    <th>REFERENCE NO.</th>
                                    <th>HANDLER</th>
                                    <th>COST (RM)</th>
                                    <th>STATUS</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($records as $record): ?>
                                    <tr>
                                        <td class="uid">
    <?= (int) $record['id'] ?>
</td>

                                        <td>
                                            <?= e($record['requester_name']) ?>
                                        </td>

                                        <td>
                                            <?= e($record['department_name']) ?>
                                        </td>

                                        <td>
                                            <?= e($record['service_type_name']) ?>
                                        </td>

                                        <td class="report-nowrap">
                                            <?= e(date(
                                                'd/m/Y',
                                                strtotime($record['outcome_date'])
                                            )) ?>
                                        </td>

                                        <td>
                                            <?= e($record['reference_no'] ?? '—') ?>
                                        </td>

                                        <td>
                                            <?= e($record['handler_name']) ?>
                                        </td>
                                        <td class="report-nowrap">
                                            <?= $record['status'] === 'completed' ? 'RM ' . number_format((float) $record['estimated_cost'], 2) : '—' ?>
                                        </td>
                                        <td><?= $record['status'] === 'completed' ? 'Pay' : 'Return' ?></td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (!$records): ?>
                                    <tr>
                                        <td colspan="9" class="report-empty">
                                            No Pay or Return records found for this period.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>

<tfoot>
    <tr>
        <th colspan="7">
            TOTAL PAID · <?= $totalPay ?> Pay records · <?= $totalReturn ?> Return records
        </th>

        <td class="report-nowrap">
            <strong>
                RM <?= number_format((float) $totalPayment, 2) ?>
            </strong>
        </td>
        <td></td>
    </tr>
</tfoot>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
