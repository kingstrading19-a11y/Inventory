<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$page_title = 'Expenses';
$error = '';

$selected_date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selected_date)) {
    $selected_date = date('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_expense') {
        $expense_date = $_POST['expense_date'] ?? $selected_date;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expense_date)) {
            $expense_date = $selected_date;
        }
        $description = clean_input($_POST['description'] ?? '');
        $category = clean_input($_POST['category'] ?? '');
        $amount = (float)($_POST['amount'] ?? 0);

        if ($description === '' || $amount <= 0) {
            $error = 'Please enter a description and a valid amount.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO expenses (expense_date, description, category, amount, created_by) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$expense_date, $description, $category !== '' ? $category : null, $amount, (int)$_SESSION['user_id']]);
                $expenseId = (int)$pdo->lastInsertId();
                log_activity('other', 'Added expense ID ' . $expenseId . ' amount ' . $amount . ' on ' . $expense_date);
                flash('main_flash', 'Expense added.');
                redirect('expenses.php?date=' . urlencode($expense_date));
            } catch (Exception $e) {
                $error = 'Error adding expense.';
            }
        }
    }

    if ($action === 'delete_expense') {
        $deleteId = (int)($_POST['expense_id'] ?? 0);
        if ($deleteId > 0) {
            try {
                $stmt = $pdo->prepare("SELECT id, expense_date, created_by FROM expenses WHERE id = ?");
                $stmt->execute([$deleteId]);
                $row = $stmt->fetch();
                if ($row) {
                    $isOwner = isset($row['created_by']) && (int)$row['created_by'] === (int)$_SESSION['user_id'];
                    if (!$isOwner && !is_admin()) {
                        $error = 'Access denied.';
                    } else {
                        $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ?");
                        $stmt->execute([$deleteId]);
                        log_activity('other', 'Deleted expense ID ' . $deleteId);
                        flash('main_flash', 'Expense deleted.');
                        redirect('expenses.php?date=' . urlencode($selected_date));
                    }
                }
            } catch (Exception $e) {
                $error = 'Error deleting expense.';
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM receipts WHERE type = 'outbound' AND status = 'paid' AND DATE(receipt_date) = ?");
$stmt->execute([$selected_date]);
$sales_total = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE expense_date = ?");
$stmt->execute([$selected_date]);
$expenses_total = (float)$stmt->fetchColumn();

$closing_cash = $sales_total - $expenses_total;

$stmt = $pdo->prepare("SELECT e.*, u.username FROM expenses e LEFT JOIN users u ON u.id = e.created_by WHERE e.expense_date = ? ORDER BY e.created_at DESC, e.id DESC");
$stmt->execute([$selected_date]);
$expenses = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>Expenses</h2>
    <form method="GET" class="d-flex gap-2 align-items-center">
        <label class="form-label mb-0">Date</label>
        <input type="date" name="date" value="<?php echo htmlspecialchars($selected_date); ?>" class="form-control" onchange="this.form.submit()">
    </form>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card shadow h-100">
            <div class="card-body">
                <div class="h6 text-muted mb-1">Cash Received (Sales)</div>
                <div class="h3 mb-0">₦<?php echo number_format($sales_total, 2); ?></div>
                <div class="small text-muted">Paid outbound receipts</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow h-100">
            <div class="card-body">
                <div class="h6 text-muted mb-1">Expenses</div>
                <div class="h3 mb-0">₦<?php echo number_format($expenses_total, 2); ?></div>
                <div class="small text-muted">Recorded for this date</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow h-100">
            <div class="card-body">
                <div class="h6 text-muted mb-1">Daily Close (Sales - Expenses)</div>
                <div class="h3 mb-0">₦<?php echo number_format($closing_cash, 2); ?></div>
                <div class="small text-muted">Expected cash on hand</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <h5 class="mb-3">Add Expense</h5>
        <form method="POST" class="row g-3">
            <input type="hidden" name="action" value="add_expense">
            <div class="col-md-3">
                <label class="form-label">Date</label>
                <input type="date" name="expense_date" value="<?php echo htmlspecialchars($selected_date); ?>" class="form-control" required>
            </div>
            <div class="col-md-5">
                <label class="form-label">Description</label>
                <input type="text" name="description" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Category</label>
                <input type="text" name="category" class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label">Amount</label>
                <div class="input-group">
                    <span class="input-group-text">₦</span>
                    <input type="text" name="amount" class="form-control money" inputmode="decimal" required>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">Add Expense</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow">
    <div class="card-body">
        <h5 class="mb-3">Expenses for <?php echo htmlspecialchars($selected_date); ?></h5>
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-sm">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th>By</th>
                        <th>Time</th>
                        <th width="80">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($expenses)): ?>
                        <tr><td colspan="6" class="text-center text-muted">No expenses recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($expenses as $e): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($e['description']); ?></td>
                                <td><?php echo htmlspecialchars($e['category'] ?? ''); ?></td>
                                <td>₦<?php echo number_format((float)$e['amount'], 2); ?></td>
                                <td><?php echo htmlspecialchars($e['username'] ?? ''); ?></td>
                                <td><?php echo !empty($e['created_at']) ? date('H:i', strtotime($e['created_at'])) : ''; ?></td>
                                <td>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this expense?');">
                                        <input type="hidden" name="action" value="delete_expense">
                                        <input type="hidden" name="expense_id" value="<?php echo (int)$e['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

