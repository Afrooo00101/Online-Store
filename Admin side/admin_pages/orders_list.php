<?php
session_start();
require_once '../db_connect.php';

/* Admin authentication */
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../log_pages/login.php");
    exit;
}

/* Fetch orders with users */
$sql = "
SELECT 
    o.id,
    o.total_amount,
    o.status,
    o.tracking_number,
    o.created_at,
    u.full_name,
    u.email,
    u.phone
FROM orders o
JOIN users u ON o.user_id = u.id
ORDER BY o.created_at DESC
";
$orders = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin | Orders</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../css/admin_style.css">
</head>
<body>
<?php include 'header.php'; ?>

<div class="container py-4">

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Orders Management</h1>

</div>

<table class="table table-striped table-hover">
<thead class="table-dark">
<tr>
<th>#</th>
<th>Customer</th>
<th>Contact</th>
<th>Total</th>
<th>Status</th>
<th>Tracking</th>
<th>Date</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
<?php if ($orders->num_rows > 0): ?>
<?php while ($o = $orders->fetch_assoc()): ?>
<tr>
<td><?= $o['id'] ?></td>
<td><?= htmlspecialchars($o['full_name']) ?></td>
<td>
<small><?= htmlspecialchars($o['email']) ?></small><br>
<small><?= htmlspecialchars($o['phone']) ?></small>
</td>
<td>$<?= number_format($o['total_amount'],2) ?></td>
<td>
<span class="status-badge status-<?= $o['status'] ?>">
<?= ucfirst($o['status']) ?>
</span>
</td>
<td><?= $o['tracking_number'] ?? '-' ?></td>
<td><?= date('d M Y', strtotime($o['created_at'])) ?></td>
<td class="actions">
<a class="btn btn-sm btn-primary" href="order_view.php?id=<?= $o['id'] ?>">Manage</a>
<a class="btn btn-sm btn-success" href="invoice.php?id=<?= $o['id'] ?>" target="_blank">Invoice</a>
</td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr><td colspan="8" class="text-center">No orders found</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../js/admin_script.js"></script>
</body>
</html>