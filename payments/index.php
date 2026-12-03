<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require_login();

require __DIR__ . '/../config/database.php';

$activePage = 'payment';
date_default_timezone_set('Asia/Kuala_Lumpur');
$popup = (string) ($_GET['popup'] ?? $_POST['popup'] ?? '') === '1';
if ($popup) {
    header('X-Frame-Options: SAMEORIGIN');
} else {
    header('Location: ' . APP_BASE . '/aktif.php', true, 303);
    exit;
}

$paymentError = '';
$paymentDate = date('Y-m-d');
$referenceNo = '';
$pickupConfirmed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedUid = is_string($_POST['uid'] ?? null)
        ? trim($_POST['uid'])
        : '';

    $paymentDate = is_string($_POST['payment_date'] ?? null)
        ? trim($_POST['payment_date'])
        : '';

    $referenceNo = is_string($_POST['reference_no'] ?? null)
        ? trim($_POST['reference_no'])
        : '';

    $pickupConfirmed = ($_POST['pickup_confirmed'] ?? null) === '1';

    $parsedDate = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $paymentDate
    );

    if (!valid_csrf()) {
        $paymentError = 'Invalid form session. Please try again.';
    } elseif ($submittedUid === '' || strlen($submittedUid) > 40) {
        $paymentError = 'Invalid UID.';
    } elseif (!$pickupConfirmed) {
        $paymentError = 'Confirm collection first.';
    } elseif (
        !$parsedDate ||
        $parsedDate->format('Y-m-d') !== $paymentDate ||
        $paymentDate < '1000-01-01' ||
        $paymentDate > date('Y-m-d')
    ) {
        $paymentError = 'The payment date is invalid or in the future.';
    } elseif (
        $referenceNo === '' ||
        mb_strlen($referenceNo, 'UTF-8') > 100
    ) {
        $paymentError = 'Reference number is required (maximum 100 characters).';
    } else {
        try {
            $statement = $pdo->prepare(
                "UPDATE service_requests
                 SET status = 'completed',
                     picked_up_at = NOW(),
                     payment_date = :payment_date,
                     reference_no = :reference_no,
                     completed_at = NOW(),
                     completed_by = :completed_by
                 WHERE uid = :uid
                   AND status = 'ready'"
            );

            $statement->execute([
                'payment_date' => $paymentDate,
                'reference_no' => $referenceNo,
                'completed_by' => (int) $_SESSION['user_id'],
                'uid' => $submittedUid,
            ]);

            if ($statement->rowCount() === 1) {
                $_SESSION['payment_success'] =
                    'Collection and payment confirmed successfully.';

                if ($popup) {
                    echo '<!doctype html><html lang="en-GB"><meta charset="utf-8"><script>window.parent.location.href=' . json_encode(APP_BASE . '/aktif.php') . ';</script></html>';
                    exit;
                }

                header(
                    'Location: ' . APP_BASE .
                    '/payments/index.php?uid=' .
                    rawurlencode($submittedUid),
                    true,
                    303
                );
                exit;
            }

            $paymentError =
                'Record not found or its status is not Ready. Search again.';
        } catch (PDOException $exception) {
            error_log('Complete payment: ' . $exception->getMessage());

            $paymentError =
                'The information could not be saved. Please try again.';
        }
    }
}

$successMessage = $_SESSION['payment_success'] ?? '';
unset($_SESSION['payment_success']);
    

$uidInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['uid'] ?? '')
    : ($_GET['uid'] ?? '');

$uid = is_string($uidInput) ? trim($uidInput) : '';

$request = null;
$error = '';

$labels = [
    'in_progress' => 'In Progress',
    'ready' => 'Ready',
    'completed' => 'Completed',
];

