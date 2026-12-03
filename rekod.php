<?php

declare(strict_types=1);
require __DIR__ . '/includes/auth.php';
require_login();
require __DIR__ . '/config/database.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
require __DIR__ . '/service_multi.php';

$popup = (string)($_GET['popup'] ?? $_POST['popup'] ?? '') === '1';
if ($popup) {
    // Allow this same-origin form to render inside the Active Requests page.
    header('X-Frame-Options: SAMEORIGIN');
}
$errors = [];
$selectedTypeIds = [];
$postedHardware = [];
$old = ['requester_name' => '', 'department_id' => '', 'service_type_id' => '', 'service_details' => '', 'estimated_cost' => '', 'requested_at' => date('Y-m-d'), 'handler_id' => ''];
try {
    $departments = $pdo->query('SELECT id,name FROM departments WHERE is_active=1 ORDER BY name')->fetchAll();
    $types = $pdo->query('SELECT id,name FROM service_types WHERE is_active=1 ORDER BY id')->fetchAll();
    $handlers = $pdo->query('SELECT id,name FROM handlers WHERE is_active=1 ORDER BY id')->fetchAll();
    $hardwareTypeId = hardware_service_id($types);
} catch (PDOException $ex) {
    error_log('Service form lookup: ' . $ex->getMessage());
    http_response_code(503);
    exit('Unable to load form options. Please check the database connection.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $deviceData = [];
    try {
        $deviceData = device_input($_POST);
    } catch (InvalidArgumentException $ex) {
        $errors[] = $ex->getMessage();
    }
    $postedHardware = is_array($_POST['hardware'] ?? null) ? $_POST['hardware'] : [];
    try {
        $selectedTypeIds = multi_ids($_POST['service_type_ids'] ?? null, $types);
        $hardwareRows = multi_hardware($postedHardware, $hardwareTypeId !== null && in_array($hardwareTypeId, $selectedTypeIds, true));
        $old['service_type_id'] = (string)$selectedTypeIds[0];
    } catch (InvalidArgumentException $ex) {
        $errors[] = $ex->getMessage();
        $hardwareRows = [];
    }
    foreach ($old as $key => $value) {
        if ($key === 'service_type_id') continue;
        $old[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    if ($old['estimated_cost'] === '') $old['estimated_cost'] = '0.00'; // An empty cost defaults to RM0.00.
    if (!valid_csrf()) $errors[] = 'Invalid form session. Please refresh the page.';
    if ($old['requester_name'] === '' || mb_strlen($old['requester_name']) > 150) $errors[] = 'Staff/student name is required (maximum 150 characters).';
    $allowed = function (array $items, string $id): bool {
        if (!ctype_digit($id) || (int)$id < 1) return false;
        foreach ($items as $item) if ((int)$item['id'] === (int)$id) return true;
        return false;
    };
    if (!$allowed($departments, $old['department_id'])) $errors[] = 'Please select a valid department/school.';
    if (!$allowed($types, $old['service_type_id'])) $errors[] = 'Please select a valid service type.';
    if (mb_strlen($old['service_details']) > 5000) $errors[] = 'Service details are too long (maximum 5000 characters).';
    if ($old['estimated_cost'] === '' || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $old['estimated_cost']) || (float)$old['estimated_cost'] > 99999999.99) $errors[] = 'Enter a valid cost (RM0.00 or above).';
    $when = DateTimeImmutable::createFromFormat('!Y-m-d', $old['requested_at']);
    if (!$when || $when->format('Y-m-d') !== $old['requested_at']) $errors[] = 'Invalid request date.';
    if (!$allowed($handlers, $old['handler_id'])) $errors[] = 'Please select a valid IT staff handler.';
    if (!$errors) {
        try {
            // Serialize UID allocation across simultaneous service submissions.
            // Existing legacy UIDs are preserved; only all-digit UIDs count.
            $lockName = 'usm_service_numeric_uid_v1';
            $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
            $lockStmt->execute(['lock_name' => $lockName]);
            if ((int)$lockStmt->fetchColumn() !== 1) {
                throw new RuntimeException('Unable to lock the UID generator. Please try again.');
            }
            $uidLockHeld = true;
            $maxUid = $pdo->query("SELECT COALESCE(MAX(CAST(uid AS UNSIGNED)), 0) FROM service_requests WHERE uid REGEXP '^[0-9]+$'")->fetchColumn();
            $uid = (string)((int)$maxUid + 1);
            if (strlen($uid) > 40) throw new RuntimeException('The maximum UID length has been reached.');
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO service_requests (uid,requester_name,department_id,service_type_id,service_details,estimated_cost,requested_at,handler_id,status,created_by) VALUES (:uid,:requester_name,:department_id,:service_type_id,:service_details,:estimated_cost,:requested_at,:handler_id,\'in_progress\',:created_by)');
            $stmt->execute(['uid' => $uid, 'requester_name' => $old['requester_name'], 'department_id' => (int)$old['department_id'], 'service_type_id' => (int)$old['service_type_id'], 'service_details' => $old['service_details'], 'estimated_cost' => number_format((float)$old['estimated_cost'], 2, '.', ''), 'requested_at' => $when->format('Y-m-d') . ' ' . date('H:i:s'), 'handler_id' => (int)$old['handler_id'], 'created_by' => (int)$_SESSION['user_id']]);
            $requestId = (int)$pdo->lastInsertId();
            save_multi($pdo, $requestId, $selectedTypeIds, $hardwareRows);
            save_device($pdo, $requestId, $deviceData);
            $pdo->commit();
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name' => $lockName]);
            $uidLockHeld = false;
            $_SESSION['service_created_uid'] = $uid;
            if ($popup) {
                echo '<!doctype html><html lang="en-GB"><meta charset="utf-8"><script>window.parent.location.href=' . json_encode(APP_BASE . '/aktif.php?created=1') . ';</script></html>';
                exit;
            }
            header('Location: ' . APP_BASE . '/aktif.php?created=1', true, 303);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Create service failed: ' . $ex->getMessage());
            $errors[] = 'The record could not be saved. Please try again or contact the administrator.';
        } finally {
            if (!empty($uidLockHeld)) {
                try {
                    $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                    $release->execute(['lock_name' => $lockName]);
                } catch (Throwable $releaseError) {
                    error_log('Release UID lock failed: ' . $releaseError->getMessage());
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="en-GB">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Service Record | Digital e-Service@PKTAAB</title>
    <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/app.css?v=20261203-sidebar-static">
    <script src="<?= APP_BASE ?>/assets/js/app.js?v=20261203-sidebar-static" defer></script>
    <style>
        /* Searchable Department dropdown */
        .department-field,
        .department-picker {
            position: relative;
            min-width: 0
        }

        .department-trigger {
            width: 100%;
            min-height: 56px;
            padding: 12px 16px;
            background: #fff;
            border: 1px solid #d8c9e8;
            border-radius: 11px;
            color: #35214e;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            text-align: left;
            font: inherit;
            cursor: pointer
        }

        .department-trigger:focus-visible {
            outline: 2px solid #b998e0;
            outline-offset: 2px
        }

        .department-chevron {
            width: 9px;
            height: 9px;
            flex: none;
            border-right: 2px solid currentColor;
            border-bottom: 2px solid currentColor;
            transform: rotate(45deg);
            margin-right: 3px;
            margin-top: -5px
        }

        .department-trigger[aria-expanded="true"] .department-chevron {
            transform: rotate(225deg);
            margin-top: 4px
        }

        .department-popover {
            position: absolute;
            top: calc(100% + 5px);
            left: 0;
            right: 0;
            z-index: 1000;
            padding: 10px;
            background: #fff;
            border: 1px solid #d8c9e8;
            border-radius: 12px;
            box-shadow: 0 12px 30px rgba(39, 16, 70, .14)
        }

        .department-popover[hidden],
        .department-empty[hidden] {
            display: none !important
        }

        .department-popover input {
            box-sizing: border-box;
            width: 100%;
            height: 42px;
            min-height: 42px;
            padding: 9px 12px;
            border: 1px solid #d8c9e8;
            border-radius: 8px;
            font: inherit
        }

        .department-options {
            max-height: 135px;
            overflow-y: auto;
            overscroll-behavior: contain;
            margin-top: 7px
        }

        .department-option {
            display: block;
            width: 100%;
            padding: 10px 12px;
            border: 0;
            border-radius: 7px;
            background: transparent;
            text-align: left;
            color: #35214e;
            font: inherit;
            cursor: pointer
        }

        .department-option:hover,
        .department-option:focus-visible,
        .department-option[aria-selected="true"] {
            background: #f2ebfa
        }

        .department-empty {
            padding: 12px;
            color: #796c89;
            font-size: 13px
        }

        .department-native {
            position: absolute !important;
            width: 1px !important;
            height: 1px !important;
            opacity: 0 !important;
            pointer-events: none !important;
            left: 0;
            bottom: 0;
            padding: 0 !important;
            border: 0 !important
        }

        @media(max-width:650px) {
            .department-popover {
                max-width: 100%
            }

            .department-trigger {
                min-height: 50px
            }
        }

        .record-main {
            max-width: 1650px;
            margin-inline: auto;
            padding: 26px clamp(16px, 3vw, 42px) 64px;
        }
    </style>
</head>

<body class="workspace record-page<?= $popup ? ' record-popup' : '' ?>">
    <?php if (!$popup) {
        $activePage = 'active';
        require __DIR__ . '/includes/sidebar.php';
    } ?>
    <div class="record-area">
        <header class="record-header<?= $popup ? ' record-popup-header' : '' ?>">
            <div>

                <h1>Service Record</h1>
            </div>
            <form action="<?= APP_BASE ?>/logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="record-logout" type="submit">Log Out ↗</button></form>
        </header>
        <main class="record-main" id="main-content" tabindex="-1">
            <?php if ($errors): ?><div class="record-errors" role="alert"><strong>Please check the form:</strong>
                    <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
                </div><?php endif; ?>
            <section class="record-card">
                <form method="post" action="<?= APP_BASE ?>/rekod.php<?= $popup ? '?popup=1' : '' ?>" class="record-form" id="service-form" novalidate><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="popup" value="<?= $popup ? '1' : '0' ?>">
                    <section class="record-form-section">
                        <div class="record-section-heading">
                            <h3>Applicant Information</h3>
                        </div>
                        <div class="record-grid">
                            <div><label for="requester_name">Staff/Student Name *</label><input id="requester_name" name="requester_name" maxlength="150" required value="<?= e($old['requester_name']) ?>"></div>
                            <div class="department-field"><label id="department-label" for="department-search">Department/School *</label>
                                <div class="department-picker" id="department-picker">
                                    <button type="button" class="department-trigger" id="department-trigger" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="department-label department-trigger"><span id="department-selected">Select department/school</span><span class="department-chevron" aria-hidden="true"></span></button>
                                    <div class="department-popover" id="department-popover" hidden>
                                        <input id="department-search" type="search" autocomplete="off" placeholder="Search department/school..." aria-label="Search department/school">
                                        <div class="department-options" id="department-options" role="listbox" aria-label="Department/school list"></div>
                                        <p class="department-empty" id="department-empty" hidden>No departments found.</p>
                                    </div>
                                    <select id="department_id" name="department_id" class="department-native" tabindex="-1" aria-hidden="true">
                                        <option value="">Select department/school</option><?php foreach ($departments as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)$item['id'] === $old['department_id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div><label for="requester_phone">Phone No. (Optional)</label><input id="requester_phone" name="requester_phone" maxlength="30" value="<?= e($deviceData['requester_phone'] ?? '') ?>"></div>
                            <div><label for="requester_email">Email (Optional)</label><input type="email" id="requester_email" name="requester_email" maxlength="190" value="<?= e($deviceData['requester_email'] ?? '') ?>"></div>
                        </div>
                    </section>
                    <section class="record-form-section">
                        <div class="record-section-heading">
                            <h3>Device Information</h3>
                        </div>
                        <div class="record-grid device-grid">
                            <div><label>Device Ownership *</label><select name="device_ownership" data-ownership required>
                                    <option value="usm">USM Asset</option>
                                    <option value="personal">Personal</option>
                                </select></div>
                            <div><label>Device Type *</label><select name="device_type" data-device-type required>
                                    <option value="">Select type</option>
                                    <option value="Laptop">Laptop</option>
                                    <option value="Desktop">Desktop</option>
                                    <option value="Printer">Printer</option>
                                    <option value="Other">Other</option>
                                </select></div>
                            <div data-other-device hidden><label>Specify Device Type *</label><input name="device_type_other" maxlength="100"></div>
                            <div><label>Brand *</label><input name="device_brand" maxlength="120" required></div>
                            <div><label>Model *</label><input name="device_model" maxlength="150" required></div>
                            <div><label>Serial Number (If available)</label><input name="device_serial" maxlength="150"></div>
                            <div data-asset-field><label>USM Asset No. (If available)</label><input name="asset_number" maxlength="150"></div>
                            <div class="record-full"><label>Accessories Received (Optional)</label>
                                <div class="device-accessories"><label><input type="checkbox" name="accessories[]" value="Charger"> Charger</label><label><input type="checkbox" name="accessories[]" value="Mouse"> Mouse</label><label><input type="checkbox" name="accessories[]" value="Laptop Bag"> Laptop Bag</label><label><input type="checkbox" name="accessories[]" value="Other" data-other-accessory> Other</label></div><input name="accessory_other" data-accessory-other maxlength="255" placeholder="Specify other accessory" hidden>
                            </div>
                            <div><label>Device Condition</label><select name="device_condition">
                                    <option value="unchecked">Not Checked</option>
                                    <option value="good">Good</option>
                                    <option value="damaged">Physical Damage</option>
                                    <option value="off">Unable to Power On</option>
                                </select></div>
                            <div><label>Condition Notes (Optional)</label><textarea name="condition_notes" maxlength="1000" rows="2"></textarea></div>
                        </div>
                    </section>
                    <section class="record-form-section">
                        <div class="record-section-heading">
                            <h3>Service Information</h3>
                        </div>
                        <div class="record-grid">
                            <div class="record-full"><label>Service Type *</label><?php /* Include inside a form. Set $multiPrefix to 'edit-' for edit dialog. */ ?>
                                <div class="service-multi" data-service-multi data-hardware-id="<?= (int)($hardwareTypeId ?? 0) ?>">
                                    <details>
                                        <summary data-service-summary>Select service type</summary>
                                        <div class="service-options">
                                            <?php foreach ($types as $type): ?>
                                                <label><input type="checkbox" data-service-check data-label="<?= e($type['name']) ?>" name="service_type_ids[]" value="<?= (int)$type['id'] ?>" <?= in_array((int)$type['id'], $selectedTypeIds ?? [], true) ? 'checked' : '' ?>><?= e($type['name']) ?></label>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                    <section class="hardware-section" data-hardware-section hidden>
                                        <h3>Hardware Replacement/Installation Information</h3>
                                        <div data-hardware-list></div>
                                        <button type="button" data-add-hardware>+ Add Hardware</button>
                                    </section>
                                </div>
                            </div>
                            <div class="record-full"><label for="service_details">Service Type Details (Optional)</label><textarea id="service_details" name="service_details" rows="4" maxlength="5000"><?= e($old['service_details']) ?></textarea></div>
                            <div><label for="estimated_cost">Cost (RM) *</label><input id="estimated_cost" name="estimated_cost" type="number" min="0" max="99999999.99" step="0.01" value="<?= e($old['estimated_cost']) ?>" required></div>
                            <div><label for="requested_at">Request Date *</label><input id="requested_at" name="requested_at" type="date" value="<?= e($old['requested_at']) ?>" required></div>
                            <div class="record-full"><label for="handler_id">IT Staff Handler Name *</label><select id="handler_id" name="handler_id" required>
                                    <option value="">Select IT staff handler</option><?php foreach ($handlers as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)$item['id'] === $old['handler_id'] ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?>
                                </select></div>
                        </div>
                    </section>
                    <div class="record-actions">
                        <?php if ($popup): ?><button type="button" class="record-cancel" data-close-record>Cancel</button><?php else: ?><a href="<?= APP_BASE ?>/aktif.php" class="record-cancel">Cancel</a><?php endif; ?>
                        <button type="submit" class="record-submit">Save Record</button>
                    </div>
                </form>
            </section>
        </main>
    </div><template id="hardware-row-template">
        <div class="hardware-row">
            <div class="hardware-grid">
                <div><label>Work Type *</label><select data-field="work_type" required>
                        <option value="replacement">Hardware replacement</option>
                        <option value="installation">New installation</option>
                    </select></div>
                <div><label>Hardware Type *</label><input data-field="hardware_type" maxlength="120" required></div>
                <div data-old-fields style="display:contents">
                    <div><label>Old Model</label><input data-field="old_model" maxlength="255"></div>
                    <div><label>Old Serial No.</label><input data-field="old_serial" maxlength="150"></div>
                </div>
                <div><label>New Model *</label><input data-field="new_model" maxlength="255" required></div>
                <div><label>New Serial No.</label><input data-field="new_serial" maxlength="150"></div>
                <div style="grid-column:1/-1"><label>Notes</label><textarea data-field="notes" maxlength="1000" rows="2"></textarea></div>
            </div><button type="button" data-remove-hardware>Remove Hardware</button>
        </div>
    </template>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const root = document.querySelector("[data-service-multi]");
            if (root && root.multiSet) root.multiSet(<?= json_encode($selectedTypeIds) ?>, <?= json_encode($postedHardware, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
            const form = document.querySelector(".record-form");
            if (form && window.setDeviceForm) window.setDeviceForm(form, <?= json_encode($deviceData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        });
    </script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const form = document.getElementById("service-form");
            if (!form) return;

            const costInput = document.getElementById("estimated_cost");
            if (costInput) {
                costInput.addEventListener("blur", () => {
                    if (costInput.value.trim() === "") costInput.value = "0.00";
                });
                costInput.addEventListener("focus", () => {
                    if (costInput.value === "0.00") costInput.select();
                });
            }

            const departmentPicker = document.getElementById("department-picker");
            if (departmentPicker) {
                const native = document.getElementById("department_id");
                const trigger = document.getElementById("department-trigger");
                const selected = document.getElementById("department-selected");
                const popover = document.getElementById("department-popover");
                const search = document.getElementById("department-search");
                const list = document.getElementById("department-options");
                const empty = document.getElementById("department-empty");
                const options = Array.from(native.options).filter((option) => option.value);

                const sync = () => {
                    selected.textContent = native.selectedOptions[0]?.value ?
                        native.selectedOptions[0].textContent.trim() :
                        "Select department/school";
                    trigger.dataset.empty = native.value ? "false" : "true";
                };
                const close = () => {
                    popover.hidden = true;
                    trigger.setAttribute("aria-expanded", "false");
                };
                const render = () => {
                    const query = search.value.trim().toLocaleLowerCase();
                    list.replaceChildren();
                    const matches = options.filter((option) =>
                        option.textContent.toLocaleLowerCase().includes(query),
                    );
                    matches.forEach((option) => {
                        const button = document.createElement("button");
                        button.type = "button";
                        button.className = "department-option";
                        button.setAttribute("role", "option");
                        button.setAttribute("aria-selected", String(option.value === native.value));
                        button.textContent = option.textContent;
                        button.addEventListener("click", () => {
                            native.value = option.value;
                            native.dispatchEvent(new Event("change", {
                                bubbles: true
                            }));
                            sync();
                            close();
                            trigger.focus();
                        });
                        list.append(button);
                    });
                    empty.hidden = matches.length > 0;
                };

                trigger.addEventListener("click", () => {
                    if (!popover.hidden) {
                        close();
                        return;
                    }
                    popover.hidden = false;
                    trigger.setAttribute("aria-expanded", "true");
                    search.value = "";
                    render();
                    search.focus();
                });
                search.addEventListener("input", render);
                search.addEventListener("keydown", (event) => {
                    if (event.key === "Escape") {
                        close();
                        trigger.focus();
                    }
                    if (event.key === "ArrowDown") {
                        event.preventDefault();
                        list.querySelector("button")?.focus();
                    }
                    if (event.key === "Enter") {
                        event.preventDefault();
                        list.querySelector("button")?.click();
                    }
                });
                list.addEventListener("keydown", (event) => {
                    if (event.key === "Escape") {
                        close();
                        trigger.focus();
                    }
                    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                        event.preventDefault();
                        const buttons = [...list.querySelectorAll("button")];
                        const index = buttons.indexOf(document.activeElement);
                        buttons[(index + (event.key === "ArrowDown" ? 1 : -1) + buttons.length) % buttons.length]?.focus();
                    }
                });
                document.addEventListener("pointerdown", (event) => {
                    if (!departmentPicker.contains(event.target)) close();
                });
                native.addEventListener("change", sync);
                sync();
            }

            const showError = (message) => {
                let notice = document.getElementById("record-client-error");
                if (!notice) {
                    notice = document.createElement("div");
                    notice.id = "record-client-error";
                    notice.className = "record-errors";
                    notice.setAttribute("role", "alert");
                    form.prepend(notice);
                }
                notice.textContent = message;
                notice.scrollIntoView({
                    behavior: "smooth",
                    block: "center"
                });
            };
            form.addEventListener("input", () => {
                document.getElementById("record-client-error")?.remove();
            });

            form.addEventListener("submit", (event) => {
                if (costInput && costInput.value.trim() === "") costInput.value = "0.00";

                const department = document.getElementById("department_id");
                if (!department.value) {
                    event.preventDefault();
                    showError("Please select a department/school.");
                    const trigger = document.getElementById("department-trigger");
                    const popover = document.getElementById("department-popover");
                    if (popover.hidden) trigger.click();
                    document.getElementById("department-search").focus();
                    return;
                }

                if (!form.checkValidity()) {
                    event.preventDefault();
                    form.reportValidity();
                    return;
                }

                const choices = form.querySelectorAll('input[name="service_type_ids[]"]:checked');
                if (!choices.length) {
                    event.preventDefault();
                    const details = form.querySelector("[data-service-multi] details");
                    details.open = true;
                    showError("Please select at least one service type.");
                    details.querySelector("summary").focus();
                }
            });

            document.querySelector("[data-close-record]")?.addEventListener("click", () => {
                window.parent.postMessage({
                    type: "service-record-cancel"
                }, window.location.origin);
            });
        });
    </script>
    <?php if ($popup): ?>
        <script>
            (() => {
                const sendHeight = () => window.parent.postMessage({
                    type: "service-record-height",
                    height: document.documentElement.scrollHeight
                }, window.location.origin);
                new ResizeObserver(sendHeight).observe(document.body);
                window.addEventListener("load", sendHeight);
                sendHeight();
            })();
        </script>
    <?php endif; ?>
</body>

</html>
