<?php
require_once 'config/config.php';
require_once 'config/db.php';
require_once 'includes/functions.php';

require_login();

$page_title = 'Create Receipt';
$error = '';

// Fetch all inventory items for the dropdown
$stmt = $pdo->query("SELECT id, name, sku, barcode_data, unit_price, quantity FROM inventory ORDER BY name");
$inventory_items = $stmt->fetchAll();

$__barcode_lookup = [];
foreach ($inventory_items as $__it) {
    $id = (int)$__it['id'];
    $price = (float)$__it['unit_price'];
    $name = (string)$__it['name'];
    $sku = (string)$__it['sku'];
    $barcodeData = isset($__it['barcode_data']) ? (string)$__it['barcode_data'] : '';
    $keys = [];
    if (trim($sku) !== '') $keys[] = strtoupper(trim($sku));
    if (trim($barcodeData) !== '') $keys[] = strtoupper(trim($barcodeData));
    foreach ($keys as $__k) {
        $__barcode_lookup[$__k] = [
            'id' => $id,
            'price' => $price,
            'name' => $name,
            'sku' => $sku
        ];
    }
}

$__customer_phone_lookup = [];
$__customer_names = [];
try {
    $stmt = $pdo->query("SELECT customer_name, customer_phone FROM receipts WHERE customer_name IS NOT NULL AND customer_name <> '' AND customer_phone IS NOT NULL AND customer_phone <> '' ORDER BY receipt_date DESC");
    while ($r = $stmt->fetch()) {
        $n = trim((string)$r['customer_name']);
        $p = trim((string)$r['customer_phone']);
        if ($n === '' || $p === '') continue;
        $k = strtoupper($n);
        if (!isset($__customer_phone_lookup[$k])) {
            $__customer_phone_lookup[$k] = $p;
            $__customer_names[] = $n;
        }
    }
} catch (Exception $e) {
    $__customer_phone_lookup = [];
    $__customer_names = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'];
    $customer_name = clean_input($_POST['customer_name']);
    $customer_phone = clean_input($_POST['customer_phone']);
    $status = clean_input($_POST['status']);
    $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
    $items = $_POST['items']; // Array of item ids
    $quantities = $_POST['quantities']; // Array
    $prices = $_POST['prices']; // Array

    if (empty($items) || empty($quantities)) {
        $error = "Please add at least one item.";
    } else {
        try {
            $pdo->beginTransaction();

            // Calculate total
            $total_amount = 0;
            for ($i = 0; $i < count($items); $i++) {
                $total_amount += (float)$quantities[$i] * (float)$prices[$i];
            }

            // Create Receipt
            $receipt_number = 'REC-' . strtoupper(uniqid());
            $stmt = $pdo->prepare("INSERT INTO receipts (receipt_number, type, total_amount, customer_name, customer_phone, status, due_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$receipt_number, $type, $total_amount, $customer_name, $customer_phone, $status, $due_date, $_SESSION['user_id']]);
            $receipt_id = $pdo->lastInsertId();

            // Process Items
            $stmt_item = $pdo->prepare("INSERT INTO receipt_items (receipt_id, inventory_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
            $stmt_update_inv = $pdo->prepare("UPDATE inventory SET quantity = quantity + ? WHERE id = ?");

            for ($i = 0; $i < count($items); $i++) {
                $inv_id = (int)$items[$i];
                $qty = (int)$quantities[$i];
                $price = (float)$prices[$i];

                if ($inv_id > 0 && $qty > 0) {
                    $stmt_item->execute([$receipt_id, $inv_id, $qty, $price]);

                    // Update Inventory
                    $change = ($type === 'inbound') ? $qty : -$qty;
                    $stmt_update_inv->execute([$change, $inv_id]);
                }
            }

            $pdo->commit();
            log_activity('create_receipt', 'Created receipt ' . $receipt_number . ' (ID ' . $receipt_id . ') type ' . $type . ' total ' . $total_amount);
            flash('main_flash', 'Receipt created successfully!');
            redirect('receipts.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error creating receipt: " . $e->getMessage();
        }
    }
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>Create New Receipt</h2>
    <a href="receipts.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<div class="card shadow">
    <div class="card-body">
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST" id="receiptForm" autocomplete="off">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="form-label">Receipt Type</label>
                    <select name="type" class="form-select" required>
                        <option value="outbound">Outbound (Sale/Usage)</option>
                        <option value="inbound">Inbound (Purchase/Return)</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Customer Name</label>
                    <input type="text" id="customerNameInput" name="customer_name" class="form-control" list="customerNameList" autocomplete="new-password" required>
                    <datalist id="customerNameList">
                        <?php foreach ($__customer_names as $__cn): ?>
                            <option value="<?php echo htmlspecialchars($__cn); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Customer Phone</label>
                    <input type="text" id="customerPhoneInput" name="customer_phone" class="form-control" autocomplete="new-password" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="paid">Paid</option>
                        <option value="unpaid">Unpaid</option>
                        <option value="overdue">Overdue</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Due Date</label>
                    <input type="date" name="due_date" class="form-control">
                </div>
            </div>
            
            <h4 class="mt-4 mb-3">Items</h4>
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-6">
                    <label for="scanSkuInput" class="form-label">Scan SKU / Barcode</label>
                    <input type="text" id="scanSkuInput" class="form-control" autocomplete="off" placeholder="Scan an item barcode to add it">
                    <div class="form-text">After scanning, the item is added automatically.</div>
                </div>
                <div class="col-md-6">
                    <div id="scanSkuFeedback" class="small"></div>
                </div>
            </div>
            <table class="table table-bordered table-compact" id="itemsTable">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th width="150">Quantity</th>
                        <th width="150">List Price</th>
                        <th width="150">Sold Price</th>
                        <th width="150">Total</th>
                        <th width="50"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <select name="items[]" class="form-select item-select" required onchange="updatePrice(this)">
                                <option value="">Select Item</option>
                                <?php foreach ($inventory_items as $item): ?>
                                    <option value="<?php echo $item['id']; ?>" data-price="<?php echo $item['unit_price']; ?>">
                                        <?php echo htmlspecialchars($item['name']) . ' (' . $item['sku'] . ') - Stock: ' . $item['quantity']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="number" name="quantities[]" class="form-control qty-input" min="0" value="0" onchange="calculateRowTotal(this)" required data-validate="required">
                            <div class="invalid-feedback">Enter quantity.</div>
                        </td>
                        <td>
                            <div class="input-group">
                                <span class="input-group-text">₦</span>
                                <input type="text" class="form-control list-price-input" inputmode="decimal" placeholder="0.00" readonly>
                            </div>
                        </td>
                        <td>
                            <div class="input-group">
                                <span class="input-group-text">₦</span>
                                <input type="text" name="prices[]" class="form-control sold-price-input money" inputmode="decimal" placeholder="0.00" onchange="calculateRowTotal(this)" required data-validate="required" data-autofilled="1">
                            </div>
                            <div class="invalid-feedback">Enter sold price.</div>
                        </td>
                        <td>
                            <input type="text" class="form-control row-total" readonly placeholder="₦0.00">
                        </td>
                        <td>
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <div class="mb-3">
                <button type="button" class="btn btn-success btn-sm" onclick="addRow()"><i class="fas fa-plus"></i> Add Row</button>
            </div>
            
            <div class="row justify-content-end">
                <div class="col-md-4">
                    <table class="table table-bordered">
                        <tr>
                            <th>Grand Total</th>
                            <td><strong id="grandTotal">₦0.00</strong></td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary">Create Receipt</button>
            </div>
        </form>
    </div>
</div>

<script>
function updatePrice(select) {
    var price = $(select).find(':selected').data('price');
    var row = $(select).closest('tr');
    var n = parseFloat((price || '').toString().replace(/,/g, ''));
    var base = isNaN(n) ? '' : n.toFixed(2);
    row.find('.list-price-input').val(base);

    var $sold = row.find('.sold-price-input');
    var soldVal = ($sold.val() || '').toString().trim();
    var isAuto = ($sold.attr('data-autofilled') || '0') === '1';
    if (soldVal === '' || isAuto) {
        $sold.val(base);
        $sold.attr('data-autofilled', '1');
    }
    calculateRowTotal(row.find('.qty-input')[0] || select);
}

function calculateRowTotal(element) {
    var row = $(element).closest('tr');
    var qty = parseFloat(row.find('.qty-input').val()) || 0;
    var sold = parseFloat((row.find('.sold-price-input').val() || '').toString().replace(/,/g, '')) || 0;
    var total = qty * sold;
    row.find('.row-total').val('₦' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
    calculateGrandTotal();
}

function calculateGrandTotal() {
    var total = 0;
    $('.row-total').each(function() {
        var v = ($(this).val() || '').toString().replace(/₦/g, '').replace(/,/g, '');
        total += parseFloat(v) || 0;
    });
    $('#grandTotal').text('₦' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
}

function addRow() {
    var row = $('#itemsTable tbody tr:first').clone();
    row.find('select').val('');
    row.find('input').val('');
    row.find('.qty-input').val(0);
    row.find('.sold-price-input').attr('data-autofilled', '1');
    row.find('.row-total').val('₦0.00');
    $('#itemsTable tbody').append(row);
}

function removeRow(btn) {
    if ($('#itemsTable tbody tr').length > 1) {
        $(btn).closest('tr').remove();
        calculateGrandTotal();
    }
}

window.addEventListener('load', function () {
    if (!window.jQuery) {
        return;
    }
    var lookup = <?php echo json_encode($__barcode_lookup, JSON_UNESCAPED_UNICODE); ?>;
    var $scan = $('#scanSkuInput');
    var $fb = $('#scanSkuFeedback');
    var scanTimer = null;
    var globalTimer = null;
    var globalBuffer = '';
    var globalLastTs = 0;
    var lastHandled = { code: '', ts: 0 };

    function setFeedback(type, text) {
        $fb.removeClass('text-success text-danger text-muted').addClass(type).text(text);
    }

    function normalizeCode(v) {
        return (v || '').toString().replace(/[\r\n]+/g, '').trim().toUpperCase();
    }

    function findRowByItemId(itemId) {
        var $found = $();
        $('#itemsTable tbody tr').each(function () {
            var v = $(this).find('select.item-select').val();
            if (v && String(v) === String(itemId)) {
                $found = $(this);
                return false;
            }
        });
        return $found;
    }

    function findEmptyRow() {
        var $found = $();
        $('#itemsTable tbody tr').each(function () {
            var v = $(this).find('select.item-select').val();
            if (!v) {
                $found = $(this);
                return false;
            }
        });
        return $found;
    }

    function upsertItem(hit) {
        var itemId = hit.id;
        var itemPrice = parseFloat(hit.price);
        if (isNaN(itemPrice)) itemPrice = 0;

        var $row = findRowByItemId(itemId);
        if ($row.length) {
            var $qty = $row.find('.qty-input');
            var n = parseInt(($qty.val() || '0').toString(), 10);
            if (isNaN(n) || n < 0) n = 0;
            $row.find('.list-price-input').val(itemPrice.toFixed(2));
            var $sold = $row.find('.sold-price-input');
            var currentSold = parseFloat(($sold.val() || '').toString().replace(/,/g, ''));
            var isAuto = ($sold.attr('data-autofilled') || '0') === '1';
            if (isNaN(currentSold) || currentSold <= 0 || isAuto) {
                $sold.val(itemPrice.toFixed(2));
                $sold.attr('data-autofilled', '1');
            }
            $qty.val(n + 1);
            calculateRowTotal($qty[0]);
            return;
        }
        $row = findEmptyRow();
        if (!$row.length) {
            addRow();
            $row = $('#itemsTable tbody tr:last');
        }
        var $select = $row.find('select.item-select');
        $select.val(String(itemId));
        $row.find('.list-price-input').val(itemPrice.toFixed(2));
        $row.find('.sold-price-input').val(itemPrice.toFixed(2)).attr('data-autofilled', '1');
        $row.find('.qty-input').val(1);
        calculateRowTotal($row.find('.qty-input')[0]);
    }

    function handleScan(raw) {
        var code = normalizeCode(raw);
        if (!code || code.length < 2) return;
        var now = Date.now();
        if (lastHandled.code === code && (now - lastHandled.ts) < 350) {
            return;
        }
        lastHandled = { code: code, ts: now };
        var hit = lookup[code];
        if (!hit) {
            setFeedback('text-danger', 'No item found for: ' + code);
            return;
        }
        upsertItem(hit);
        setFeedback('text-success', 'Added: ' + hit.name + ' (' + hit.sku + ') ₦' + (parseFloat(hit.price) || 0).toFixed(2));
    }

    function normalizeBlankRows() {
        $('#itemsTable tbody tr').each(function () {
            var $tr = $(this);
            var itemId = $tr.find('select.item-select').val();
            if (!itemId) {
                $tr.find('.qty-input').val(0);
                $tr.find('.list-price-input').val('');
                $tr.find('.sold-price-input').val('').attr('data-autofilled', '1');
                $tr.find('.row-total').val('₦0.00');
            }
        });
        calculateGrandTotal();
    }

    if ($scan.length) {
        function flushScan() {
            var v = $scan.val();
            if (!v) return;
            $scan.val('');
            handleScan(v);
        }

        $scan.on('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                if (scanTimer) {
                    clearTimeout(scanTimer);
                    scanTimer = null;
                }
                flushScan();
                $scan.focus();
            }
        });

        $scan.on('input', function () {
            if (scanTimer) clearTimeout(scanTimer);
            scanTimer = setTimeout(function () {
                scanTimer = null;
                flushScan();
                $scan.focus();
            }, 180);
        });

        setTimeout(function () { $scan.focus(); }, 150);
    }

    function looksLikeScannerInput(prevTs, nowTs) {
        if (!prevTs) return true;
        return (nowTs - prevTs) <= 60;
    }

    function flushGlobalBuffer() {
        var raw = globalBuffer;
        globalBuffer = '';
        globalLastTs = 0;
        if (!raw) return;
        handleScan(raw);
    }

    $(document).on('keydown', function (e) {
        if (e.ctrlKey || e.altKey || e.metaKey) return;

        var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
        if (tag === 'textarea') return;
        if (tag === 'input' && e.target && e.target.id === 'scanSkuInput') return;

        if (e.key === 'Enter') {
            if (globalBuffer) {
                e.preventDefault();
                if (globalTimer) {
                    clearTimeout(globalTimer);
                    globalTimer = null;
                }
                flushGlobalBuffer();
            }
            return;
        }

        if (e.key && e.key.length === 1) {
            var ts = Date.now();
            if (!looksLikeScannerInput(globalLastTs, ts)) {
                globalBuffer = '';
            }
            globalLastTs = ts;
            globalBuffer += e.key;
            if (globalTimer) clearTimeout(globalTimer);
            globalTimer = setTimeout(function () {
                globalTimer = null;
                flushGlobalBuffer();
            }, 220);
        }
    });

    $(document).on('input', '.sold-price-input', function () {
        $(this).attr('data-autofilled', '0');
        calculateRowTotal(this);
    });

    normalizeBlankRows();
});

window.addEventListener('load', function () {
    var nameEl = document.getElementById('customerNameInput');
    var phoneEl = document.getElementById('customerPhoneInput');
    if (!nameEl || !phoneEl) return;

    var map = <?php echo json_encode($__customer_phone_lookup, JSON_UNESCAPED_UNICODE); ?>;
    var t = null;
    var lastAutoKey = '';

    function normalizeName(v) {
        return (v || '').toString().trim().toUpperCase();
    }

    function tryFill() {
        var key = normalizeName(nameEl.value);
        if (!key) {
            if (phoneEl.dataset.autofilled === '1') {
                phoneEl.value = '';
                phoneEl.dataset.autofilled = '0';
                lastAutoKey = '';
            }
            return;
        }
        var phone = map[key];
        if (!phone) {
            if (phoneEl.dataset.autofilled === '1' && lastAutoKey && lastAutoKey !== key) {
                phoneEl.value = '';
                phoneEl.dataset.autofilled = '0';
                lastAutoKey = '';
            }
            return;
        }
        if ((phoneEl.value || '').trim() !== '' && phoneEl.dataset.autofilled !== '1') {
            return;
        }
        phoneEl.value = phone;
        phoneEl.dataset.autofilled = '1';
        lastAutoKey = key;
    }

    nameEl.addEventListener('change', tryFill);
    nameEl.addEventListener('blur', tryFill);
    nameEl.addEventListener('input', function () {
        if (t) clearTimeout(t);
        t = setTimeout(function () {
            t = null;
            tryFill();
        }, 150);
    });
    phoneEl.addEventListener('input', function () {
        phoneEl.dataset.autofilled = '0';
    });
});
</script>

<?php include 'includes/footer.php'; ?>