if (isset($_GET['uid']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($uid === '' || strlen($uid) > 40) {
        $error = 'Enter a valid UID.';
    } else {
        try {
            $statement = $pdo->prepare(
                'SELECT
                    r.*,
                    d.name AS department_name,
                    t.name AS service_type_name,
                    h.name AS handler_name
                 FROM service_requests r
                 JOIN departments d ON d.id = r.department_id
                 JOIN service_types t ON t.id = r.service_type_id
                 JOIN handlers h ON h.id = r.handler_id
                 WHERE r.uid = :uid'
            );

            $statement->execute(['uid' => $uid]);
            $request = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$request) {
                $error = 'No request found for that UID.';
            }
        } catch (PDOException $exception) {
            error_log('Payment search: ' . $exception->getMessage());
            $error = 'Search failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Completion & Payment | USM Services</title>

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/app.css?v=20261203-sidebar-static">
    <script src="<?= APP_BASE ?>/assets/js/app.js?v=20261203-sidebar-static" defer></script>
</head>

<body class="workspace amdi-type<?= $popup ? ' payment-popup' : '' ?>">
    <?php if (!$popup) require __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="dashboard-area">
        <header class="dashboard-header<?= $popup ? ' payment-popup-header' : '' ?>">
            <h1><?= $popup ? 'Pickup &amp; Payment' : 'Completion &amp; Payment' ?></h1>

            <form method="post" action="<?= APP_BASE ?>/logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <button type="submit" class="logout-button">
                    Log Out ↗
                </button>
            </form>
        </header>

        <main class="dashboard-main" id="main-content" tabindex="-1">
            <section class="payment-panel">
                <?php if (!$popup): ?>
                <h2>Search Request</h2>

                <p>
                    Enter the UID to review the request
                    and manage pickup and payment.
                </p>

                <form method="get" class="uid-search">
                    <div class="uid-field">
                        <label for="uid">Request UID</label>

                        <input
                            type="text"
                            id="uid"
                            name="uid"
                            value="<?= e($uid) ?>"
                            maxlength="40"
                            required
                        >
                    </div>

                    <button type="submit" class="payment-primary">
                        Search
                    </button>
                </form>
                <?php endif; ?>
            <?php if ($successMessage !== ''): ?>
    <p class="payment-message success" role="status">
        <?= e($successMessage) ?>
    </p>
<?php endif; ?>

<?php if ($paymentError !== ''): ?>
    <p class="payment-message error" role="alert">
        <?= e($paymentError) ?>
    </p>
<?php endif; ?>

                <?php if ($error !== ''): ?>
    <p class="payment-message error" role="alert">
        <?= e($error) ?>
    </p>
<?php endif; ?>

<?php if ($request): ?>
    <h3 class="payment-result-title">Request Details</h3>

    <dl class="payment-details">
        <div>
            <dt>UID</dt>
            <dd><?= e($request['uid']) ?></dd>
        </div>

        <div>
            <dt>Staff/Student Name</dt>
            <dd><?= e($request['requester_name']) ?></dd>
        </div>

        <div>
            <dt>Department</dt>
            <dd><?= e($request['department_name']) ?></dd>
        </div>

        <div>
            <dt>Service Type</dt>
            <dd><?= e($request['service_type_name']) ?></dd>
        </div>

        <div>
            <dt>Handler</dt>
            <dd><?= e($request['handler_name']) ?></dd>
        </div>

        <div>
            <dt>Cost</dt>
            <dd>
                RM <?= number_format(
                    (float) $request['estimated_cost'],
                    2
                ) ?>
            </dd>
        </div>

        <div>
            <dt>Service Status</dt>
            <dd>
                <span class="status status-<?= e($request['status']) ?>">
                    <?= e($labels[$request['status']] ?? $request['status']) ?>
                </span>
            </dd>
        </div>

        <div>
            <dt>Request Date</dt>
            <dd>
                <?= e(date(
                    'd/m/Y H:i',
                    strtotime($request['requested_at'])
                )) ?>
            </dd>
        </div>

        <div class="payment-wide">
            <dt>Service Details</dt>
            <dd><?= nl2br(e($request['service_details'])) ?></dd>
        </div>
    </dl>

    <?php if ($request['status'] === 'in_progress'): ?>
        <p class="payment-message">
            This service is still in progress and is not ready for pickup.
        </p>

    <?php elseif ($request['status'] === 'ready'): ?>
    <h3 class="payment-result-title">
        Pickup &amp; Payment Confirmation
    </h3>

    <form method="post"
          action="<?= APP_BASE ?>/payments/index.php<?= $popup ? '?popup=1' : '' ?>"
          class="completion-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <input type="hidden"
               name="uid"
               value="<?= e($request['uid']) ?>">
        <?php if ($popup): ?><input type="hidden" name="popup" value="1"><?php endif; ?>

        <label class="pickup-check">
            <input
                type="checkbox"
                name="pickup_confirmed"
                value="1"
                <?= $pickupConfirmed ? 'checked' : '' ?>
                required
            >
            <span>Pickup has been confirmed</span>
        </label>

        <div class="payment-details">
            <div class="uid-field">
                <label for="payment_date">Payment Date</label>

                <input
                    type="date"
                    id="payment_date"
                    name="payment_date"
                    value="<?= e($paymentDate) ?>"
                    min="1000-01-01"
                    max="<?= e(date('Y-m-d')) ?>"
                    required
                >
            </div>

            <div class="uid-field">
                <label for="reference_no">Reference No.</label>

                <input
                    type="text"
                    id="reference_no"
                    name="reference_no"
                    value="<?= e($referenceNo) ?>"
                    placeholder="Enter payment reference number"
                    maxlength="100"
                    required
                >
            </div>
        </div>

        <button type="submit" class="payment-primary">
            Confirm Pickup &amp; Payment
        </button>
    </form>

    <?php elseif ($request['status'] === 'completed'): ?>
        <p class="payment-message">
            This request has been completed and paid.
        </p>
        <dl class="payment-details">
    <div>
        <dt>Payment Date</dt>
        <dd><?= e($request['payment_date'] ?? '—') ?></dd>
    </div>

    <div>
        <dt>Reference No.</dt>
        <dd><?= e($request['reference_no'] ?? '—') ?></dd>
    </div>

    <div>
        <dt>Pickup Date and Time</dt>
        <dd><?= e($request['picked_up_at'] ?? '—') ?></dd>
    </div>
</dl>
    <?php endif; ?>
<?php endif; ?>
            </section>
        </main>
    </div>
<?php if ($popup): ?>
<script>
    (() => {
        const sendHeight = () => window.parent.postMessage({ type: "payment-height", height: document.documentElement.scrollHeight }, window.location.origin);
        new ResizeObserver(sendHeight).observe(document.body);
        window.addEventListener("load", sendHeight);
        sendHeight();
    })();
</script>
<?php endif; ?>
</body>
</html>
